<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Reservation;
use App\Entity\User;
use App\Repository\CommandeRepository;
use App\Repository\DemandeDevisRepository;
use App\Service\Paiement\DiagnosticStripe;
use App\Service\Reservation\Tarification;
use App\Service\Statistiques\TableauDeBord;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Assets;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
#[IsGranted(User::ROLE_ADMIN)]
final class DashboardController extends AbstractDashboardController
{
    public function __construct(
        private readonly TableauDeBord $tableauDeBord,
        private readonly RequestStack $requestStack,
        private readonly ClockInterface $clock,
        private readonly DiagnosticStripe $stripe,
        private readonly Tarification $tarification,
        private readonly CommandeRepository $commandes,
        private readonly DemandeDevisRepository $demandesDevis,
    ) {
    }

    public function index(): Response
    {
        $requete = $this->requestStack->getCurrentRequest();
        $periode = $requete?->query->getString('periode', 'mois') ?? 'mois';
        if (!\array_key_exists($periode, TableauDeBord::PERIODES)) {
            $periode = 'mois';
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $requete?->query->getString('date') ?? '') ?: $this->clock->now();

        return $this->render('admin/tableau_de_bord.html.twig', [
            'tdb' => $this->tableauDeBord->construire($periode, $date),
            // Acompte par carte proposé alors que Stripe n'est pas en production : les vraies cartes seraient refusées.
            'alerte_stripe' => \in_array(Reservation::MODE_CARTE, $this->tarification->modesPaiementEnLigne(), true) && 'live' !== $this->stripe->mode()
                ? $this->stripe->mode() : null,
            'periodes' => TableauDeBord::PERIODES,
            'commandes_a_preparer' => $this->commandes->countAPreparer(),
            'devis_a_etudier' => $this->demandesDevis->countNouvelles(),
        ]);
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()
            ->setTitle('TsyyArt')
            ->setLocales(['fr'])
            ->renderContentMaximized();
    }

    public function configureAssets(): Assets
    {
        // Feuille de style en <link> (et non importée dans admin.js) : compatible avec la CSP de production.
        return Assets::new()
            ->addCssFile('styles/admin.css')
            ->addAssetMapperEntry('admin');
    }

    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkToDashboard('Tableau de bord', 'fa fa-house');

        yield MenuItem::section('Activité');
        yield MenuItem::linkToRoute('Agenda', 'fa fa-calendar-days', 'admin_agenda_index');
        yield MenuItem::linkToRoute('Nouveau rendez-vous', 'fa fa-calendar-plus', 'admin_rendez_vous_nouveau');
        yield MenuItem::linkToRoute('Synchroniser mon agenda', 'fa fa-arrows-rotate', 'admin_synchro_agenda_index');
        yield MenuItem::linkTo(ClientCrudController::class, 'Clientes', 'fa fa-users');

        yield MenuItem::section('Boutique press-on');
        $aPreparer = $this->commandes->countAPreparer();
        $menuCommandes = MenuItem::linkTo(CommandeCrudController::class, 'Commandes', 'fa fa-box');
        yield $aPreparer > 0 ? $menuCommandes->setBadge($aPreparer, 'warning') : $menuCommandes;
        $aEtudier = $this->demandesDevis->countNouvelles();
        $menuDevis = MenuItem::linkTo(DemandeDevisCrudController::class, 'Demandes de devis', 'fa fa-image');
        yield $aEtudier > 0 ? $menuDevis->setBadge($aEtudier, 'warning') : $menuDevis;
        yield MenuItem::linkTo(ModelePressOnCrudController::class, 'Modèles de la collection', 'fa fa-gem');
        yield MenuItem::linkTo(ArticleBoutiqueCrudController::class, 'Articles et tarifs', 'fa fa-tags');
        yield MenuItem::linkTo(OptionPressOnCrudController::class, 'Options du créateur', 'fa fa-palette');
        yield MenuItem::linkTo(TaillePressOnCrudController::class, 'Tailles des capsules', 'fa fa-ruler-horizontal');
        yield MenuItem::linkToRoute('Voir la boutique', 'fa fa-store', 'app_boutique');

        yield MenuItem::section('Catalogue');
        yield MenuItem::linkTo(PrestationCrudController::class, 'Prestations', 'fa fa-hand-sparkles');
        yield MenuItem::linkTo(SupplementCrudController::class, 'Suppléments (nail art)', 'fa fa-wand-sparkles');
        yield MenuItem::linkTo(PhotoCrudController::class, 'Photos', 'fa fa-images');
        yield MenuItem::linkToRoute('Importer des photos', 'fa fa-upload', 'admin_photos_import_index');
        yield MenuItem::linkTo(InspirationCrudController::class, 'Thèmes d\'inspiration', 'fa fa-wand-magic-sparkles');
        yield MenuItem::linkTo(QuestionFrequenteCrudController::class, 'Questions fréquentes', 'fa fa-circle-question');

        yield MenuItem::section('Fidélité');
        yield MenuItem::linkTo(CarteCadeauCrudController::class, 'Cartes cadeaux', 'fa fa-ticket');
        yield MenuItem::linkTo(RecompenseFideliteCrudController::class, 'Paliers de récompenses', 'fa fa-gift');
        yield MenuItem::linkTo(RetourClienteCrudController::class, 'Questionnaire de satisfaction', 'fa fa-star');
        yield MenuItem::linkToRoute('Affiche QR avis', 'fa fa-qrcode', 'admin_affiche_avis_index');
        yield MenuItem::linkToRoute('Réglages', 'fa fa-sliders', 'admin_reglages_index');

        yield MenuItem::section('Planning');
        yield MenuItem::linkTo(HoraireOuvertureCrudController::class, 'Horaires d\'ouverture', 'fa fa-clock');
        yield MenuItem::linkTo(IndisponibiliteCrudController::class, 'Congés et fermetures', 'fa fa-umbrella-beach');
        yield MenuItem::linkTo(EvenementCrudController::class, 'Événements', 'fa fa-champagne-glasses');

        yield MenuItem::section();
        yield MenuItem::linkToRoute('Voir le site', 'fa fa-globe', 'app_accueil');
        yield MenuItem::linkToLogout('Déconnexion', 'fa fa-right-from-bracket');
    }
}
