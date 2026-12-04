<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Client;
use App\Entity\Prestation;
use App\Entity\RecompenseFidelite;
use App\Entity\Reservation;
use App\Entity\Supplement;
use App\Entity\User;
use App\Enum\StatutReservation;
use App\Form\CoordonneesType;
use App\Repository\ClientRepository;
use App\Repository\PrestationRepository;
use App\Repository\ReservationRepository;
use App\Repository\SupplementRepository;
use App\Service\CarteCadeau\CartesCadeaux;
use App\Service\Compte\ComptesClientes;
use App\Service\Fidelite\ProgrammeFidelite;
use App\Service\Paiement\PaiementGateway;
use App\Service\Planning\CalculateurCreneaux;
use App\Service\Reservation\CoordonneesCliente;
use App\Service\Reservation\CreneauIndisponibleException;
use App\Service\Reservation\DetailPrix;
use App\Service\Reservation\Reconstruction;
use App\Service\Reservation\ReservationWorkflow;
use App\Service\Reservation\Tarification;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Tunnel de réservation : prestation → créneau → coordonnées → empreinte bancaire → suivi.
 */
#[Route('/reservation')]
final class ReservationController extends AbstractController
{
    private const FORMAT_CRENEAU = 'Y-m-d\TH:i';

    public function __construct(
        private readonly PrestationRepository $prestations,
        private readonly SupplementRepository $supplements,
        private readonly ReservationRepository $reservations,
        private readonly CalculateurCreneaux $calculateur,
        private readonly Tarification $tarification,
        private readonly ReservationWorkflow $workflow,
        private readonly PaiementGateway $paiement,
        private readonly ProgrammeFidelite $fidelite,
        private readonly ComptesClientes $comptes,
        private readonly ClientRepository $clientes,
        private readonly CartesCadeaux $cartesCadeaux,
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {
    }

    #[Route('', name: 'app_reservation', methods: ['GET'])]
    public function prestation(): Response
    {
        return $this->render('reservation/prestation.html.twig', [
            'prestations' => $this->prestations->findActives(),
        ]);
    }

    /** RDV duo : deux prestations enchaînées (une par personne), remise sur le total. */
    #[Route('/duo', name: 'app_reservation_duo', methods: ['GET'])]
    public function duo(Request $request): Response
    {
        if (!$this->tarification->duoActif()) {
            throw new NotFoundHttpException('RDV duo indisponible.');
        }

        // getString puis ctype_digit : getInt() refuse une valeur vide (formulaire pas encore rempli).
        $ids = array_map(static fn (string $v): ?int => ctype_digit($v) ? (int) $v : null, [$request->query->getString('personne1'), $request->query->getString('personne2')]);
        $premiere = null === $ids[0] ? null : $this->prestations->find($ids[0]);
        $seconde = null === $ids[1] ? null : $this->prestations->find($ids[1]);
        if ($premiere instanceof Prestation && $premiere->isActive() && $seconde instanceof Prestation && $seconde->isActive()) {
            return $this->redirectToRoute('app_reservation_creneau', ['id' => $premiere->getId(), 'duo' => $seconde->getId()]);
        }

        return $this->render('reservation/duo.html.twig', [
            'prestations' => $this->prestations->findActives(),
            'duo_reduction' => $this->tarification->remise(null, true)[0],
        ]);
    }

    #[Route('/{id<\d+>}', name: 'app_reservation_creneau', methods: ['GET'])]
    public function creneau(#[MapEntity] Prestation $prestation, Request $request): Response
    {
        $this->exigerActive($prestation);

        // Supplément (nail art…) et RDV duo choisis avant le créneau : leur durée change les créneaux possibles.
        $choix = $this->choix($prestation, $request);
        if ($choix instanceof Response) {
            return $choix;
        }
        [$supplement, $duo, $reconstruction] = $choix;
        $horizon = $this->fidelite->horizonJours($this->ficheConnectee());
        $aujourdhui = $this->clock->now()->setTime(0, 0);
        $creneauxParJour = $this->calculateur->creneauxParJour($prestation, $aujourdhui, $horizon, self::minutesEnPlus($supplement, $duo, $reconstruction));

        $jourDemande = $request->query->getString('jour');
        if (!\array_key_exists($jourDemande, $creneauxParJour)) {
            // Par défaut : le premier jour qui a des créneaux libres.
            $jourDemande = array_key_first(array_filter($creneauxParJour)) ?? array_key_first($creneauxParJour);
        }

        return $this->render('reservation/creneau.html.twig', [
            'prestation' => $prestation,
            'supplements' => $this->supplements->findProposesPour($prestation),
            'supplement' => $supplement,
            'duo' => $duo,
            'reconstruction' => $reconstruction,
            'choix_reconstruction' => $this->tarification->choixReconstruction(),
            'grille_reconstruction' => $this->tarification->grilleReconstruction(),
            'parametres_choix' => self::parametresChoix($supplement, $duo, $reconstruction),
            'heure_majoration' => $this->tarification->heureMajoration(),
            'majoration' => $this->tarification->majorationCentimes(new \DateTimeImmutable('today 23:00')),
            'creneaux_par_jour' => $creneauxParJour,
            'jour' => $jourDemande,
            'format_creneau' => self::FORMAT_CRENEAU,
            'horizon_fidele' => $horizon > ProgrammeFidelite::HORIZON_STANDARD_JOURS,
        ]);
    }

    /**
     * Récapitulatif et coordonnées. La demande n'est créée qu'à l'envoi du formulaire.
     * Cliente connectée : coordonnées connues et choix d'une récompense fidélité.
     * Sinon : connexion proposée, ou création du compte en même temps que la demande.
     */
    #[Route('/{id<\d+>}/{creneau<\d{4}-\d{2}-\d{2}T\d{2}:\d{2}>}', name: 'app_reservation_recapitulatif', methods: ['GET', 'POST'])]
    public function recapitulatif(
        #[MapEntity] Prestation $prestation,
        string $creneau,
        Request $request,
        #[Autowire(service: 'limiter.demande_reservation')] RateLimiterFactory $limiteur,
    ): Response {
        $this->exigerActive($prestation);
        $user = $this->getUser();
        $cliente = $this->ficheConnectee();

        $choix = $this->choix($prestation, $request);
        if ($choix instanceof Response) {
            return $choix;
        }
        [$supplement, $duo, $reconstruction] = $choix;
        $minutesEnPlus = self::minutesEnPlus($supplement, $duo, $reconstruction);

        // L'horizon (28 jours, plus pour les fidèles) est vérifié ici aussi : l'URL peut être forgée.
        $debut = \DateTimeImmutable::createFromFormat('!'.self::FORMAT_CRENEAU, $creneau);
        $limite = $this->clock->now()->setTime(0, 0)->modify(\sprintf('+%d days', $this->fidelite->horizonJours($cliente)));
        if (false === $debut || $debut >= $limite || !$this->calculateur->estDisponible($prestation, $debut, $minutesEnPlus)) {
            return $this->creneauPris($prestation, $supplement, $duo, $reconstruction);
        }
        // Prix affiché : remise duo ou réduction VIP (cliente connectée), majoration du soir.
        $devis = $this->tarification->devis($prestation, $supplement, $duo, $debut, $cliente, null, $reconstruction);

        // Modes de paiement proposés (réglages) : aucun = réservation en ligne fermée.
        $modes = $this->tarification->modesPaiementEnLigne();
        if ([] === $modes) {
            return $this->render('reservation/fermee.html.twig');
        }

        $coordonnees = new CoordonneesCliente();
        $coordonnees->modePaiement = $modes[0];
        $recompenses = [];
        if (null !== $cliente && $user instanceof User) {
            $coordonnees->prenom = $cliente->getPrenom();
            $coordonnees->nom = $cliente->getNom();
            $coordonnees->telephone = (string) $cliente->getTelephone();
            $coordonnees->email = $user->getEmail();
            // Une récompense remplace la réduction VIP et le duo : son plafond se calcule sur le prix sans remise.
            $sansRemise = $this->tarification->devis($prestation, $supplement, $duo, $debut, $cliente, 0, $reconstruction);
            $recompenses = $this->fidelite->utilisablesEnLigne($cliente, $sansRemise->aPayerCentimes(), $supplement);
        } elseif ($user instanceof User) {
            $coordonnees->email = $user->getEmail();
        }
        // Cliente connectée dont la fiche est incomplète : elle complète prénom, nom et téléphone dans le formulaire.
        $completerFiche = null !== $cliente && ('' === trim($cliente->getPrenom()) || '' === trim($cliente->getNom())
            || null === CoordonneesCliente::normaliserTelephone((string) $cliente->getTelephone()));

        $formulaire = $this->createForm(CoordonneesType::class, $coordonnees, [
            'connectee' => null !== $cliente,
            'completer_fiche' => $completerFiche,
            'avec_compte' => !$user instanceof User,
            'recompenses' => $recompenses,
            'modes_paiement' => $modes,
            'acompte_texte' => number_format($this->tarification->acompte($devis) / 100, 0, ',', ' ').' €',
        ]);
        $formulaire->handleRequest($request);

        // Carte cadeau vérifiée avant l'envoi : une erreur s'affiche sous le champ, sans perdre la saisie.
        if ($formulaire->isSubmitted() && $formulaire->isValid() && null !== $coordonnees->codeCarteCadeau && '' !== trim($coordonnees->codeCarteCadeau)) {
            try {
                $this->cartesCadeaux->utilisable($coordonnees->codeCarteCadeau);
            } catch (\LogicException $erreur) {
                $formulaire->get('codeCarteCadeau')->addError(new FormError($erreur->getMessage()));
            }
        }

        if ($formulaire->isSubmitted() && $formulaire->isValid()) {
            $retour = $this->redirectToRoute('app_reservation_recapitulatif', ['id' => $prestation->getId(), 'creneau' => $creneau] + self::parametresChoix($supplement, $duo, $reconstruction));
            if (!$limiteur->create($request->getClientIp())->consume()->isAccepted()) {
                $this->addFlash('erreur', 'Trop de demandes depuis votre connexion. Réessayez dans une heure ou appelez-moi.');

                return $retour;
            }

            if (null !== $cliente && $completerFiche) {
                $erreurFiche = $this->completerFiche($cliente, $coordonnees);
                if (null !== $erreurFiche) {
                    $this->addFlash('erreur', $erreurFiche);

                    return $retour;
                }
            }

            $recompense = null !== $cliente ? $formulaire->get('recompense')->getData() : null;

            try {
                $reservation = $this->workflow->demander($prestation, $debut, $coordonnees, $cliente, $recompense instanceof RecompenseFidelite ? $recompense : null, $supplement, $duo, $coordonnees->modePaiement, $reconstruction->ongles ?? 0, $coordonnees->codeCarteCadeau);
            } catch (CreneauIndisponibleException) {
                return $this->creneauPris($prestation, $supplement, $duo, $reconstruction);
            } catch (\LogicException $erreur) {
                $this->addFlash('erreur', $erreur->getMessage());

                return $retour;
            } catch (\Throwable $erreur) {
                $this->logger->error('Demande de réservation impossible.', ['erreur' => $erreur->getMessage()]);
                $this->addFlash('erreur', 'Le paiement en ligne est momentanément indisponible. Réessayez plus tard ou appelez-moi.');

                return $retour;
            }

            if (!$user instanceof User && $coordonnees->creerCompte) {
                $compteCree = $this->comptes->inscrireDepuisReservation($reservation, $coordonnees->email, (string) $coordonnees->motDePasse);
                $this->addFlash('succes', $compteCree
                    ? 'Votre compte est créé : confirmez votre adresse avec le lien reçu par email pour cumuler vos points.'
                    : 'Un compte existe déjà avec cette adresse : connectez-vous pour retrouver vos points.');
                if ($compteCree) {
                    $this->addFlash('mesure', ['event' => 'inscription', 'methode' => 'reservation']);
                }
            }

            if (Reservation::MODE_ESPECES === $reservation->getModeAcompte()) {
                // Pas d'acompte : la demande est déjà envoyée (même adresse de retour que Stripe, pour la mesure d'audience).
                return $this->redirectToRoute('app_reservation_suivi', ['jeton' => $reservation->getJetonSuivi(), 'redirect_status' => 'succeeded']);
            }

            return $this->redirectToRoute('app_reservation_paiement', ['jeton' => $reservation->getJetonSuivi()]);
        }

        return $this->render('reservation/recapitulatif.html.twig', [
            'prestation' => $prestation,
            'supplement' => $supplement,
            'duo' => $duo,
            'parametres_choix' => self::parametresChoix($supplement, $duo, $reconstruction),
            'lignes_prix' => DetailPrix::pourDevis($devis, $prestation, $supplement, $duo),
            'a_payer' => $devis->aPayerCentimes(),
            'debut' => $debut,
            'fin' => $debut->modify(\sprintf('+%d minutes', $devis->dureeMinutes)),
            // Espèces seulement : aucun acompte à afficher.
            'acompte' => \in_array(Reservation::MODE_CARTE, $modes, true) ? $this->tarification->acompte($devis) : 0,
            'modes_paiement' => $modes,
            'formulaire' => $formulaire,
            'cliente' => $cliente,
            'solde' => null === $cliente ? null : $this->fidelite->solde($cliente),
            'points_gagnes' => $this->fidelite->pointsPour($devis->aPayerCentimes()),
            'cible_connexion' => $request->getPathInfo(),
        ], new Response(status: $formulaire->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/paiement/{jeton<[A-Za-z0-9_-]{22}>}', name: 'app_reservation_paiement', methods: ['GET'])]
    public function paiement(string $jeton): Response
    {
        $reservation = $this->reservationParJeton($jeton);
        if (StatutReservation::PAIEMENT_EN_COURS !== $reservation->getStatut() || null === $reservation->getStripePaymentIntentId()) {
            return $this->redirectToRoute('app_reservation_suivi', ['jeton' => $jeton]);
        }

        return $this->render('reservation/paiement.html.twig', [
            'reservation' => $reservation,
            'simulation' => $this->paiement->estSimulation(),
            'cle_publique' => $this->paiement->clePublique(),
            'secret_client' => $this->paiement->secretClient($reservation->getStripePaymentIntentId()),
        ]);
    }

    /**
     * Page de suivi (retour de Stripe après la saisie de la carte, lien des emails).
     * Si le webhook n'est pas encore passé, l'état de l'empreinte est vérifié directement auprès de Stripe.
     */
    #[Route('/suivi/{jeton<[A-Za-z0-9_-]{22}>}', name: 'app_reservation_suivi', methods: ['GET'])]
    public function suivi(string $jeton, Request $request): Response
    {
        $reservation = $this->reservationParJeton($jeton);

        if (StatutReservation::PAIEMENT_EN_COURS === $reservation->getStatut()
            && null !== $reservation->getStripePaymentIntentId()
            && !$this->paiement->estSimulation()
            && PaiementGateway::STATUT_AUTORISEE === $this->paiement->statut($reservation->getStripePaymentIntentId())) {
            $this->workflow->empreinteAutorisee($reservation);
        }
        // Retour du paiement du reste par carte (le webhook le confirme aussi).
        $retourReglement = $request->query->has('reglement');
        if ($retourReglement && !$this->paiement->estSimulation()) {
            $this->workflow->verifierSoldeParCarte($reservation);
        }

        return $this->render('reservation/suivi.html.twig', [
            'reservation' => $reservation,
            // Retour de Stripe après la saisie de la carte : la demande est envoyée (mesure d'audience, si acceptée).
            'mesure' => !$retourReglement && 'succeeded' === $request->query->getString('redirect_status')
                && \in_array($reservation->getStatut(), [StatutReservation::EN_ATTENTE, StatutReservation::CONFIRMEE], true)
                ? self::evenementReservation($reservation) : null,
            'limite_annulation' => $this->workflow->limiteAnnulationGratuite($reservation),
        ]);
    }

    /**
     * Paiement par carte du reste à payer, depuis le lien préparé par la prothésiste au rendez-vous
     * (téléphone de la cliente ou QR code affiché dans l'admin).
     */
    #[Route('/reglement/{jeton<[A-Za-z0-9_-]{22}>}', name: 'app_reservation_reglement', methods: ['GET'])]
    public function reglement(string $jeton): Response
    {
        $reservation = $this->reservationParJeton($jeton);
        $identifiant = $reservation->getSoldePaymentIntentId();
        if (null === $identifiant || $reservation->soldeEstRegle() || Reservation::MODE_CARTE !== $reservation->getSoldeMode()) {
            return $this->redirectToRoute('app_reservation_suivi', ['jeton' => $jeton]);
        }

        return $this->render('reservation/reglement.html.twig', [
            'reservation' => $reservation,
            'simulation' => $this->paiement->estSimulation(),
            'cle_publique' => $this->paiement->clePublique(),
            'secret_client' => $this->paiement->secretClient($identifiant),
        ]);
    }

    /** Développement sans clés Stripe uniquement : simule le paiement par carte du reste. */
    #[Route('/reglement/{jeton<[A-Za-z0-9_-]{22}>}/simuler', name: 'app_reservation_reglement_simuler', methods: ['POST'])]
    public function simulerReglement(string $jeton, Request $request): Response
    {
        if (!$this->paiement->estSimulation()) {
            throw $this->createNotFoundException();
        }
        if (!$this->isCsrfTokenValid('reglement_'.$jeton, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $this->workflow->soldePayeParCarte($this->reservationParJeton($jeton));

        return $this->redirectToRoute('app_reservation_suivi', ['jeton' => $jeton, 'reglement' => 1]);
    }

    /** Développement sans clés Stripe uniquement : simule la saisie d'une carte valide. */
    #[Route('/suivi/{jeton<[A-Za-z0-9_-]{22}>}/simuler', name: 'app_reservation_simuler', methods: ['POST'])]
    public function simuler(string $jeton, Request $request): Response
    {
        if (!$this->paiement->estSimulation()) {
            throw $this->createNotFoundException();
        }
        if (!$this->isCsrfTokenValid('simuler_'.$jeton, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $this->workflow->empreinteAutorisee($this->reservationParJeton($jeton));

        // Même adresse de retour que Stripe.
        return $this->redirectToRoute('app_reservation_suivi', ['jeton' => $jeton, 'redirect_status' => 'succeeded']);
    }

    /** Fiche de la cliente connectée, s'il y en a une (un compte admin n'en a pas). */
    private function ficheConnectee(): ?Client
    {
        $user = $this->getUser();

        return $user instanceof User ? $this->comptes->ficheDe($user) : null;
    }

    private function reservationParJeton(string $jeton): Reservation
    {
        return $this->reservations->findOneBy(['jetonSuivi' => $jeton])
            ?? throw $this->createNotFoundException('Réservation introuvable.');
    }

    /**
     * Complète la fiche de la cliente connectée (sa propre fiche, authentifiée) avec les coordonnées saisies.
     *
     * @return string|null message d'erreur, ou null si la fiche est à jour
     */
    private function completerFiche(Client $cliente, CoordonneesCliente $coordonnees): ?string
    {
        $telephone = CoordonneesCliente::normaliserTelephone($coordonnees->telephone);
        if (null === $telephone) {
            return 'Numéro de téléphone invalide.';
        }
        $autre = $this->clientes->findOneBy(['telephone' => $telephone]);
        if (null !== $autre && $autre !== $cliente) {
            return 'Ce numéro de téléphone est déjà associé à une autre fiche : appelez-moi pour que je les regroupe.';
        }

        $cliente->setPrenom($coordonnees->prenom)->setNom($coordonnees->nom)->setTelephone($telephone);
        $this->entityManager->flush();

        return null;
    }

    private function creneauPris(Prestation $prestation, ?Supplement $supplement = null, ?Prestation $duo = null, ?Reconstruction $reconstruction = null): Response
    {
        $this->addFlash('erreur', 'Ce créneau n\'est plus disponible. Choisissez-en un autre.');

        return $this->redirectToRoute('app_reservation_creneau', ['id' => $prestation->getId()] + self::parametresChoix($supplement, $duo, $reconstruction));
    }

    /**
     * Options lues dans l'adresse (?supplement=ID&duo=ID&ongles=N) et revérifiées : supplément proposé pour la prestation,
     * RDV duo activé et 2e prestation active, reconstruction proposée et nombre d'ongles autorisé.
     * Une option qui n'est plus valable renvoie au choix du créneau.
     *
     * @return array{0: ?Supplement, 1: ?Prestation, 2: ?Reconstruction}|Response
     */
    private function choix(Prestation $prestation, Request $request): array|Response
    {
        $idSupplement = $request->query->getString('supplement');
        $supplement = $this->supplements->findProposePour($prestation, $idSupplement);

        $idDuo = $request->query->getString('duo');
        $duo = '' !== $idDuo && ctype_digit($idDuo) && $this->tarification->duoActif() ? $this->prestations->find((int) $idDuo) : null;
        $duo = $duo instanceof Prestation && $duo->isActive() ? $duo : null;

        // « 0 » ou vide : sans reconstruction.
        $ongles = $request->query->getString('ongles');
        $reconstruction = ctype_digit($ongles) && (int) $ongles > 0 ? $this->tarification->reconstruction((int) $ongles) : null;
        $onglesInvalides = '' !== $ongles && '0' !== $ongles && null === $reconstruction;

        if (('' !== $idSupplement && null === $supplement) || ('' !== $idDuo && null === $duo) || $onglesInvalides) {
            $this->addFlash('erreur', 'Cette option n\'est plus proposée. Choisissez à nouveau vos options et votre créneau.');

            return $this->redirectToRoute('app_reservation_creneau', ['id' => $prestation->getId()]);
        }

        return [$supplement, $duo, $reconstruction];
    }

    private static function minutesEnPlus(?Supplement $supplement, ?Prestation $duo, ?Reconstruction $reconstruction): int
    {
        return ($supplement?->getDureeMinutes() ?? 0) + ($duo?->getDureeMinutes() ?? 0) + ($reconstruction->minutes ?? 0);
    }

    /**
     * Les options suivent la cliente d'étape en étape dans l'adresse (?supplement=ID&duo=ID&ongles=N).
     *
     * @return array<string, int>
     */
    private static function parametresChoix(?Supplement $supplement, ?Prestation $duo, ?Reconstruction $reconstruction): array
    {
        return array_filter(['supplement' => $supplement?->getId(), 'duo' => $duo?->getId(), 'ongles' => $reconstruction?->ongles], static fn (?int $valeur): bool => null !== $valeur);
    }

    private function exigerActive(Prestation $prestation): void
    {
        if (!$prestation->isActive()) {
            throw new NotFoundHttpException('Prestation indisponible.');
        }
    }

    /**
     * Événement de mesure d'audience, sans donnée personnelle (ni identité ni jeton de suivi).
     *
     * @return array<string, string|float>
     */
    private static function evenementReservation(Reservation $reservation): array
    {
        return [
            'event' => 'reservation_demandee',
            'transaction_id' => 'R'.$reservation->getId(),
            'prestation' => $reservation->getPrestation()->getNom(),
            'value' => $reservation->getMontantDuCentimes() / 100,
            'acompte' => $reservation->getAcompteCentimes() / 100,
            'currency' => 'EUR',
            'duo' => $reservation->estDuo() ? 'oui' : 'non',
        ];
    }
}
