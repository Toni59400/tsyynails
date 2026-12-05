<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\ArticleBoutique;
use App\Entity\Parametre;
use App\Entity\User;
use App\Repository\ArticleBoutiqueRepository;
use App\Repository\ParametreRepository;
use App\Service\Boutique\Expedition\Expedition;
use App\Service\Boutique\Expedition\ExpeditionException;
use App\Service\Paiement\DiagnosticStripe;
use App\Service\Seo\IndexNow;
use App\Service\Seo\PagesPubliques;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Réglages de la réservation et du programme de fidélité. Routes : admin_reglages_index, admin_reglages_indexnow.
 */
#[IsGranted(User::ROLE_ADMIN)]
#[AdminRoute('/reglages', name: 'reglages')]
final class ReglagesController extends AbstractController
{
    public function __construct(
        private readonly ParametreRepository $parametres,
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger,
        private readonly IndexNow $indexNow,
        private readonly PagesPubliques $pages,
    ) {
    }

    #[AdminRoute('/', name: 'index', options: ['methods' => ['GET', 'POST']])]
    public function index(Request $request): Response
    {
        $erreurs = [];

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('reglages', $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException('Jeton CSRF invalide.');
            }

            $valeurs = $request->request->all('reglages');
            foreach (Parametre::DEFINITIONS as $cle => [$libelle, , , $min, $max]) {
                // Interrupteur oui / non décoché : rien n'est envoyé, cela vaut 0.
                $defaut = Parametre::estOuiNon($cle) ? '0' : null;
                $valeur = filter_var($valeurs[str_replace('.', '_', $cle)] ?? $defaut, \FILTER_VALIDATE_INT);
                if (false === $valeur || $valeur < $min || $valeur > $max) {
                    $erreurs[$cle] = \sprintf('%s : nombre entier entre %d et %d.', $libelle, $min, $max);
                    continue;
                }

                $parametre = $this->parametres->find($cle) ?? new Parametre($cle, (string) $valeur);
                $parametre->setValeur((string) $valeur);
                $this->entityManager->persist($parametre);
            }

            if ([] === $erreurs) {
                $this->entityManager->flush();
                /** @var User $admin */
                $admin = $this->getUser();
                $this->logger->notice('Réglages modifiés.', ['par' => $admin->getUserIdentifier()]);
                $this->addFlash('success', 'Réglages enregistrés.');

                return $this->redirectToRoute('admin_reglages_index');
            }
        }

        $reglages = [];
        foreach (Parametre::DEFINITIONS as $cle => [$libelle, $aide, , $min, $max]) {
            $reglages[] = [
                'nom' => str_replace('.', '_', $cle),
                'libelle' => $libelle,
                'aide' => $aide,
                'valeur' => $this->parametres->valeur($cle),
                'min' => $min,
                'max' => $max,
                'erreur' => $erreurs[$cle] ?? null,
            ];
        }

        return $this->render('admin/reglages.html.twig', [
            'reglages' => $reglages,
            'indexnow_actif' => $this->indexNow->estActive(),
        ], new Response(status: [] === $erreurs ? 200 : 422));
    }

    /**
     * Diagnostic Stripe (mode, compte activé, webhook) : à consulter au passage en production.
     * Lecture seule ; interroge Stripe depuis le site (les appels sortants sont bloqués en SSH sur OVH).
     */
    #[AdminRoute('/stripe', name: 'stripe', options: ['methods' => ['GET']])]
    public function stripe(DiagnosticStripe $diagnostic): Response
    {
        return $this->render('admin/stripe.html.twig', [
            'mode' => $diagnostic->mode(),
            'problemes_locaux' => $diagnostic->problemesLocaux(),
            'stripe' => 'simulation' === $diagnostic->mode() ? null : $diagnostic->verifierAupresDeStripe(),
            'url_webhook' => $diagnostic->urlWebhook(),
            'evenements' => DiagnosticStripe::EVENEMENTS_REQUIS,
        ]);
    }

    /**
     * Diagnostic Sendcloud : mode, options de transport disponibles (codes à reporter dans les articles de livraison),
     * adresse du webhook. Lecture seule.
     */
    #[AdminRoute('/sendcloud', name: 'sendcloud', options: ['methods' => ['GET']])]
    public function sendcloud(Expedition $expedition, ArticleBoutiqueRepository $articles): Response
    {
        $options = [];
        $erreur = null;
        if ($expedition->estConfiguree()) {
            try {
                $options = $expedition->optionsTransport($this->parametres->valeur(Parametre::BOUTIQUE_POIDS_COLIS_GRAMMES));
            } catch (ExpeditionException $e) {
                $erreur = $e->getMessage();
            }
        }

        return $this->render('admin/sendcloud.html.twig', [
            'mode' => match (true) {
                $expedition->estSimulation() => 'simulation',
                $expedition->estConfiguree() => 'sendcloud',
                default => 'non_configure',
            },
            'options' => $options,
            'erreur' => $erreur,
            'livraisons' => array_filter($articles->parCode(), static fn (ArticleBoutique $a): bool => $a->estLivraison() && ArticleBoutique::RETRAIT_SALON !== $a->getCode()),
            'url_webhook' => $this->generateUrl('app_sendcloud_webhook', [], UrlGeneratorInterface::ABSOLUTE_URL),
        ]);
    }

    /** Signale tout le site à Bing (IndexNow) : utile à la mise en service ou après de gros changements. */
    #[AdminRoute('/indexnow', name: 'indexnow', options: ['methods' => ['POST']])]
    public function indexNow(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('indexnow', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $urls = $this->pages->urls();
        if ($this->indexNow->soumettre($urls, $this->pages->urlCleIndexNow(), 20)) {
            $this->addFlash('success', \sprintf('%d pages signalées à Bing (IndexNow). Elles seront relues dans les prochaines heures.', \count($urls)));
        } else {
            $this->addFlash('danger', 'Signalement impossible pour le moment ('.($this->indexNow->derniereErreur() ?? 'raison inconnue').'). Réessayez plus tard.');
        }

        return $this->redirectToRoute('admin_reglages_index');
    }
}
