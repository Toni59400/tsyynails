<?php

declare(strict_types=1);

namespace App\Service\Boutique;

use App\Entity\Client;
use App\Entity\Commande;
use App\Entity\Parametre;
use App\Enum\ModeLivraison;
use App\Enum\StatutCommande;
use App\Enum\TypeProduitPressOn;
use App\Repository\ParametreRepository;
use App\Service\Boutique\Expedition\Expedition;
use App\Service\Boutique\Expedition\ExpeditionException;
use App\Service\Boutique\Expedition\PointRelais;
use App\Service\Fidelite\ProgrammeFidelite;
use App\Service\Paiement\PaiementGateway;
use App\Service\Reservation\CoordonneesCliente;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Seul point d'entrée des changements de statut d'une commande de press-on :
 * paiement en cours → payée (à fabriquer) → expédiée (étiquette) ou prête au salon → livrée / remise.
 * Toute transition non prévue est refusée (\LogicException, message affichable).
 */
final class CommandeWorkflow
{
    /** Délai laissé pour payer avant d'annuler la commande (page fermée, carte refusée). */
    public const DELAI_PAIEMENT_HEURES = 24;

    /** Statuts Sendcloud qui signifient que le colis est arrivé. */
    private const STATUTS_LIVRES = ['DELIVERED', 'COLLECTED_BY_CUSTOMER'];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly PaiementGateway $paiement,
        private readonly Expedition $expedition,
        private readonly TarificationBoutique $tarification,
        private readonly ProgrammeFidelite $fidelite,
        private readonly NotificationsCommande $notifications,
        private readonly ParametreRepository $parametres,
        private readonly ProduitsPressOn $produits,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Enregistre la commande et prépare le paiement par carte (PaymentIntent, capture immédiate).
     * Montants recalculés ici, jamais repris du navigateur.
     */
    public function creer(KitPressOn $kit, CoordonneesCommande $saisie, ?Client $cliente, ?PointRelais $pointRelais): Commande
    {
        $mode = $saisie->modeLivraison ?? throw new \LogicException('Choisissez un mode de livraison.');
        $devis = $this->tarification->devis($kit, $saisie->padsSupplementaires, $saisie->kitsSupplementaires, $mode);
        $telephone = CoordonneesCliente::normaliserTelephone($saisie->telephone) ?? throw new \LogicException('Numéro de téléphone invalide.');

        $commande = new Commande(
            $cliente,
            $saisie->prenom,
            $saisie->nom,
            mb_strtolower(trim($saisie->email)),
            $telephone,
            $mode,
            $kit->configuration(),
            $devis->lignesAvecLivraison(),
            $devis->sousTotalCentimes,
            $devis->fraisPortCentimes,
            $this->clock->now(),
        );
        $demande = $this->produits->demandeDe($kit->produit);
        if (TypeProduitPressOn::DEVIS === $kit->typeProduit() && !$demande?->estCommandable($this->clock->now())) {
            throw new \LogicException('Cette proposition n\'est plus valable : contactez-moi ou envoyez une nouvelle demande.');
        }
        $commande->pourProduit($kit->typeProduit(), $demande);
        $commande->ajouterComplements($saisie->padsSupplementaires, $saisie->kitsSupplementaires)->setNoteCliente($saisie->noteCliente);
        if (ModeLivraison::DOMICILE === $mode) {
            $commande->livrerADomicile((string) $saisie->adresseLigne1, $saisie->adresseLigne2, (string) $saisie->codePostal, (string) $saisie->ville);
        } elseif (ModeLivraison::POINT_RELAIS === $mode) {
            if (null === $pointRelais) {
                throw new \LogicException('Choisissez votre point relais dans la liste.');
            }
            $commande->livrerEnPointRelais($pointRelais->id, $pointRelais->copie());
        }

        // Référence sur 8 caractères parmi 31 (≈ 850 milliards de possibilités) : collision négligeable, la contrainte d'unicité veille.
        $this->entityManager->persist($commande);
        $this->entityManager->flush();

        try {
            // Métadonnées : identifiants techniques seulement, jamais de donnée personnelle.
            $paiement = $this->paiement->creerPaiement($commande->getTotalCentimes(), 'Press-on '.$commande->getReference(), [
                'commande' => (string) $commande->getId(),
                'reference' => $commande->getReference(),
            ]);
        } catch (\Throwable $erreur) {
            $commande->marquerAnnulee($this->clock->now(), false);
            $this->entityManager->flush();

            throw $erreur;
        }
        $commande->setStripePaymentIntentId($paiement->identifiant);
        $this->entityManager->flush();

        return $commande;
    }

    /** Paiement confirmé (webhook Stripe ou retour de la page de paiement). Idempotent. */
    public function paiementRecu(Commande $commande): void
    {
        if (StatutCommande::PAIEMENT_EN_COURS !== $commande->getStatut()) {
            return;
        }

        $commande->marquerPayee($this->clock->now());
        $commande->getDemandeDevis()?->marquerCommandee($this->clock->now());
        $this->entityManager->flush();
        $this->logger->notice('Commande payée.', ['commande' => $commande->getId()]);
        $this->notifications->payee($commande);
    }

    /** Vérifie directement chez Stripe si le webhook n'est pas encore passé. */
    public function verifierPaiement(Commande $commande): void
    {
        $identifiant = $commande->getStripePaymentIntentId();
        if (StatutCommande::PAIEMENT_EN_COURS === $commande->getStatut() && null !== $identifiant && !$this->paiement->estSimulation()
            && PaiementGateway::STATUT_PAYE === $this->paiement->statut($identifiant)) {
            $this->paiementRecu($commande);
        }
    }

    /**
     * Crée l'étiquette chez le transporteur (Sendcloud), puis prévient la cliente avec le lien de suivi.
     *
     * @throws ExpeditionException
     */
    public function expedier(Commande $commande, string $auteur): void
    {
        $this->exigerStatut($commande, StatutCommande::PAYEE, 'Seule une commande payée, pas encore expédiée, peut recevoir une étiquette.');
        if (!$commande->getModeLivraison()->estExpedie()) {
            throw new \LogicException('Cette commande est à retirer au salon : utilisez « Prête à retirer ».');
        }
        $codeTransport = $this->tarification->article($commande->getModeLivraison()->codeArticle())->getCodeTransport();
        if (null === $codeTransport) {
            throw new \LogicException('Aucune option de transport n\'est renseignée pour ce mode de livraison (Boutique → Articles et tarifs).');
        }

        $envoi = $this->expedition->creerEnvoi($commande, $codeTransport, $this->parametres->valeur(Parametre::BOUTIQUE_POIDS_COLIS_GRAMMES));
        $commande->enregistrerEnvoi($envoi->envoiId, $envoi->colisId, $envoi->transporteur, $envoi->numeroSuivi, $envoi->urlSuivi);
        $this->terminerExpedition($commande, $auteur);
    }

    /**
     * Suivi saisi à la main (colis déposé sans Sendcloud, ou correction du lien de suivi).
     */
    public function saisirSuivi(Commande $commande, string $transporteur, string $numero, ?string $url, string $auteur): void
    {
        if (!$commande->getModeLivraison()->estExpedie() || !\in_array($commande->getStatut(), [StatutCommande::PAYEE, StatutCommande::EXPEDIEE], true)) {
            throw new \LogicException('Le suivi se saisit pour une commande payée à expédier, ou déjà expédiée.');
        }
        $transporteur = trim($transporteur);
        $numero = trim($numero);
        $url = null === $url || '' === trim($url) ? null : trim($url);
        if ('' === $transporteur || '' === $numero || mb_strlen($transporteur) > 60 || mb_strlen($numero) > 80) {
            throw new \LogicException('Indiquez le transporteur et le numéro de suivi.');
        }
        if (null !== $url && (!str_starts_with($url, 'https://') || false === filter_var($url, \FILTER_VALIDATE_URL) || mb_strlen($url) > 500)) {
            throw new \LogicException('Le lien de suivi doit être une adresse https:// du site du transporteur.');
        }

        $dejaExpediee = StatutCommande::EXPEDIEE === $commande->getStatut();
        $commande->enregistrerEnvoi($commande->getEnvoiId(), $commande->getColisId(), $transporteur, $numero, $url);
        if ($dejaExpediee) {
            $this->entityManager->flush();
            $this->logger->notice('Suivi de commande corrigé.', ['commande' => $commande->getId(), 'par' => $auteur]);

            return;
        }
        $this->terminerExpedition($commande, $auteur);
    }

    /** Retrait au salon : le kit est prêt, la cliente est prévenue. */
    public function preparerRetrait(Commande $commande, string $auteur): void
    {
        $this->exigerStatut($commande, StatutCommande::PAYEE, 'Seule une commande payée peut être marquée prête.');
        if (ModeLivraison::RETRAIT_SALON !== $commande->getModeLivraison()) {
            throw new \LogicException('Cette commande est à expédier.');
        }

        $commande->marquerPrete($this->clock->now());
        $this->fidelite->crediterAchat($commande);
        $this->entityManager->flush();
        $this->logger->notice('Commande prête au salon.', ['commande' => $commande->getId(), 'par' => $auteur]);
        $this->notifications->prete($commande);
    }

    /** Colis livré (confirmé à la main) ou kit remis à la cliente au salon. */
    public function marquerLivree(Commande $commande, string $auteur): void
    {
        if (!\in_array($commande->getStatut(), [StatutCommande::EXPEDIEE, StatutCommande::PRETE], true)) {
            throw new \LogicException('Seule une commande expédiée ou prête au salon peut être marquée livrée.');
        }

        $commande->marquerLivree($this->clock->now());
        $this->entityManager->flush();
        $this->logger->notice('Commande livrée.', ['commande' => $commande->getId(), 'par' => $auteur]);
    }

    /**
     * Suivi automatique (tâche horaire, webhook Sendcloud) : passe la commande en livrée quand le transporteur le confirme.
     *
     * @return bool vrai si la commande vient d'être marquée livrée
     */
    public function actualiserLivraison(Commande $commande): bool
    {
        if (StatutCommande::EXPEDIEE !== $commande->getStatut() || null === $commande->getEnvoiId()) {
            return false;
        }

        $statut = $this->expedition->statutColis($commande->getEnvoiId());
        if (null === $statut || !\in_array(strtoupper($statut), self::STATUTS_LIVRES, true)) {
            return false;
        }
        $commande->marquerLivree($this->clock->now());
        $this->entityManager->flush();

        return true;
    }

    /**
     * Annulation par le salon : paiement en cours abandonné, ou commande payée remboursée en totalité.
     * Après l'expédition, un remboursement se fait depuis Stripe (retour du colis à organiser avec la cliente).
     */
    public function annuler(Commande $commande, string $auteur): void
    {
        if (StatutCommande::PAIEMENT_EN_COURS === $commande->getStatut()) {
            $this->abandonner($commande);
            $this->logger->notice('Commande non payée annulée.', ['commande' => $commande->getId(), 'par' => $auteur]);

            return;
        }
        $this->exigerStatut($commande, StatutCommande::PAYEE, 'Une commande expédiée, prête ou déjà annulée ne s\'annule plus ici. Pour un geste commercial, remboursez depuis votre tableau de bord Stripe.');

        $identifiant = $commande->getStripePaymentIntentId();
        if (null !== $identifiant) {
            $this->paiement->rembourser($identifiant);
        }
        $commande->marquerAnnulee($this->clock->now(), true);
        $this->entityManager->flush();
        $this->logger->notice('Commande annulée et remboursée.', ['commande' => $commande->getId(), 'par' => $auteur]);
        $this->notifications->remboursee($commande);
    }

    /**
     * Paiement jamais terminé (tâche horaire) : vérifié une dernière fois chez Stripe, puis annulé.
     */
    public function expirer(Commande $commande): void
    {
        if (StatutCommande::PAIEMENT_EN_COURS !== $commande->getStatut()) {
            return;
        }
        $identifiant = $commande->getStripePaymentIntentId();
        if (null !== $identifiant && !$this->paiement->estSimulation() && PaiementGateway::STATUT_PAYE === $this->paiement->statut($identifiant)) {
            $this->paiementRecu($commande);

            return;
        }

        $this->abandonner($commande);
    }

    private function abandonner(Commande $commande): void
    {
        $identifiant = $commande->getStripePaymentIntentId();
        if (null !== $identifiant) {
            $this->paiement->annuler($identifiant);
        }
        $commande->marquerAnnulee($this->clock->now(), false);
        $this->entityManager->flush();
    }

    private function terminerExpedition(Commande $commande, string $auteur): void
    {
        $commande->marquerExpediee($this->clock->now());
        $this->fidelite->crediterAchat($commande);
        $this->entityManager->flush();
        $this->logger->notice('Commande expédiée.', ['commande' => $commande->getId(), 'par' => $auteur]);
        $this->notifications->expediee($commande);
    }

    private function exigerStatut(Commande $commande, StatutCommande $attendu, string $message): void
    {
        if ($attendu !== $commande->getStatut()) {
            throw new \LogicException($message);
        }
    }
}
