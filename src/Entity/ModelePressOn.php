<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ModelePressOnRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Modèle de press-on de la collection (style et couleurs déjà choisis) : la cliente donne seulement ses tailles.
 * Chaque modèle a sa page produit (données structurées Product pour Google Shopping et les moteurs de réponse).
 * Les commandes gardent une copie (nom, prix, photo) : modifier ou retirer un modèle ne change pas une commande passée.
 */
#[ORM\Entity(repositoryClass: ModelePressOnRepository::class)]
#[ORM\Index(name: 'idx_modele_press_on_actif', fields: ['actif', 'ordre'])]
#[UniqueEntity('slug', message: 'Cette adresse est déjà utilisée par un autre modèle.')]
class ModelePressOn
{
    public const DOSSIER_PHOTOS = 'uploads/modeles';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 80)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 80)]
    private string $nom = '';

    /** Adresse de la page (/press-on/modeles/{slug}) : ne plus la changer une fois le modèle publié (référencement). */
    #[ORM\Column(length: 100, unique: true)]
    #[Assert\Length(max: 100)]
    #[Assert\Regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', message: 'Minuscules, chiffres et tirets seulement (exemple : french-rose-poudre).')]
    private string $slug = '';

    /** Phrase courte : carte du modèle et description pour Google (155 caractères au plus). */
    #[ORM\Column(length: 155)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 155)]
    private string $accroche = '';

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Assert\Length(max: 3000)]
    private ?string $description = null;

    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $prixCentimes = 0;

    #[ORM\Column(length: 60, nullable: true)]
    #[Assert\Length(max: 60)]
    private ?string $forme = null;

    #[ORM\Column(length: 60, nullable: true)]
    #[Assert\Length(max: 60)]
    private ?string $longueur = null;

    /** Couleurs principales, en clair (exemple : « Rose poudré, blanc »). */
    #[ORM\Column(length: 120, nullable: true)]
    #[Assert\Length(max: 120)]
    private ?string $couleurs = null;

    /** Finition et décor (exemple : « French, paillettes, finition brillante »). */
    #[ORM\Column(length: 120, nullable: true)]
    #[Assert\Length(max: 120)]
    private ?string $style = null;

    /** Photo principale (carte, Google Shopping) puis deux photos facultatives, dans public/uploads/modeles. */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $photo = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $photo2 = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $photo3 = null;

    /** Texte alternatif de la photo principale (accessibilité et Google Images). */
    #[ORM\Column(length: 160, nullable: true)]
    #[Assert\Length(max: 160)]
    private ?string $textePhoto = null;

    #[ORM\Column]
    private bool $actif = false;

    #[ORM\Column]
    private int $ordre = 0;

    #[ORM\Column]
    private \DateTimeImmutable $creeLe;

    #[ORM\Column]
    private \DateTimeImmutable $modifieLe;

    public function __construct()
    {
        $this->creeLe = new \DateTimeImmutable();
        $this->modifieLe = $this->creeLe;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNom(): string
    {
        return $this->nom;
    }

    public function setNom(?string $nom): static
    {
        $this->nom = trim((string) $nom);

        return $this;
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function setSlug(?string $slug): static
    {
        $this->slug = trim((string) $slug);

        return $this;
    }

    public function getAccroche(): string
    {
        return $this->accroche;
    }

    public function setAccroche(?string $accroche): static
    {
        $this->accroche = trim((string) $accroche);

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = null === $description || '' === trim($description) ? null : trim($description);

        return $this;
    }

    public function getPrixCentimes(): int
    {
        return $this->prixCentimes;
    }

    public function setPrixCentimes(?int $prixCentimes): static
    {
        $this->prixCentimes = (int) $prixCentimes;

        return $this;
    }

    public function getForme(): ?string
    {
        return $this->forme;
    }

    public function setForme(?string $forme): static
    {
        $this->forme = self::texte($forme);

        return $this;
    }

    public function getLongueur(): ?string
    {
        return $this->longueur;
    }

    public function setLongueur(?string $longueur): static
    {
        $this->longueur = self::texte($longueur);

        return $this;
    }

    public function getCouleurs(): ?string
    {
        return $this->couleurs;
    }

    public function setCouleurs(?string $couleurs): static
    {
        $this->couleurs = self::texte($couleurs);

        return $this;
    }

    public function getStyle(): ?string
    {
        return $this->style;
    }

    public function setStyle(?string $style): static
    {
        $this->style = self::texte($style);

        return $this;
    }

    public function getPhoto(): ?string
    {
        return $this->photo;
    }

    public function setPhoto(?string $photo): static
    {
        $this->photo = $photo;

        return $this;
    }

    public function getPhoto2(): ?string
    {
        return $this->photo2;
    }

    public function setPhoto2(?string $photo): static
    {
        $this->photo2 = $photo;

        return $this;
    }

    public function getPhoto3(): ?string
    {
        return $this->photo3;
    }

    public function setPhoto3(?string $photo): static
    {
        $this->photo3 = $photo;

        return $this;
    }

    /**
     * Photos renseignées, la principale en premier.
     *
     * @return list<string> noms de fichier
     */
    public function getPhotos(): array
    {
        return array_values(array_filter([$this->photo, $this->photo2, $this->photo3]));
    }

    public function getTextePhoto(): string
    {
        return $this->textePhoto ?? \sprintf('Press-on %s%s', $this->nom, null === $this->couleurs ? '' : ', '.mb_strtolower($this->couleurs));
    }

    public function setTextePhoto(?string $texte): static
    {
        $this->textePhoto = self::texte($texte);

        return $this;
    }

    public function isActif(): bool
    {
        return $this->actif;
    }

    public function setActif(bool $actif): static
    {
        $this->actif = $actif;

        return $this;
    }

    /** Publié sur le site : actif, avec une photo et un prix. */
    public function estPublie(): bool
    {
        return $this->actif && null !== $this->photo && $this->prixCentimes > 0;
    }

    public function getOrdre(): int
    {
        return $this->ordre;
    }

    public function setOrdre(?int $ordre): static
    {
        $this->ordre = (int) $ordre;

        return $this;
    }

    public function getCreeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }

    public function getModifieLe(): \DateTimeImmutable
    {
        return $this->modifieLe;
    }

    public function marquerModifie(\DateTimeImmutable $le): static
    {
        $this->modifieLe = $le;

        return $this;
    }

    /** Référence produit (Google Merchant Center, données structurées) : stable même si le nom change. */
    public function getSku(): string
    {
        return 'PO-M'.$this->id;
    }

    public function __toString(): string
    {
        return $this->nom;
    }

    private static function texte(?string $valeur): ?string
    {
        return null === $valeur || '' === trim($valeur) ? null : trim($valeur);
    }
}
