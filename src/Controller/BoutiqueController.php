<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\ArticleBoutique;
use App\Entity\Client;
use App\Entity\Commande;
use App\Entity\DemandeDevis;
use App\Entity\Parametre;
use App\Entity\User;
use App\Enum\ModeLivraison;
use App\Enum\StatutCommande;
use App\Form\CommandePressOnType;
use App\Repository\CommandeRepository;
use App\Repository\DemandeDevisRepository;
use App\Repository\ModelePressOnRepository;
use App\Repository\ParametreRepository;
use App\Service\Boutique\CatalogueCreation;
use App\Service\Boutique\CommandeWorkflow;
use App\Service\Boutique\CoordonneesCommande;
use App\Service\Boutique\Expedition\Expedition;
use App\Service\Boutique\Expedition\ExpeditionException;
use App\Service\Boutique\Expedition\PointRelais;
use App\Service\Boutique\KitPressOn;
use App\Service\Boutique\ProduitsPressOn;
use App\Service\Boutique\TarificationBoutique;
use App\Service\Compte\ComptesClientes;
use App\Service\Paiement\PaiementGateway;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Parcours de commande des press-on, pour les trois produits :
 * - création au créateur : tailles (à l'échelle réelle) → création ongle par ongle → récapitulatif → paiement → suivi ;
 * - modèle de la collection, ou création sur devis : tailles → récapitulatif → paiement → suivi.
 * Le produit choisi et le kit en cours sont gardés en session ; ils sont revérifiés à chaque étape.
 * Chaque étape a un bouton « Retour » vers la précédente (voir retour()).
 */
#[Route('/press-on')]
final class BoutiqueController extends AbstractController
{
    private const SESSION_TAILLES = 'boutique.tailles';
    private const SESSION_MAINS = 'boutique.mains_differentes';
    private const SESSION_ONGLES = 'boutique.ongles';
    private const SESSION_PEAU = 'boutique.peau';
    private const SESSION_RELAIS = 'boutique.points_relais';
    /** Produit commandé : absent = création au créateur ; sinon ProduitsPressOn::choixModele() ou choixDevis(). */
    private const SESSION_PRODUIT = 'boutique.produit';

    public function __construct(
        private readonly CatalogueCreation $catalogue,
        private readonly TarificationBoutique $tarification,
        private readonly CommandeWorkflow $workflow,
        private readonly CommandeRepository $commandes,
        private readonly ParametreRepository $parametres,
        private readonly PaiementGateway $paiement,
        private readonly Expedition $expedition,
        private readonly ComptesClientes $comptes,
        private readonly ProduitsPressOn $produits,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** Début d'une création au créateur (depuis la page « Sur mesure »). */
    #[Route('/sur-mesure/commencer', name: 'app_boutique_commencer', methods: ['GET'])]
    public function commencer(SessionInterface $session): Response
    {
        $this->exigerOuverte();
        $session->remove(self::SESSION_PRODUIT);

        return $this->redirectToRoute('app_boutique_tailles');
    }

    /** Commande d'un modèle de la collection : la cliente donne ensuite ses tailles. */
    #[Route('/modeles/{slug<[a-z0-9-]+>}/commander', name: 'app_boutique_modele_commander', methods: ['GET'])]
    public function commanderModele(string $slug, SessionInterface $session, ModelePressOnRepository $modeles): Response
    {
        $this->exigerOuverte();
        $modele = $modeles->findPublieParSlug($slug) ?? throw $this->createNotFoundException('Modèle introuvable.');
        $session->set(self::SESSION_PRODUIT, ProduitsPressOn::choixModele($modele));

        return $this->redirectToRoute('app_boutique_tailles');
    }

    /** Commande d'une création sur devis (lien de l'email de proposition). */
    #[Route('/devis/{jeton<[A-Za-z0-9_-]{22}>}/commander', name: 'app_boutique_devis_commander', methods: ['GET'])]
    public function commanderDevis(string $jeton, SessionInterface $session, DemandeDevisRepository $demandes): Response
    {
        $this->exigerOuverte();
        $demande = $demandes->findOneBy(['jeton' => $jeton]);
        if (!$demande instanceof DemandeDevis || !$demande->estCommandable($this->clock->now())) {
            return $this->redirectToRoute('app_boutique_devis_suivi', ['jeton' => $jeton]);
        }
        $session->set(self::SESSION_PRODUIT, ProduitsPressOn::choixDevis($demande));

        return $this->redirectToRoute('app_boutique_tailles');
    }

    /** Étape 1 : guide des tailles à l'échelle réelle (5 doigts, ou 10 si les deux mains diffèrent). */
    #[Route('/tailles', name: 'app_boutique_tailles', methods: ['GET', 'POST'])]
    public function tailles(Request $request, SessionInterface $session): Response
    {
        $this->exigerOuverte();
        $produit = $this->produitEnCours($session);
        if ($produit instanceof Response) {
            return $produit;
        }
        $erreur = null;

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('boutique_tailles', $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException('Jeton CSRF invalide.');
            }
            $differentes = $request->request->getBoolean('mains_differentes');
            try {
                $session->set(self::SESSION_TAILLES, $this->catalogue->validerTailles($request->request->all('tailles'), $differentes));
                $session->set(self::SESSION_MAINS, $differentes);

                return $this->redirectToRoute(null === $produit ? 'app_boutique_creation' : 'app_boutique_recapitulatif');
            } catch (\InvalidArgumentException $e) {
                $erreur = $e->getMessage();
            }
        }

        return $this->render('boutique/tailles.html.twig', [
            'tailles' => $this->catalogue->tailles(),
            'choisies' => $session->get(self::SESSION_TAILLES, []),
            'mains_differentes' => (bool) $session->get(self::SESSION_MAINS, false),
            'doigts' => CatalogueCreation::NOMS_DOIGTS,
            'produit' => $produit,
            'retour' => $this->retour('tailles', $produit),
            'erreur' => $erreur,
        ], new Response(status: null === $erreur ? 200 : 422));
    }

    /** Étape 2 : création ongle par ongle sur les mains virtuelles. */
    #[Route('/creation', name: 'app_boutique_creation', methods: ['GET', 'POST'])]
    public function creation(Request $request, SessionInterface $session): Response
    {
        $this->exigerOuverte();
        if ($session->has(self::SESSION_PRODUIT)) {
            // Modèle ou devis : le design est déjà fixé, pas d'étape de création.
            return $this->redirectToRoute('app_boutique_recapitulatif');
        }
        if (!$this->catalogue->estComplet()) {
            throw new NotFoundHttpException('Créateur incomplet : au moins une taille et un choix par famille sont nécessaires.');
        }
        $tailles = $session->get(self::SESSION_TAILLES);
        if (!\is_array($tailles)) {
            return $this->redirectToRoute('app_boutique_tailles');
        }
        $erreur = null;
        $ongles = $session->get(self::SESSION_ONGLES, []);
        $peau = (string) $session->get(self::SESSION_PEAU, '2');

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('boutique_creation', $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException('Jeton CSRF invalide.');
            }
            try {
                $saisie = json_decode($request->request->getString('configuration'), true, 8, \JSON_THROW_ON_ERROR);
                $ongles = \is_array($saisie['ongles'] ?? null) ? $saisie['ongles'] : [];
                $peau = \is_string($saisie['peau'] ?? null) ? $saisie['peau'] : '2';
                $this->catalogue->composer($tailles, $ongles, (bool) $session->get(self::SESSION_MAINS, false), $peau);
                $session->set(self::SESSION_ONGLES, $ongles);
                $session->set(self::SESSION_PEAU, $peau);

                return $this->redirectToRoute('app_boutique_recapitulatif');
            } catch (\JsonException) {
                $erreur = 'Votre création n\'a pas pu être lue. Réessayez.';
            } catch (\InvalidArgumentException $e) {
                $erreur = $e->getMessage();
            }
        }

        return $this->render('boutique/creation.html.twig', [
            'catalogue' => [
                'options' => $this->catalogue->optionsParType(),
                'tailles' => $this->catalogue->tailles(),
                'peaux' => CatalogueCreation::TEINTES_PEAU,
            ],
            'tailles_choisies' => $tailles,
            'ongles' => $ongles,
            'peau' => $peau,
            'prix_pack' => $this->tarification->article(ArticleBoutique::PACK)->getPrixCentimes(),
            'retour' => $this->retour('creation', null),
            'erreur' => $erreur,
        ], new Response(status: null === $erreur ? 200 : 422));
    }

    /** Étape 3 : récapitulatif, compléments, livraison et coordonnées. La commande est créée à l'envoi. */
    #[Route('/recapitulatif', name: 'app_boutique_recapitulatif', methods: ['GET', 'POST'])]
    public function recapitulatif(
        Request $request,
        SessionInterface $session,
        #[Autowire(service: 'limiter.commande_boutique')] RateLimiterFactory $limiteur,
    ): Response {
        $this->exigerOuverte();
        $kit = $this->kitEnCours($session);
        if ($kit instanceof Response) {
            return $kit;
        }

        $modes = $this->tarification->modesLivraison();
        $saisie = new CoordonneesCommande();
        $saisie->modeLivraison = $modes[0] ?? null;
        $cliente = $this->ficheConnectee();
        $user = $this->getUser();
        if (null !== $cliente) {
            $saisie->prenom = $cliente->getPrenom();
            $saisie->nom = $cliente->getNom();
            $saisie->telephone = (string) $cliente->getTelephone();
        }
        if ($user instanceof User) {
            $saisie->email = $user->getEmail();
        }

        $pads = $this->tarification->article(ArticleBoutique::PADS);
        $kits = $this->tarification->article(ArticleBoutique::KIT_POSE);
        $formulaire = $this->createForm(CommandePressOnType::class, $saisie, [
            'modes_livraison' => $modes,
            'prix_modes' => array_map(static fn (int $prix): string => 0 === $prix ? 'gratuit' : number_format($prix / 100, 2, ',', ' ').' €', $this->prixModes()),
            'libelle_pads' => \sprintf('%s (%s l\'unité)', $pads->getNom(), number_format($pads->getPrixCentimes() / 100, 2, ',', ' ').' €'),
            'libelle_kits' => \sprintf('%s (%s l\'unité)', $kits->getNom(), number_format($kits->getPrixCentimes() / 100, 2, ',', ' ').' €'),
            'max_pads' => $pads->isActif() ? $pads->getQuantiteMax() : 0,
            'max_kits' => $kits->isActif() ? $kits->getQuantiteMax() : 0,
        ]);
        $formulaire->handleRequest($request);

        if ($formulaire->isSubmitted() && $formulaire->isValid()) {
            $retour = $this->redirectToRoute('app_boutique_recapitulatif');
            if (!$limiteur->create($request->getClientIp())->consume()->isAccepted()) {
                $this->addFlash('erreur', 'Trop de commandes depuis votre connexion. Réessayez dans une heure ou contactez-moi.');

                return $retour;
            }

            $pointRelais = ModeLivraison::POINT_RELAIS === $saisie->modeLivraison ? $this->pointRelaisChoisi($session, $saisie->pointRelaisId) : null;
            if (ModeLivraison::POINT_RELAIS === $saisie->modeLivraison && null === $pointRelais) {
                $this->addFlash('erreur', 'Recherchez puis choisissez votre point relais dans la liste.');

                return $retour;
            }

            try {
                $commande = $this->workflow->creer($kit, $saisie, $cliente, $pointRelais);
            } catch (\InvalidArgumentException|\LogicException $erreur) {
                $this->addFlash('erreur', $erreur->getMessage());

                return $retour;
            } catch (\Throwable $erreur) {
                $this->logger->error('Commande de press-on impossible.', ['erreur' => $erreur->getMessage()]);
                $this->addFlash('erreur', 'Le paiement en ligne est momentanément indisponible. Réessayez plus tard ou contactez-moi.');

                return $retour;
            }

            return $this->redirectToRoute('app_boutique_paiement', ['jeton' => $commande->getJetonSuivi()]);
        }

        // Devis affiché avec les valeurs saisies (ou par défaut) ; le prix final est recalculé à l'envoi.
        try {
            $devis = $this->tarification->devis($kit, max(0, $saisie->padsSupplementaires), max(0, $saisie->kitsSupplementaires), $saisie->modeLivraison ?? ModeLivraison::RETRAIT_SALON);
        } catch (\InvalidArgumentException) {
            $devis = $this->tarification->devis($kit, 0, 0, $modes[0] ?? ModeLivraison::RETRAIT_SALON);
        }

        $lignesKit = $this->tarification->lignesKit($kit);

        return $this->render('boutique/recapitulatif.html.twig', [
            'formulaire' => $formulaire,
            'kit' => $kit,
            'produit' => $kit->produit,
            'lignes_kit' => $lignesKit,
            'devis' => $devis,
            'cliente' => $cliente,
            'retour' => $this->retour('recapitulatif', $kit->produit),
            'prix' => [
                'articles_hors_complements' => array_sum(array_column($lignesKit, 'montant')),
                'pads' => $pads->getPrixCentimes(),
                'kits' => $kits->getPrixCentimes(),
                'livraison' => $this->prixModes(),
                'franco' => $this->tarification->francoCentimes(),
            ],
            'delai_jours' => $this->parametres->valeur(Parametre::BOUTIQUE_DELAI_FABRICATION_JOURS),
            'noms_doigts' => array_combine(CatalogueCreation::DOIGTS, array_map(CatalogueCreation::nomDoigt(...), CatalogueCreation::DOIGTS)),
            'cible_connexion' => $request->getPathInfo(),
        ], new Response(status: $formulaire->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    /**
     * Recherche de points relais (appel Sendcloud fait par le serveur : aucune ressource externe dans le navigateur).
     * Les résultats sont gardés en session : le point choisi est revérifié à l'envoi de la commande.
     */
    #[Route('/points-relais', name: 'app_boutique_points_relais', methods: ['GET'])]
    public function pointsRelais(
        Request $request,
        SessionInterface $session,
        #[Autowire(service: 'limiter.points_relais')] RateLimiterFactory $limiteur,
    ): JsonResponse {
        $this->exigerOuverte();
        $codePostal = trim($request->query->getString('code_postal'));
        $ville = mb_substr(trim($request->query->getString('ville')), 0, 80);
        if (!preg_match('/^\d{5}$/', $codePostal)) {
            return new JsonResponse(['erreur' => 'Indiquez un code postal à 5 chiffres.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if (!$limiteur->create($request->getClientIp())->consume()->isAccepted()) {
            return new JsonResponse(['erreur' => 'Trop de recherches : réessayez dans quelques minutes.'], Response::HTTP_TOO_MANY_REQUESTS);
        }
        $codeTransport = $this->tarification->article(ArticleBoutique::LIVRAISON_RELAIS)->getCodeTransport();
        if (null === $codeTransport || !\in_array(ModeLivraison::POINT_RELAIS, $this->tarification->modesLivraison(), true)) {
            return new JsonResponse(['erreur' => 'La livraison en point relais n\'est pas proposée pour le moment.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $points = $this->expedition->pointsRelais($codePostal, $ville, $codeTransport);
        } catch (ExpeditionException) {
            return new JsonResponse(['erreur' => 'La recherche de points relais ne répond pas. Réessayez dans un instant ou choisissez une autre livraison.'], Response::HTTP_SERVICE_UNAVAILABLE);
        }
        $tableaux = array_map(static fn (PointRelais $p): array => $p->enTableau(), $points);
        $session->set(self::SESSION_RELAIS, $tableaux);

        return new JsonResponse(['points' => $tableaux]);
    }

    #[Route('/commande/{jeton<[A-Za-z0-9_-]{22}>}/paiement', name: 'app_boutique_paiement', methods: ['GET'])]
    public function paiement(string $jeton): Response
    {
        $commande = $this->commandeParJeton($jeton);
        if (StatutCommande::PAIEMENT_EN_COURS !== $commande->getStatut() || null === $commande->getStripePaymentIntentId()) {
            return $this->redirectToRoute('app_boutique_suivi', ['jeton' => $jeton]);
        }

        return $this->render('boutique/paiement.html.twig', [
            'commande' => $commande,
            'simulation' => $this->paiement->estSimulation(),
            'cle_publique' => $this->paiement->clePublique(),
            'secret_client' => $this->paiement->secretClient($commande->getStripePaymentIntentId()),
            'parcours' => $commande->getTypeProduit(),
        ]);
    }

    /** Suivi de la commande (retour de Stripe, lien des emails). */
    #[Route('/commande/{jeton<[A-Za-z0-9_-]{22}>}', name: 'app_boutique_suivi', methods: ['GET'])]
    public function suivi(string $jeton, Request $request, SessionInterface $session): Response
    {
        $commande = $this->commandeParJeton($jeton);
        $this->workflow->verifierPaiement($commande);
        if ($commande->getStatut()->estPayee()) {
            // Commande passée : le kit en cours de création est terminé.
            foreach ([self::SESSION_TAILLES, self::SESSION_MAINS, self::SESSION_ONGLES, self::SESSION_PEAU, self::SESSION_RELAIS, self::SESSION_PRODUIT] as $cle) {
                $session->remove($cle);
            }
        }

        return $this->render('boutique/suivi.html.twig', [
            'commande' => $commande,
            'delai_jours' => $this->parametres->valeur(Parametre::BOUTIQUE_DELAI_FABRICATION_JOURS),
            'noms_doigts' => array_combine(CatalogueCreation::DOIGTS, array_map(CatalogueCreation::nomDoigt(...), CatalogueCreation::DOIGTS)),
            'mesure' => 'succeeded' === $request->query->getString('redirect_status') && StatutCommande::PAYEE === $commande->getStatut()
                ? ['event' => 'purchase', 'transaction_id' => 'C'.$commande->getId(), 'value' => $commande->getTotalCentimes() / 100, 'currency' => 'EUR']
                : null,
        ]);
    }

    /** Développement sans clés Stripe uniquement : simule un paiement réussi. */
    #[Route('/commande/{jeton<[A-Za-z0-9_-]{22}>}/simuler', name: 'app_boutique_simuler', methods: ['POST'])]
    public function simuler(string $jeton, Request $request): Response
    {
        if (!$this->paiement->estSimulation()) {
            throw $this->createNotFoundException();
        }
        if (!$this->isCsrfTokenValid('simuler_commande_'.$jeton, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $this->workflow->paiementRecu($this->commandeParJeton($jeton));

        return $this->redirectToRoute('app_boutique_suivi', ['jeton' => $jeton, 'redirect_status' => 'succeeded']);
    }

    /** Boutique fermée : invisible, sauf pour la prothésiste connectée (essais avant l'ouverture). */
    private function exigerOuverte(): void
    {
        if (!$this->tarification->boutiqueOuverte() && !$this->isGranted(User::ROLE_ADMIN)) {
            throw new NotFoundHttpException('Boutique fermée.');
        }
    }

    /**
     * Produit choisi (modèle ou devis), revérifié ; null pour une création au créateur.
     *
     * @return array<string, mixed>|Response|null
     */
    private function produitEnCours(SessionInterface $session): array|Response|null
    {
        try {
            return $this->produits->resoudre($session->get(self::SESSION_PRODUIT));
        } catch (\InvalidArgumentException $erreur) {
            $session->remove(self::SESSION_PRODUIT);
            $this->addFlash('erreur', $erreur->getMessage());

            return $this->redirectToRoute('app_boutique');
        }
    }

    /**
     * Bouton « Retour » de chaque étape : l'étape précédente du parcours.
     *
     * @param array<string, mixed>|null $produit
     *
     * @return array{url: string, libelle: string}
     */
    private function retour(string $etape, ?array $produit): array
    {
        return match (true) {
            'tailles' === $etape && null === $produit => ['url' => $this->generateUrl('app_boutique_sur_mesure'), 'libelle' => 'Retour à la présentation'],
            'tailles' === $etape && 'devis' === $produit['type'] => ['url' => (string) $produit['url'], 'libelle' => 'Retour à ma demande'],
            'tailles' === $etape => ['url' => (string) $produit['url'], 'libelle' => 'Retour au modèle'],
            'creation' === $etape => ['url' => $this->generateUrl('app_boutique_tailles'), 'libelle' => 'Retour aux tailles'],
            null === $produit => ['url' => $this->generateUrl('app_boutique_creation'), 'libelle' => 'Retour à ma création'],
            default => ['url' => $this->generateUrl('app_boutique_tailles'), 'libelle' => 'Retour aux tailles'],
        };
    }

    /**
     * Kit en cours, revérifié (une option ou une taille a pu être retirée entre-temps).
     */
    private function kitEnCours(SessionInterface $session): KitPressOn|Response
    {
        $produit = $this->produitEnCours($session);
        if ($produit instanceof Response) {
            return $produit;
        }
        $tailles = $session->get(self::SESSION_TAILLES);
        $ongles = $session->get(self::SESSION_ONGLES);
        if (!\is_array($tailles)) {
            return $this->redirectToRoute('app_boutique_tailles');
        }
        if (null !== $produit) {
            try {
                return $this->catalogue->kitAuxTailles($tailles, (bool) $session->get(self::SESSION_MAINS, false), $produit);
            } catch (\InvalidArgumentException $erreur) {
                $this->addFlash('erreur', $erreur->getMessage());

                return $this->redirectToRoute('app_boutique_tailles');
            }
        }
        if (!\is_array($ongles)) {
            return $this->redirectToRoute('app_boutique_creation');
        }

        try {
            return $this->catalogue->composer($tailles, $ongles, (bool) $session->get(self::SESSION_MAINS, false), (string) $session->get(self::SESSION_PEAU, '2'));
        } catch (\InvalidArgumentException $erreur) {
            $this->addFlash('erreur', $erreur->getMessage());

            return $this->redirectToRoute('app_boutique_creation');
        }
    }

    private function pointRelaisChoisi(SessionInterface $session, ?string $identifiant): ?PointRelais
    {
        $resultats = $session->get(self::SESSION_RELAIS, []);
        foreach (\is_array($resultats) ? $resultats : [] as $point) {
            if (\is_array($point) && (string) ($point['id'] ?? '') === $identifiant) {
                return PointRelais::depuisTableau($point);
            }
        }

        return null;
    }

    /**
     * @return array<string, int> prix de chaque mode proposé, en centimes
     */
    private function prixModes(): array
    {
        $prix = [];
        foreach ($this->tarification->modesLivraison() as $mode) {
            $prix[$mode->value] = $this->tarification->article($mode->codeArticle())->getPrixCentimes();
        }

        return $prix;
    }

    private function ficheConnectee(): ?Client
    {
        $user = $this->getUser();

        return $user instanceof User ? $this->comptes->ficheDe($user) : null;
    }

    private function commandeParJeton(string $jeton): Commande
    {
        return $this->commandes->findOneBy(['jetonSuivi' => $jeton]) ?? throw $this->createNotFoundException('Commande introuvable.');
    }
}
