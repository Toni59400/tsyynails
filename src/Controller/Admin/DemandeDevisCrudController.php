<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\DemandeDevis;
use App\Entity\User;
use App\Enum\StatutDevis;
use App\Service\Boutique\DemandesDevis;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Demandes de devis press-on (photo d'inspiration) : la fiche montre les photos et la description ;
 * on y répond par un prix et un message (la cliente reçoit le lien pour commander) ou par un refus.
 * Routes : admin_demande_devis_index, admin_demande_devis_detail, admin_demande_devis_repondre.
 *
 * @extends AbstractCrudController<DemandeDevis>
 */
final class DemandeDevisCrudController extends AbstractCrudController
{
    public function __construct(private readonly DemandesDevis $service)
    {
    }

    public static function getEntityFqcn(): string
    {
        return DemandeDevis::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Demande de devis')
            ->setEntityLabelInPlural('Demandes de devis')
            ->setDefaultSort(['creeLe' => 'DESC'])
            ->setSearchFields(['reference', 'nom', 'prenom', 'email'])
            ->setPageTitle(Crud::PAGE_INDEX, 'Demandes de devis press-on')
            ->setPageTitle(Crud::PAGE_DETAIL, static fn (DemandeDevis $d): string => $d->getReference().' · '.$d->getNomComplet())
            ->setHelp(Crud::PAGE_INDEX, 'Photos d\'inspiration envoyées par les clientes. Ouvrez une demande « À étudier » pour proposer un prix ou refuser : la cliente reçoit votre réponse par email. Sans commande, une demande est supprimée au bout de 6 mois.')
            ->overrideTemplate('crud/detail', 'admin/devis/detail.html.twig');
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->disable(Action::NEW, Action::EDIT, Action::BATCH_DELETE)
            ->update(Crud::PAGE_INDEX, Action::DELETE, static fn (Action $a): Action => $a->displayIf(static fn (DemandeDevis $d): bool => StatutDevis::COMMANDEE !== $d->getStatut()))
            ->update(Crud::PAGE_DETAIL, Action::DELETE, static fn (Action $a): Action => $a->displayIf(static fn (DemandeDevis $d): bool => StatutDevis::COMMANDEE !== $d->getStatut()));
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(ChoiceFilter::new('statut')->setChoices(self::statuts()));
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('reference', 'Référence');
        yield DateTimeField::new('creeLe', 'Reçue le')->setFormat('dd/MM/yyyy HH:mm');
        yield TextField::new('nomComplet', 'Cliente')->setSortable(false);
        yield ChoiceField::new('statut')->setChoices(self::statuts())->renderAsBadges(array_combine(
            array_map(static fn (StatutDevis $s): string => $s->value, StatutDevis::cases()),
            array_map(static fn (StatutDevis $s): string => $s->couleur(), StatutDevis::cases()),
        ));
        yield MoneyField::new('prixCentimes', 'Prix proposé')->setCurrency('EUR')->setStoredAsCents();
    }

    /**
     * Réponse à la cliente : prix proposé (avec message facultatif) ou refus.
     *
     * @param AdminContext<DemandeDevis> $context
     */
    #[AdminRoute('/{entityId}/repondre', name: 'repondre', options: ['methods' => ['POST']])]
    public function repondre(AdminContext $context, Request $request): RedirectResponse
    {
        $demande = $context->getEntity()->getInstance();
        if (!$demande instanceof DemandeDevis) {
            throw $this->createNotFoundException();
        }
        if (!$this->isCsrfTokenValid('devis_repondre_'.$demande->getId(), $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }
        /** @var User $admin */
        $admin = $this->getUser();
        $message = mb_substr(trim($request->request->getString('message')), 0, 2000);

        try {
            if ('refuser' === $request->request->getString('decision')) {
                $this->service->refuser($demande, $message, $admin->getUserIdentifier());
                $this->addFlash('success', 'Refus envoyé à la cliente par email.');
            } else {
                $prix = self::centimes($request->request->getString('prix'));
                if (null === $prix) {
                    throw new \LogicException('Indiquez le prix du kit en euros (exemple : 45 ou 45,50).');
                }
                $this->service->proposer($demande, $prix, $message, $admin->getUserIdentifier());
                $this->addFlash('success', 'Proposition envoyée : la cliente a reçu le prix et le lien pour commander.');
            }
        } catch (\LogicException $erreur) {
            $this->addFlash('danger', $erreur->getMessage());
        }

        return $this->redirectToRoute('admin_demande_devis_detail', ['entityId' => $demande->getId()]);
    }

    /**
     * Suppression : la fiche et ses photos (jamais une demande commandée, liée à sa commande).
     *
     * @param DemandeDevis $entityInstance
     */
    public function deleteEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        if (StatutDevis::COMMANDEE === $entityInstance->getStatut()) {
            throw new \LogicException('Une demande commandée reste liée à sa commande.');
        }
        $this->service->supprimer($entityInstance);
        $entityManager->flush();
    }

    /** « 45 », « 45,50 », « 45.5 € » → centimes ; null si illisible ou hors limites. */
    public static function centimes(string $saisie): ?int
    {
        $propre = str_replace([' ', "\u{a0}", '€'], '', trim($saisie));
        if (!preg_match('/^\d{1,4}(?:[.,]\d{1,2})?$/', $propre)) {
            return null;
        }
        $centimes = (int) round((float) str_replace(',', '.', $propre) * 100);

        return $centimes > 0 ? $centimes : null;
    }

    /**
     * @return array<string, StatutDevis>
     */
    private static function statuts(): array
    {
        $choix = [];
        foreach (StatutDevis::cases() as $statut) {
            $choix[$statut->libelle()] = $statut;
        }

        return $choix;
    }
}
