<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Commande;
use App\Entity\User;
use App\Enum\ModeLivraison;
use App\Enum\StatutCommande;
use App\Enum\TypeProduitPressOn;
use App\Service\Boutique\CatalogueCreation;
use App\Service\Boutique\CommandeWorkflow;
use App\Service\Boutique\Expedition\Expedition;
use App\Service\Boutique\Expedition\ExpeditionException;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Config\KeyValueStore;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

/**
 * Commandes de press-on : créées par la boutique, préparées et expédiées depuis la fiche détaillée
 * (étiquette Sendcloud, suivi saisi à la main, retrait au salon, annulation remboursée).
 * Routes : admin_commande_index, admin_commande_detail, admin_commande_action, admin_commande_suivi, admin_commande_etiquette.
 *
 * @extends AbstractCrudController<Commande>
 */
final class CommandeCrudController extends AbstractCrudController
{
    /** Action du formulaire → message de réussite. */
    private const ACTIONS = [
        'expedier' => 'Étiquette créée : imprimez-la et déposez le colis. La cliente a reçu le lien de suivi par email.',
        'prete' => 'Commande prête : la cliente est prévenue par email qu\'elle peut venir la chercher.',
        'livree' => 'Commande marquée livrée.',
        'annuler' => 'Commande annulée.',
    ];

    public function __construct(
        private readonly CommandeWorkflow $workflow,
        private readonly Expedition $expedition,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Commande::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Commande')
            ->setEntityLabelInPlural('Commandes')
            ->setDefaultSort(['creeLe' => 'DESC'])
            ->setSearchFields(['reference', 'nom', 'prenom', 'email', 'numeroSuivi'])
            ->setPageTitle(Crud::PAGE_INDEX, 'Commandes de press-on')
            ->setPageTitle(Crud::PAGE_DETAIL, static fn (Commande $c): string => $c->getReference().' · '.$c->getNomComplet())
            ->setHelp(Crud::PAGE_INDEX, 'Les commandes « À préparer » sont payées : fabriquez le kit, puis créez l\'étiquette (ou marquez-la prête si la cliente vient la chercher au salon).')
            ->overrideTemplate('crud/detail', 'admin/commande/detail.html.twig');
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(ChoiceFilter::new('statut')->setChoices(self::choix(StatutCommande::cases())))
            ->add(ChoiceFilter::new('modeLivraison', 'Livraison')->setChoices(self::choix(ModeLivraison::cases())))
            ->add(ChoiceFilter::new('typeProduit', 'Produit')->setChoices(self::choix(TypeProduitPressOn::cases())));
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('reference', 'Référence');
        yield DateTimeField::new('creeLe', 'Commandée le')->setFormat('dd/MM/yyyy HH:mm');
        yield TextField::new('nomComplet', 'Cliente')->setSortable(false);
        yield ChoiceField::new('statut')->setChoices(self::choix(StatutCommande::cases()))->renderAsBadges([
            StatutCommande::PAIEMENT_EN_COURS->value => 'secondary',
            StatutCommande::PAYEE->value => 'warning',
            StatutCommande::EXPEDIEE->value => 'info',
            StatutCommande::PRETE->value => 'info',
            StatutCommande::LIVREE->value => 'success',
            StatutCommande::ANNULEE->value => 'light',
            StatutCommande::REMBOURSEE->value => 'danger',
        ]);
        yield ChoiceField::new('typeProduit', 'Produit')->setChoices(self::choix(TypeProduitPressOn::cases()));
        yield ChoiceField::new('modeLivraison', 'Livraison')->setChoices(self::choix(ModeLivraison::cases()));
        yield MoneyField::new('totalCentimes', 'Total')->setCurrency('EUR')->setStoredAsCents();
    }

    /**
     * @param AdminContext<Commande> $context
     */
    #[AdminRoute('/{entityId}/{action}', name: 'action', options: ['methods' => ['POST'], 'requirements' => ['action' => 'expedier|prete|livree|annuler']])]
    public function executerAction(AdminContext $context, Request $request, string $action): RedirectResponse
    {
        $commande = $this->commande($context, $request, 'commande_'.$action);
        /** @var User $admin */
        $admin = $this->getUser();

        try {
            match ($action) {
                'expedier' => $this->workflow->expedier($commande, $admin->getUserIdentifier()),
                'prete' => $this->workflow->preparerRetrait($commande, $admin->getUserIdentifier()),
                'livree' => $this->workflow->marquerLivree($commande, $admin->getUserIdentifier()),
                default => $this->workflow->annuler($commande, $admin->getUserIdentifier()),
            };
            $this->addFlash('success', 'annuler' === $action && StatutCommande::REMBOURSEE === $commande->getStatut()
                ? 'Commande annulée et remboursée en totalité : la cliente est prévenue par email.'
                : self::ACTIONS[$action]);
        } catch (\LogicException|ExpeditionException $erreur) {
            $this->addFlash('danger', $erreur->getMessage());
        } catch (\Throwable) {
            $this->addFlash('danger', 'Stripe n\'a pas pu traiter l\'opération. Réessayez dans quelques minutes.');
        }

        return $this->redirectToRoute('admin_commande_detail', ['entityId' => $commande->getId()]);
    }

    /**
     * Suivi saisi à la main (colis déposé sans Sendcloud, ou lien de suivi à corriger).
     *
     * @param AdminContext<Commande> $context
     */
    #[AdminRoute('/{entityId}/suivi', name: 'suivi', options: ['methods' => ['POST']])]
    public function saisirSuivi(AdminContext $context, Request $request): RedirectResponse
    {
        $commande = $this->commande($context, $request, 'commande_suivi');
        /** @var User $admin */
        $admin = $this->getUser();

        try {
            $this->workflow->saisirSuivi($commande, $request->request->getString('transporteur'), $request->request->getString('numero'), $request->request->getString('url'), $admin->getUserIdentifier());
            $this->addFlash('success', 'Suivi enregistré.');
        } catch (\LogicException $erreur) {
            $this->addFlash('danger', $erreur->getMessage());
        }

        return $this->redirectToRoute('admin_commande_detail', ['entityId' => $commande->getId()]);
    }

    /**
     * Étiquette PDF à imprimer (A4 pour une imprimante de bureau, A6 pour une imprimante d'étiquettes).
     *
     * @param AdminContext<Commande> $context
     */
    #[AdminRoute('/{entityId}/etiquette/{format}', name: 'etiquette', options: ['methods' => ['GET'], 'requirements' => ['format' => 'A4|A6']])]
    public function etiquette(AdminContext $context, string $format): Response
    {
        $commande = $context->getEntity()->getInstance();
        if (!$commande instanceof Commande || null === $commande->getColisId()) {
            throw $this->createNotFoundException();
        }

        try {
            $pdf = $this->expedition->etiquettePdf($commande->getColisId(), 'A4' === $format ? 'A4' : 'A6');
        } catch (ExpeditionException $erreur) {
            $this->addFlash('danger', $erreur->getMessage());

            return $this->redirectToRoute('admin_commande_detail', ['entityId' => $commande->getId()]);
        }

        $reponse = new Response($pdf, 200, ['Content-Type' => 'application/pdf']);
        $reponse->headers->set('Content-Disposition', $reponse->headers->makeDisposition(ResponseHeaderBag::DISPOSITION_INLINE, 'etiquette-'.$commande->getReference().'.pdf'));

        return $reponse;
    }

    public function configureResponseParameters(KeyValueStore $responseParameters): KeyValueStore
    {
        $commande = Crud::PAGE_DETAIL === $responseParameters->get('pageName') ? $responseParameters->get('entity')->getInstance() : null;
        if ($commande instanceof Commande) {
            $this->workflow->verifierPaiement($commande);
            $responseParameters->set('actions_commande', $this->actionsPossibles($commande));
            $responseParameters->set('expedition_configuree', $this->expedition->estConfiguree());
            $responseParameters->set('expedition_simulation', $this->expedition->estSimulation());
            $responseParameters->set('noms_doigts', array_combine(CatalogueCreation::DOIGTS, array_map(CatalogueCreation::nomDoigt(...), CatalogueCreation::DOIGTS)));
        }

        return $responseParameters;
    }

    /**
     * @return list<string>
     */
    public function actionsPossibles(Commande $commande): array
    {
        $expediee = $commande->getModeLivraison()->estExpedie();

        return match ($commande->getStatut()) {
            StatutCommande::PAYEE => [$expediee ? 'expedier' : 'prete', 'annuler'],
            StatutCommande::EXPEDIEE, StatutCommande::PRETE => ['livree'],
            StatutCommande::PAIEMENT_EN_COURS => ['annuler'],
            default => [],
        };
    }

    /**
     * @param AdminContext<Commande> $context
     */
    private function commande(AdminContext $context, Request $request, string $jeton): Commande
    {
        $commande = $context->getEntity()->getInstance();
        if (!$commande instanceof Commande) {
            throw $this->createNotFoundException();
        }
        if (!$this->isCsrfTokenValid($jeton.'_'.$commande->getId(), $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        return $commande;
    }

    /**
     * @param list<StatutCommande>|list<ModeLivraison>|list<TypeProduitPressOn> $cas
     *
     * @return array<string, StatutCommande|ModeLivraison|TypeProduitPressOn>
     */
    private static function choix(array $cas): array
    {
        $choix = [];
        foreach ($cas as $valeur) {
            $choix[$valeur->libelle()] = $valeur;
        }

        return $choix;
    }
}
