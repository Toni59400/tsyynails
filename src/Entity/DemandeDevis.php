<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\StatutDevis;
use App\Repository\DemandeDevisRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Demande de press-on d'après une photo d'inspiration : la cliente envoie 1 à 3 photos et une description,
 * la prothésiste répond par un prix (ou un refus), puis la cliente commande comme un kit sur mesure à ce prix.
 *
 * Données personnelles (minimisation) : prénom, nom, email, téléphone facultatif.
 * Photos gardées hors du dossier public (var/devis), servies seulement avec le jeton de la demande.
 * Supprimée 6 mois après l'envoi si elle n'a pas été commandée ; anonymisée avec la commande sinon.
 */
#[ORM\Entity(repositoryClass: DemandeDevisRepository::class)]
#[ORM\Index(name: 'idx_demande_devis_statut', fields: ['statut', 'creeLe'])]
class DemandeDevis
{
    /** Une proposition de prix reste valable 30 jours. */
    public const VALIDITE_JOURS = 30;

    public const PHOTOS_MAX = 3;

    private const ALPHABET_REFERENCE = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Référence lisible (DV-7K3P9X2M) dans les emails. */
    #[ORM\Column(length: 12, unique: true)]
    private string $reference;

    /** Jeton de la page de la demande (sans compte) et du dossier de ses photos : 128 bits aléatoires, base64url. */
    #[ORM\Column(length: 22, unique: true)]
    private string $jeton;

    #[ORM\Column(length: 20, enumType: StatutDevis::class)]
    private StatutDevis $statut = StatutDevis::NOUVELLE;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Client $client;

    #[ORM\Column(length: 100)]
    private string $prenom;

    #[ORM\Column(length: 100)]
    private string $nom;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $email;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $telephone;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description;

    /**
     * Noms des fichiers dans var/devis/{jeton}/.
     *
     * @var list<string>
     */
    #[ORM\Column(type: Types::JSON)]
    private array $photos = [];

    /** Prix proposé pour le kit complet (10 press-on et le contenu du pack), hors livraison et compléments. */
    #[ORM\Column(nullable: true)]
    private ?int $prixCentimes = null;

    /** Réponse de la prothésiste (précisions, adaptations), reprise dans l'email et sur la page de la demande. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $reponse = null;

    #[ORM\Column]
    private \DateTimeImmutable $creeLe;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $reponduLe = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $commandeeLe = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $anonymiseeLe = null;

    public function __construct(?Client $client, string $prenom, string $nom, string $email, ?string $telephone, string $description, \DateTimeImmutable $creeLe)
    {
        $this->client = $client;
        $this->prenom = trim($prenom);
        $this->nom = trim($nom);
        $this->email = mb_strtolower(trim($email));
        $this->telephone = $telephone;
        $this->description = trim($description);
        $this->creeLe = $creeLe;
        $this->jeton = rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');
        $code = '';
        for ($i = 0; $i < 8; ++$i) {
            $code .= self::ALPHABET_REFERENCE[random_int(0, \strlen(self::ALPHABET_REFERENCE) - 1)];
        }
        $this->reference = 'DV-'.$code;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getReference(): string
    {
        return $this->reference;
    }

    public function getJeton(): string
    {
        return $this->jeton;
    }

    public function getStatut(): StatutDevis
    {
        return $this->statut;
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

    public function getDescription(): ?string
    {
        return $this->description;
    }

    /**
     * @return list<string>
     */
    public function getPhotos(): array
    {
        return $this->photos;
    }

    public function ajouterPhoto(string $fichier): void
    {
        if (\count($this->photos) >= self::PHOTOS_MAX) {
            throw new \LogicException('Trois photos au plus.');
        }
        $this->photos[] = $fichier;
    }

    public function getPrixCentimes(): ?int
    {
        return $this->prixCentimes;
    }

    public function getReponse(): ?string
    {
        return $this->reponse;
    }

    public function getCreeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }

    public function getReponduLe(): ?\DateTimeImmutable
    {
        return $this->reponduLe;
    }

    public function getCommandeeLe(): ?\DateTimeImmutable
    {
        return $this->commandeeLe;
    }

    public function getAnonymiseeLe(): ?\DateTimeImmutable
    {
        return $this->anonymiseeLe;
    }

    /** Fin de validité de la proposition de prix. */
    public function getValableJusquAu(): ?\DateTimeImmutable
    {
        return $this->reponduLe?->modify(\sprintf('+%d days', self::VALIDITE_JOURS));
    }

    /** La cliente peut-elle commander (prix proposé, encore valable) ? */
    public function estCommandable(\DateTimeImmutable $maintenant): bool
    {
        return StatutDevis::PROPOSEE === $this->statut && null !== $this->prixCentimes && $this->getValableJusquAu() > $maintenant;
    }

    public function proposer(int $prixCentimes, ?string $reponse, \DateTimeImmutable $le): void
    {
        if (!\in_array($this->statut, [StatutDevis::NOUVELLE, StatutDevis::PROPOSEE, StatutDevis::EXPIREE], true)) {
            throw new \LogicException('Cette demande est déjà commandée ou refusée.');
        }
        if ($prixCentimes <= 0) {
            throw new \LogicException('Indiquez un prix.');
        }
        $this->statut = StatutDevis::PROPOSEE;
        $this->prixCentimes = $prixCentimes;
        $this->reponse = self::texte($reponse);
        $this->reponduLe = $le;
    }

    public function refuser(?string $reponse, \DateTimeImmutable $le): void
    {
        if (!\in_array($this->statut, [StatutDevis::NOUVELLE, StatutDevis::PROPOSEE, StatutDevis::EXPIREE], true)) {
            throw new \LogicException('Cette demande est déjà commandée ou refusée.');
        }
        $this->statut = StatutDevis::REFUSEE;
        $this->prixCentimes = null;
        $this->reponse = self::texte($reponse);
        $this->reponduLe = $le;
    }

    public function marquerCommandee(\DateTimeImmutable $le): void
    {
        $this->statut = StatutDevis::COMMANDEE;
        $this->commandeeLe = $le;
    }

    public function expirer(): void
    {
        if (StatutDevis::PROPOSEE === $this->statut) {
            $this->statut = StatutDevis::EXPIREE;
        }
    }

    /** RGPD : identité, description et photos effacées (les fichiers sont supprimés par DemandesDevis). */
    public function anonymiser(\DateTimeImmutable $le): void
    {
        $this->prenom = 'Cliente';
        $this->nom = 'supprimée';
        $this->email = null;
        $this->telephone = null;
        $this->description = null;
        $this->photos = [];
        $this->reponse = null;
        $this->client = null;
        $this->anonymiseeLe = $le;
    }

    public function __toString(): string
    {
        return $this->reference;
    }

    private static function texte(?string $valeur): ?string
    {
        return null === $valeur || '' === trim($valeur) ? null : trim($valeur);
    }
}
