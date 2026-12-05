<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ParametreRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Réglage modifiable depuis l'admin (clé / valeur entière).
 * Un réglage absent de la base prend sa valeur par défaut (DEFINITIONS).
 */
#[ORM\Entity(repositoryClass: ParametreRepository::class)]
class Parametre
{
    /** Acompte demandé à la réservation, en pourcentage du prix. */
    public const ACOMPTE_POURCENTAGE = 'reservation.acompte_pourcentage';
    /** Délai minimum avant un rendez-vous pour réserver, en heures. */
    public const DELAI_MIN_RESERVATION_HEURES = 'reservation.delai_min_heures';
    /** Annulation au moins ce nombre d'heures avant le rendez-vous : acompte remboursé. */
    public const ANNULATION_GRATUITE_HEURES = 'reservation.annulation_gratuite_heures';

    /** Points gagnés par euro réellement payé (rendez-vous honoré). */
    public const POINTS_PAR_EURO = 'fidelite.points_par_euro';
    /** Les points expirent après ce nombre de mois sans nouveau gain. */
    public const EXPIRATION_POINTS_MOIS = 'fidelite.expiration_mois';
    /** Points offerts à la création d'un compte (email vérifié). */
    public const BONUS_INSCRIPTION_POINTS = 'fidelite.bonus_inscription';
    /** Points offerts pour le questionnaire de satisfaction (QR code du salon), une fois par cliente. */
    public const QUESTIONNAIRE_POINTS = 'fidelite.points_questionnaire';
    /** Une récompense ne peut pas dépasser ce pourcentage du prix de la prestation. */
    public const REDUCTION_MAX_POURCENTAGE = 'fidelite.reduction_max_pourcentage';
    /** Nombre de visites sur 12 mois pour obtenir le statut « Cliente fidèle ». */
    public const FIDELE_VISITES = 'fidelite.statut_visites';
    /** Réservation ouverte ce nombre de jours à l'avance pour les clientes fidèles. */
    public const HORIZON_FIDELE_JOURS = 'fidelite.horizon_fidele_jours';
    /** Points de la marraine quand sa filleule vient pour la première fois. */
    public const PARRAINAGE_POINTS_MARRAINE = 'parrainage.points_marraine';
    /** Points de bienvenue de la filleule à son premier rendez-vous. */
    public const PARRAINAGE_POINTS_FILLEULE = 'parrainage.points_filleule';
    /** Nombre maximal de filleules récompensées par marraine sur 12 mois. */
    public const PARRAINAGE_MAX_PAR_AN = 'parrainage.max_par_an';
    /** Réservation en ligne avec acompte par carte (Stripe). */
    public const PAIEMENT_CARTE_ACTIF = 'paiement.carte_actif';
    /** Réservation en ligne sans acompte, tout réglé en espèces au rendez-vous. */
    public const PAIEMENT_ESPECES_ACTIF = 'paiement.especes_actif';
    /** Rendez-vous commençant à partir de cette heure : majoration du soir. */
    public const MAJORATION_SOIR_HEURE = 'reservation.majoration_soir_heure';
    /** Montant de la majoration du soir, en euros (0 = aucune). */
    public const MAJORATION_SOIR_EUROS = 'reservation.majoration_soir_euros';
    /** Offre « RDV duo » affichée et réservable en ligne (0/1). */
    public const DUO_ACTIF = 'duo.actif';
    /** Réduction du RDV duo, en % du prix des prestations. */
    public const DUO_REDUCTION_POURCENTAGE = 'duo.reduction_pourcentage';
    /** Option « Reconstruction d'ongles » proposée en réservant en ligne (0/1). */
    public const RECONSTRUCTION_ACTIVE = 'reconstruction.active';
    /** Prix de la reconstruction, en euros par ongle. */
    public const RECONSTRUCTION_PRIX_ONGLE = 'reconstruction.prix_ongle';
    /** Tarif dégressif : à partir de ce numéro d'ongle, prix du 2e palier (0 = pas de tarif dégressif). */
    public const RECONSTRUCTION_PALIER2_DES = 'reconstruction.palier2_des';
    /** Prix par ongle du 2e palier, en euros. */
    public const RECONSTRUCTION_PALIER2_PRIX = 'reconstruction.palier2_prix';
    /** Tarif dégressif : à partir de ce numéro d'ongle, prix du 3e palier (0 = pas de 3e palier). */
    public const RECONSTRUCTION_PALIER3_DES = 'reconstruction.palier3_des';
    /** Prix par ongle du 3e palier, en euros. */
    public const RECONSTRUCTION_PALIER3_PRIX = 'reconstruction.palier3_prix';
    /** Durée ajoutée au rendez-vous, en minutes par ongle. */
    public const RECONSTRUCTION_MINUTES_ONGLE = 'reconstruction.minutes_ongle';
    /** Nombre maximum d'ongles à reconstruire choisi en ligne. */
    public const RECONSTRUCTION_MAX_ONGLES = 'reconstruction.max_ongles';
    /** Statut VIP : points gagnés au total (depuis toujours) pour le débloquer (0 = désactivé). */
    public const PRIVILEGE_SEUIL_POINTS = 'privilege.seuil_points';
    /** Réduction VIP la première année, en %. */
    public const PRIVILEGE_REDUCTION_DEPART = 'privilege.reduction_depart';
    /** Réduction ajoutée chaque année de fidélité confirmée, en %. */
    public const PRIVILEGE_REDUCTION_PAS = 'privilege.reduction_pas';
    /** Plafond de la réduction VIP, en %. */
    public const PRIVILEGE_REDUCTION_MAX = 'privilege.reduction_max';
    /** Rendez-vous honorés par an pour faire monter la réduction VIP. */
    public const PRIVILEGE_VISITES_ANNUELLES = 'privilege.visites_annuelles';

    /** Boutique press-on ouverte au public (0/1). */
    public const BOUTIQUE_ACTIVE = 'boutique.active';
    /** Livraison offerte à partir de ce montant d'articles, en euros (0 = jamais offerte). */
    public const BOUTIQUE_FRANCO_EUROS = 'boutique.franco_euros';
    /** Délai de fabrication annoncé avant l'expédition, en jours ouvrés. */
    public const BOUTIQUE_DELAI_FABRICATION_JOURS = 'boutique.delai_fabrication_jours';
    /** Poids du colis déclaré au transporteur, en grammes. */
    public const BOUTIQUE_POIDS_COLIS_GRAMMES = 'boutique.poids_colis_grammes';

    /**
     * Réglages proposés dans l'admin : libellé, aide, valeur par défaut, minimum, maximum.
     *
     * @var array<string, array{0: string, 1: string, 2: int, 3: int, 4: int}>
     */
    public const DEFINITIONS = [
        self::PAIEMENT_CARTE_ACTIF => ['Réservation en ligne : acompte par carte', 'La cliente bloque l\'acompte par carte (Stripe), débité à la validation.', 1, 0, 1],
        self::PAIEMENT_ESPECES_ACTIF => ['Réservation en ligne : paiement en espèces au rendez-vous', 'Sans acompte : la demande arrive directement en validation, tout est réglé au salon.', 0, 0, 1],
        self::ACOMPTE_POURCENTAGE => ['Acompte (% du prix)', 'Bloqué à la demande, débité à la validation.', 30, 0, 100],
        self::DELAI_MIN_RESERVATION_HEURES => ['Délai minimum de réservation (heures)', 'Aucun créneau proposé avant ce délai.', 24, 0, 168],
        self::ANNULATION_GRATUITE_HEURES => ['Annulation gratuite jusqu\'à (heures avant)', 'Plus tard, l\'acompte est conservé. En cas d\'absence, il est toujours conservé.', 48, 0, 336],
        self::POINTS_PAR_EURO => ['Points par euro payé', 'Crédités quand le rendez-vous est honoré, sur le prix payé après réduction.', 1, 0, 10],
        self::EXPIRATION_POINTS_MOIS => ['Expiration des points (mois sans visite)', 'Un email prévient la cliente 30 jours avant.', 12, 1, 60],
        self::BONUS_INSCRIPTION_POINTS => ['Bonus à la création du compte (points)', 'Offert une seule fois, après vérification de l\'email.', 20, 0, 500],
        self::QUESTIONNAIRE_POINTS => ['Questionnaire de satisfaction (points)', 'Offerts une seule fois par cliente déjà venue au salon, quand elle répond au questionnaire de l\'affiche QR code. Jamais en échange d\'un avis Google (interdit par Google). 0 = sans points.', 10, 0, 100],
        self::REDUCTION_MAX_POURCENTAGE => ['Récompense maximale (% du prix)', 'Une récompense en ligne ne peut pas dépasser cette part du prix.', 50, 0, 100],
        self::FIDELE_VISITES => ['Statut « Cliente fidèle » (visites sur 12 mois)', 'Visites honorées nécessaires pour obtenir le statut.', 8, 1, 52],
        self::HORIZON_FIDELE_JOURS => ['Réservation à l\'avance pour les fidèles (jours)', 'Les autres clientes réservent jusqu\'à 28 jours à l\'avance.', 56, 28, 180],
        self::PARRAINAGE_POINTS_MARRAINE => ['Parrainage : points de la marraine', 'Versés au premier rendez-vous honoré de la filleule. 0 = parrainage désactivé.', 50, 0, 500],
        self::PARRAINAGE_POINTS_FILLEULE => ['Parrainage : points de la filleule', 'Versés à son premier rendez-vous honoré, en plus des points de la visite.', 25, 0, 500],
        self::PARRAINAGE_MAX_PAR_AN => ['Parrainage : filleules récompensées par an', 'Au-delà, les parrainages ne rapportent plus de points à la marraine pendant 12 mois.', 10, 1, 100],
        self::MAJORATION_SOIR_HEURE => ['Majoration du soir : à partir de (heure)', 'Un rendez-vous qui COMMENCE à cette heure ou plus tard est majoré. Exemple : 19 = à partir de 19 h 00.', 19, 0, 23],
        self::MAJORATION_SOIR_EUROS => ['Majoration du soir (euros)', 'Ajoutée au prix, jamais réduite par les remises. 0 = pas de majoration.', 0, 0, 100],
        self::DUO_ACTIF => ['Proposer le RDV duo', 'Affiche l\'offre « RDV duo » (deux personnes à la suite) dans les prestations et la réservation en ligne.', 0, 0, 1],
        self::DUO_REDUCTION_POURCENTAGE => ['RDV duo : réduction (%)', 'Sur le prix total des prestations du duo (hors majoration du soir).', 10, 0, 50],
        self::RECONSTRUCTION_ACTIVE => ['Proposer la reconstruction d\'ongles', 'En réservant en ligne, la cliente peut ajouter une reconstruction et choisir le nombre d\'ongles : le prix et la durée du rendez-vous s\'ajustent.', 0, 0, 1],
        self::RECONSTRUCTION_PRIX_ONGLE => ['Reconstruction : prix par ongle (euros)', 'Prix normal de chaque ongle (les premiers, si un tarif dégressif est réglé ci-dessous). Multiplié par le nombre d\'ongles choisi. La remise duo ou VIP s\'applique aussi sur ce montant.', 5, 0, 50],
        self::RECONSTRUCTION_PALIER2_DES => ['Reconstruction dégressive : 2e tarif à partir du … ongle', 'Ex. 4 : à partir du 4e ongle, chaque ongle coûte le 2e tarif (les premiers gardent le prix normal). 0 = pas de tarif dégressif.', 4, 0, 10],
        self::RECONSTRUCTION_PALIER2_PRIX => ['Reconstruction dégressive : 2e tarif par ongle (euros)', 'Prix de chaque ongle à partir du seuil ci-dessus.', 4, 0, 50],
        self::RECONSTRUCTION_PALIER3_DES => ['Reconstruction dégressive : 3e tarif à partir du … ongle', 'Ex. 7 : à partir du 7e ongle, chaque ongle coûte le 3e tarif. Doit être après le seuil du 2e tarif. 0 = pas de 3e tarif.', 7, 0, 10],
        self::RECONSTRUCTION_PALIER3_PRIX => ['Reconstruction dégressive : 3e tarif par ongle (euros)', 'Prix de chaque ongle à partir du seuil ci-dessus.', 3, 0, 50],
        self::RECONSTRUCTION_MINUTES_ONGLE => ['Reconstruction : durée par ongle (minutes)', 'Ajoutée à la durée du rendez-vous, pour ne proposer que les créneaux assez longs.', 10, 0, 60],
        self::RECONSTRUCTION_MAX_ONGLES => ['Reconstruction : nombre maximum d\'ongles', 'Au-delà, la cliente vous appelle (ou choisit une pose complète).', 10, 1, 10],
        self::PRIVILEGE_SEUIL_POINTS => ['Statut VIP : points cumulés pour le débloquer', 'Total des points gagnés depuis toujours (rendez-vous, bienvenue, parrainage, corrections), même s\'ils ont été utilisés. 0 = désactivé.', 480, 0, 5000],
        self::PRIVILEGE_REDUCTION_DEPART => ['Statut VIP : réduction de départ (%)', 'Accordée dès que le seuil est atteint, à vie.', 5, 0, 50],
        self::PRIVILEGE_REDUCTION_PAS => ['Statut VIP : bonus par année confirmée (%)', 'Ajouté à chaque anniversaire si la cliente a fait assez de rendez-vous dans l\'année.', 5, 0, 20],
        self::PRIVILEGE_REDUCTION_MAX => ['Statut VIP : plafond (%)', 'La réduction ne dépasse jamais ce pourcentage.', 15, 0, 50],
        self::PRIVILEGE_VISITES_ANNUELLES => ['Statut VIP : rendez-vous par an pour monter', 'À l\'anniversaire, la réduction augmente si la cliente a fait au moins ce nombre de rendez-vous ; sinon elle reste au même niveau (le statut n\'est jamais perdu).', 8, 1, 52],
        self::BOUTIQUE_ACTIVE => ['Boutique press-on ouverte', 'Affiche la boutique (menu, accueil) et accepte les commandes. Avant d\'ouvrir : prix et tarifs de livraison (Boutique → Articles et tarifs), tailles de vos capsules, Sendcloud configuré, conditions de vente relues.', 0, 0, 1],
        self::BOUTIQUE_FRANCO_EUROS => ['Boutique : livraison offerte dès (euros)', 'Montant des articles (hors livraison) à partir duquel la livraison est gratuite. 0 = jamais offerte.', 0, 0, 1000],
        self::BOUTIQUE_DELAI_FABRICATION_JOURS => ['Boutique : délai de fabrication (jours ouvrés)', 'Annoncé à la cliente avant le paiement et dans l\'email de confirmation : délai avant l\'expédition.', 7, 1, 60],
        self::BOUTIQUE_POIDS_COLIS_GRAMMES => ['Boutique : poids du colis (grammes)', 'Déclaré au transporteur pour l\'étiquette : boîte, 10 press-on, pads et kit de pose. Pesez un colis prêt et ajoutez une marge.', 150, 20, 2000],
    ];

    /** Réglage oui / non (minimum 0, maximum 1) : affiché comme un interrupteur dans l'admin. */
    public static function estOuiNon(string $cle): bool
    {
        $definition = self::DEFINITIONS[$cle] ?? null;

        return null !== $definition && 0 === $definition[3] && 1 === $definition[4];
    }

    #[ORM\Id]
    #[ORM\Column(length: 64)]
    private string $cle;

    #[ORM\Column(length: 255)]
    private string $valeur;

    public function __construct(string $cle, string $valeur)
    {
        $this->cle = $cle;
        $this->valeur = $valeur;
    }

    public function getCle(): string
    {
        return $this->cle;
    }

    public function getValeur(): string
    {
        return $this->valeur;
    }

    public function setValeur(string $valeur): static
    {
        $this->valeur = $valeur;

        return $this;
    }
}
