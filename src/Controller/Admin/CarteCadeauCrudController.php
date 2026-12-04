<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\CarteCadeau;
use App\Entity\User;
use App\Repository\CarteCadeauRepository;
use App\Service\CarteCadeau\CartesCadeaux;
use App\Service\QrCodeGenerateur;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Cartes cadeaux : liste et suivi, génération d'un lot, impression, activation et annulation.
 * Routes : admin_carte_cadeau_index, admin_carte_cadeau_generer, admin_carte_cadeau_imprimer, admin_carte_cadeau_etat.
 *
 * @extends AbstractCrudController<CarteCadeau>
 */
final class CarteCadeauCrudController extends AbstractCrudController
{
    public const STATUTS = ['generee' => 'À vendre (non activée)', 'active' => 'Active', 'expiree' => 'Expirée', 'annulee' => 'Annulée'];

    public function __construct(
        private readonly CarteCadeauRepository $cartes,
        private readonly CartesCadeaux $cartesCadeaux,
        private readonly QrCodeGenerateur $qrCodes,
        private readonly ClockInterface $clock,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return CarteCadeau::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Carte cadeau')
            ->setEntityLabelInPlural('Cartes cadeaux')
            ->setDefaultSort(['id' => 'DESC'])
            ->setSearchFields(['code', 'lot'])
            ->overrideTemplate('crud/detail', 'admin/cartes_cadeaux/detail.html.twig')
            ->setHelp(Crud::PAGE_INDEX, 'Générez un lot, imprimez-le, puis activez chaque carte au moment de la vente en scannant son QR code avec votre téléphone (connectée à l\'admin). Une carte non activée ne vaut rien.');
    }

    public function configureActions(Actions $actions): Actions
    {
        $generer = Action::new('generer', 'Générer des cartes', 'fa fa-plus')
            ->linkToRoute('admin_carte_cadeau_generer')->createAsGlobalAction()->addCssClass('btn btn-primary');
        $imprimer = Action::new('imprimer', 'Imprimer un lot', 'fa fa-print')
            ->linkToRoute('admin_carte_cadeau_imprimer')->createAsGlobalAction();
        $voir = Action::new('voir', 'Activer / voir', 'fa fa-qrcode')
            ->linkToUrl(fn (CarteCadeau $c): string => $this->generateUrl('app_carte_cadeau', ['code' => $c->getCode()]));

        return $actions
            ->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, $generer)
            ->add(Crud::PAGE_INDEX, $imprimer)
            ->add(Crud::PAGE_INDEX, $voir)
            ->add(Crud::PAGE_INDEX, Action::DETAIL);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add('lot');
    }

    public function configureFields(string $pageName): iterable
    {
        $maintenant = $this->clock->now();
        yield TextField::new('codeAffiche', 'Code');
        yield MoneyField::new('montantCentimes', 'Montant')->setCurrency('EUR')->setStoredAsCents();
        yield TextField::new('solde', 'Solde')->setVirtual(true)
            ->formatValue(fn ($valeur, CarteCadeau $c): string => number_format($this->cartes->solde($c) / 100, 2, ',', ' ').' €');
        yield TextField::new('etat', 'État')->setVirtual(true)
            ->formatValue(static fn ($valeur, CarteCadeau $c): string => self::STATUTS[$c->statut($maintenant)]);
        yield TextField::new('lot');
        yield DateTimeField::new('vendueLe', 'Vendue le')->setFormat('dd/MM/yyyy HH:mm');
        yield DateTimeField::new('expireLe', 'Valable jusqu\'au')->setFormat('dd/MM/yyyy');
        yield DateTimeField::new('creeLe', 'Créée le')->setFormat('dd/MM/yyyy')->onlyOnDetail();
        yield DateTimeField::new('annuleeLe', 'Annulée le')->setFormat('dd/MM/yyyy')->onlyOnDetail();
    }

    #[AdminRoute('/generer', name: 'generer', options: ['methods' => ['GET', 'POST']])]
    public function generer(Request $request): Response
    {
        $saisie = ['nombre' => 8, 'montant' => 30, 'lot' => ''];
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('cartes_cadeaux_generer', $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException('Jeton CSRF invalide.');
            }
            $saisie = [
                'nombre' => $request->request->getInt('nombre'),
                'montant' => (int) $request->request->getString('montant'),
                'lot' => trim($request->request->getString('lot')),
            ];
            /** @var User $admin */
            $admin = $this->getUser();
            try {
                $this->cartesCadeaux->generer($saisie['nombre'], $saisie['montant'] * 100, $saisie['lot'], $admin->getUserIdentifier());
                $this->addFlash('success', \sprintf('%d cartes de %d € créées. Imprimez-les, puis activez chacune au moment de la vente.', $saisie['nombre'], $saisie['montant']));

                return $this->redirectToRoute('admin_carte_cadeau_imprimer', ['lot' => $saisie['lot']]);
            } catch (\LogicException $erreur) {
                $this->addFlash('danger', $erreur->getMessage());
            }
        }

        return $this->render('admin/cartes_cadeaux/generer.html.twig', ['saisie' => $saisie, 'max' => CartesCadeaux::MAX_PAR_LOT]);
    }

    #[AdminRoute('/imprimer', name: 'imprimer', options: ['methods' => ['GET']])]
    public function imprimer(Request $request): Response
    {
        $lots = $this->cartes->lots();
        $lot = $request->query->getString('lot');
        if ('' === $lot || !\in_array($lot, $lots, true)) {
            return $this->render('admin/cartes_cadeaux/choisir_lot.html.twig', ['lots' => $lots]);
        }

        // Seules les cartes encore à vendre s'impriment (une carte vendue ou annulée n'est pas réimprimée).
        $maintenant = $this->clock->now();
        $cartes = array_values(array_filter($this->cartes->findParLot($lot), static fn (CarteCadeau $c): bool => 'generee' === $c->statut($maintenant)));
        $qr = [];
        foreach ($cartes as $carte) {
            $qr[$carte->getCode()] = $this->qrCodes->dataUri($this->generateUrl('app_carte_cadeau', ['code' => $carte->getCode()], UrlGeneratorInterface::ABSOLUTE_URL), 240);
        }

        return $this->render('admin/cartes_cadeaux/imprimer.html.twig', [
            'lot' => $lot,
            'cartes' => $cartes,
            'qr' => $qr,
            'pages' => array_chunk($cartes, 8),
        ]);
    }

    /**
     * Annulation depuis la liste (carte perdue, détruite, retirée de la vente). Route : admin_carte_cadeau_annuler.
     *
     * @param AdminContext<CarteCadeau> $context
     */
    #[AdminRoute('/{entityId}/annuler', name: 'annuler', options: ['methods' => ['POST']])]
    public function annuler(AdminContext $context, Request $request): RedirectResponse
    {
        $carte = $context->getEntity()->getInstance();
        if (!$carte instanceof CarteCadeau) {
            throw $this->createNotFoundException();
        }
        if (!$this->isCsrfTokenValid('carte_cadeau_annuler_'.$carte->getId(), $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }
        /** @var User $admin */
        $admin = $this->getUser();
        $this->cartesCadeaux->annuler($carte, $admin->getUserIdentifier());
        $this->addFlash('success', 'Carte '.$carte->getCodeAffiche().' annulée.');

        return $this->redirectToRoute('admin_carte_cadeau_detail', ['entityId' => $carte->getId()]);
    }
}
