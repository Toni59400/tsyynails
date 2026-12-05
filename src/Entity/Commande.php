<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ModeLivraison;
use App\Enum\StatutCommande;
use App\Enum\TypeProduitPressOn;
use App\Repository\CommandeRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Commande de press-on (modèle de la collection, création au créateur ou création sur devis), payée par carte puis expédiée.
 *
 * Données personnelles (minimisation) : nom, email et téléphone pour la livraison et le suivi,
 * adresse seulement pour la livraison à domicile (en point relais, seule l'adresse du relais est gardée).
 * Anonymisée 3 ans après la livraison ; montants et contenu conservés 10 ans (comptabilité).
 * La configuration et les lignes sont une copie figée au moment de la commande.
 */
#[ORM\Entity(repositoryClass: CommandeRepository::class)]
#[ORM\Index(name: 'idx_commande_statut', fields: ['statut', 'creeLe'])]
class Commande
{
    /** Alphabet sans caractères ambigus (0/O, 1/I/L) : la référence se lit au téléphone. */
    private const ALPHABET_REFERENCE = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Référence lisible (PO-7K3P9X2M), sur le colis et dans les emails. */
    #[ORM\Column(length: 12, unique: true)]
    private string $reference;

    /** Jeton de la page de suivi (sans compte) : 128 bits aléatoires, base64url. */
    #[ORM\Column(length: 22, unique: true)]
    private string $jetonSuivi;

    #[ORM\Column(length: 20, enumType: StatutCommande::class)]
    private StatutCommande $statut = StatutCommande::PAIEMENT_EN_COURS;

    #[ORM\Column(length: 20, enumType: TypeProduitPressOn::class, options: ['default' => 'sur_mesure'])]
    private TypeProduitPressOn $typeProduit = TypeProduitPressOn::SUR_MESURE;

    /** Demande de devis à l'origine de la commande (création d'après une photo d'inspiration). */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?DemandeDevis $demandeDevis = null;

    /** Fiche de la cliente connectée au moment de la commande (points de fidélité), sinon null. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Client $client;

    #[ORM\Column(length: 100)]
    private string $prenom;

    #[ORM\Column(length: 100)]
    private string $nom;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $email;

    /** E.164, demandé par les transporteurs pour prévenir de l'arrivée du colis. */
    #[ORM\Column(length: 20, nullable: true)]
    private ?string $telephone;

    #[ORM\Column(length: 20, enumType: ModeLivraison::class)]
    private ModeLivraison $modeLivraison;

    #[ORM\Column(length: 150, nullable: true)]
    private ?string $adresseLigne1 = null;

    #[ORM\Column(length: 150, nullable: true)]
    private ?string $adresseLigne2 = null;

    #[ORM\Column(length: 10, nullable: true)]
    private ?string $codePostal = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $ville = null;

    #[ORM\Column(length: 2)]
    private string $pays = 'FR';

    /** Point relais choisi (identifiant Sendcloud) et sa copie lisible. */
    #[ORM\Column(nullable: true)]
    private ?int $pointRelaisId = null;

    /** @var array{nom: string, adresse: string, code_postal: string, ville: string, transporteur: string}|null */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $pointRelais = null;

    /**
     * Copie figée du kit (tailles, choix de chaque ongle avec nom, couleur et supplément).
     *
     * @var array<string, mixed>
     */
    #[ORM\Column(type: Types::JSON)]
    private array $configuration;

    /**
     * Lignes du prix au moment de la commande.
     *
     * @var list<array{libelle: string, quantite: int, unitaire: int, montant: int}>
     */
    #[ORM\Column(type: Types::JSON)]
    private array $lignes;

    #[ORM\Column]
    private int $sousTotalCentimes;

    #[ORM\Column]
    private int $fraisPortCentimes;

    #[ORM\Column]
    private int $totalCentimes;

    /** Nombre de sachets de pads et de kits de pose ajoutés au pack (préparation du colis). */
    #[ORM\Column]
    private int $padsSupplementaires = 0;

    #[ORM\Column]
    private int $kitsSupplementaires = 0;

    /** Message facultatif de la cliente (précision sur un motif…). */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $noteCliente = null;

    #[ORM\Column(length: 255, nullable: true, unique: true)]
    private ?string $stripePaymentIntentId = null;

    #[ORM\Column]
    private \DateTimeImmutable $creeLe;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $payeeLe = null;

    /** Colis expédié, ou kit prêt à retirer au salon. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $expedieeLe = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $livreeLe = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $annuleeLe = null;

    /** Envoi Sendcloud (identifiant de l'expédition et du colis), pour l'étiquette et le suivi. */
    #[ORM\Column(length: 64, nullable: true)]
    private ?string $envoiId = null;

    #[ORM\Column(nullable: true)]
    private ?int $colisId = null;

    #[ORM\Column(length: 60, nullable: true)]
    private ?string $transporteur = null;

    #[ORM\Column(length: 80, nullable: true)]
    private ?string $numeroSuivi = null;

    #[ORM\Column(length: 500, nullable: true)]
    private ?string $urlSuivi = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $anonymiseeLe = null;

    /**
     * @param array<string, mixed>                                                     $configuration
     * @param list<array{libelle: string, quantite: int, unitaire: int, montant: int}> $lignes
     */
    public function __construct(
        ?Client $client,
        string $prenom,
        string $nom,
        string $email,
        string $telephone,
        ModeLivraison $modeLivraison,
        array $configuration,
        array $lignes,
        int $sousTotalCentimes,
        int $fraisPortCentimes,
        \DateTimeImmutable $creeLe,
    ) {
        $this->client = $client;
        $this->prenom = trim($prenom);
        $this->nom = trim($nom);
        $this->email = $email;
        $this->telephone = $telephone;
        $this->modeLivraison = $modeLivraison;
        $this->configuration = $configuration;
        $this->lignes = $lignes;
        $this->sousTotalCentimes = $sousTotalCentimes;
        $this->fraisPortCentimes = $fraisPortCentimes;
        $this->totalCentimes = $sousTotalCentimes + $fraisPortCentimes;
        $this->creeLe = $creeLe;
        $this->jetonSuivi = rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');
        $this->reference = self::genererReference();
    }

    public static function genererReference(): string
    {
        $code = '';
        for ($i = 0; $i < 8; ++$i) {
            $code .= self::ALPHABET_REFERENCE[random_int(0, \strlen(self::ALPHABET_REFERENCE) - 1)];
        }

        return 'PO-'.$code;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getReference(): string
    {
        return $this->reference;
    }

    public function getJetonSuivi(): string
    {
        return $this->jetonSuivi;
    }

    public function getStatut(): StatutCommande
    {
        return $this->statut;
    }

    public function getTypeProduit(): TypeProduitPressOn
    {
        return $this->typeProduit;
    }

    public function getDemandeDevis(): ?DemandeDevis
    {
        return $this->demandeDevis;
    }

    public function pourProduit(TypeProduitPressOn $type, ?DemandeDevis $demande): static
    {
        $this->typeProduit = $type;
        $this->demandeDevis = $demande;

        return $this;
    }

    /**
     * Copie du modèle ou de la demande de devis commandée (nom, prix, photo), null pour une création au créateur.
     *
     * @return array<string, mixed>|null
     */
    public function getProduit(): ?array
    {
        $produit = $this->configuration['produit'] ?? null;

        return \is_array($produit) ? $produit : null;
    }

    public function getClient(): ?Client
    {
        return $this->client;
    }

    public function getPrenom(): string
    {
        return $this->prenom;
    }

    public function getNom(): string
    {
        return $this->nom;
    }

    public function getNomComplet(): string
    {
        return trim($this->prenom.' '.$this->nom);
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function getTelephone(): ?string
    {
        return $this->telephone;
    }

    public function getModeLivraison(): ModeLivraison
    {
        return $this->modeLivraison;
    }

    public function livrerADomicile(string $ligne1, ?string $ligne2, string $codePostal, string $ville): static
    {
        $this->adresseLigne1 = trim($ligne1);
        $this->adresseLigne2 = null === $ligne2 || '' === trim($ligne2) ? null : trim($ligne2);
        $this->codePostal = trim($codePostal);
        $this->ville = trim($ville);

        return $this;
    }

    /**
     * @param array{nom: string, adresse: string, code_postal: string, ville: string, transporteur: string} $point
     */
    public function livrerEnPointRelais(int $id, array $point): static
    {
        $this->pointRelaisId = $id;
        $this->pointRelais = $point;

        return $this;
    }

    public function getAdresseLigne1(): ?string
    {
        return $this->adresseLigne1;
    }

    public function getAdresseLigne2(): ?string
    {
        return $this->adresseLigne2;
    }

    public function getCodePostal(): ?string
    {
        return $this->codePostal;
    }

    public function getVille(): ?string
    {
        return $this->ville;
    }

    public function getPays(): string
    {
        return $this->pays;
    }

    public function getPointRelaisId(): ?int
    {
        return $this->pointRelaisId;
    }

    /**
     * @return array{nom: string, adresse: string, code_postal: string, ville: string, transporteur: string}|null
     */
    public function getPointRelais(): ?array
    {
        return $this->pointRelais;
    }

    /** Adresse de livraison en une ligne (admin, emails). */
    public function getAdresseLivraison(): string
    {
        if (ModeLivraison::RETRAIT_SALON === $this->modeLivraison) {
            return 'Retrait au salon';
        }
        if (ModeLivraison::POINT_RELAIS === $this->modeLivraison && null !== $this->pointRelais) {
            return \sprintf('%s, %s, %s %s', $this->pointRelais['nom'], $this->pointRelais['adresse'], $this->pointRelais['code_postal'], $this->pointRelais['ville']);
        }

        return implode(', ', array_filter([$this->adresseLigne1, $this->adresseLigne2, trim(($this->codePostal ?? '').' '.($this->ville ?? ''))]));
    }

    /**
     * @return array<string, mixed>
     */
    public function getConfiguration(): array
    {
        return $this->configuration;
    }

    /**
     * @return list<array{libelle: string, quantite: int, unitaire: int, montant: int}>
     */
    public function getLignes(): array
    {
        return $this->lignes;
    }

    public function getSousTotalCentimes(): int
    {
        return $this->sousTotalCentimes;
    }

    public function getFraisPortCentimes(): int
    {
        return $this->fraisPortCentimes;
    }

    public function getTotalCentimes(): int
    {
        return $this->totalCentimes;
    }

    public function getPadsSupplementaires(): int
    {
        return $this->padsSupplementaires;
    }

    public function getKitsSupplementaires(): int
    {
        return $this->kitsSupplementaires;
    }

    public function ajouterComplements(int $pads, int $kits): static
    {
        $this->padsSupplementaires = $pads;
        $this->kitsSupplementaires = $kits;

        return $this;
    }

    public function getNoteCliente(): ?string
    {
        return $this->noteCliente;
    }

    public function setNoteCliente(?string $note): static
    {
        $this->noteCliente = null === $note || '' === trim($note) ? null : trim($note);

        return $this;
    }

    public function getStripePaymentIntentId(): ?string
    {
        return $this->stripePaymentIntentId;
    }

    public function setStripePaymentIntentId(string $identifiant): static
    {
        $this->stripePaymentIntentId = $identifiant;

        return $this;
    }

    public function getCreeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }

    public function getPayeeLe(): ?\DateTimeImmutable
    {
        return $this->payeeLe;
    }

    public function getExpedieeLe(): ?\DateTimeImmutable
    {
        return $this->expedieeLe;
    }

    public function getLivreeLe(): ?\DateTimeImmutable
    {
        return $this->livreeLe;
    }

    public function getAnnuleeLe(): ?\DateTimeImmutable
    {
        return $this->annuleeLe;
    }

    public function getEnvoiId(): ?string
    {
        return $this->envoiId;
    }

    public function getColisId(): ?int
    {
        return $this->colisId;
    }

    public function getTransporteur(): ?string
    {
        return $this->transporteur;
    }

    public function getNumeroSuivi(): ?string
    {
        return $this->numeroSuivi;
    }

    public function getUrlSuivi(): ?string
    {
        return $this->urlSuivi;
    }

    public function aUneEtiquette(): bool
    {
        return null !== $this->colisId;
    }

    public function getAnonymiseeLe(): ?\DateTimeImmutable
    {
        return $this->anonymiseeLe;
    }

    // Transitions : appelées uniquement par CommandeWorkflow, qui vérifie le statut de départ.

    public function marquerPayee(\DateTimeImmutable $le): void
    {
        $this->statut = StatutCommande::PAYEE;
        $this->payeeLe = $le;
    }

    public function enregistrerEnvoi(?string $envoiId, ?int $colisId, ?string $transporteur, ?string $numeroSuivi, ?string $urlSuivi): void
    {
        $this->envoiId = $envoiId;
        $this->colisId = $colisId;
        $this->transporteur = $transporteur;
        $this->numeroSuivi = $numeroSuivi;
        $this->urlSuivi = $urlSuivi;
    }

    public function marquerExpediee(\DateTimeImmutable $le): void
    {
        $this->statut = StatutCommande::EXPEDIEE;
        $this->expedieeLe = $le;
    }

    /** Retrait au salon : réutilise la date d'expédition comme date de mise à disposition. */
    public function marquerPrete(\DateTimeImmutable $le): void
    {
        $this->statut = StatutCommande::PRETE;
        $this->expedieeLe = $le;
    }

    public function marquerLivree(\DateTimeImmutable $le): void
    {
        $this->statut = StatutCommande::LIVREE;
        $this->livreeLe = $le;
    }

    public function marquerAnnulee(\DateTimeImmutable $le, bool $remboursee): void
    {
        $this->statut = $remboursee ? StatutCommande::REMBOURSEE : StatutCommande::ANNULEE;
        $this->annuleeLe = $le;
    }

    /** RGPD : identité et adresse effacées ; montants, contenu et dates restent (comptabilité). */
    public function anonymiser(\DateTimeImmutable $le): void
    {
        $this->prenom = 'Cliente';
        $this->nom = 'supprimée';
        $this->email = null;
        $this->telephone = null;
        $this->adresseLigne1 = null;
        $this->adresseLigne2 = null;
        $this->codePostal = null;
        $this->ville = null;
        $this->noteCliente = null;
        $this->client = null;
        $this->anonymiseeLe = $le;
    }

    public function __toString(): string
    {
        return $this->reference;
    }
}
