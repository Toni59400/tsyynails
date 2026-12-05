<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ArticleBoutiqueRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Articles et tarifs de la boutique : le pack press-on, les compléments (pads, kit de pose) et la livraison.
 * Liste fixe (créée par la migration), dont l'admin règle le nom, le prix et le contenu.
 */
#[ORM\Entity(repositoryClass: ArticleBoutiqueRepository::class)]
class ArticleBoutique
{
    /** Kit complet : 10 press-on sur mesure, pads adhésifs, boîte de transport, mini kit de pose. */
    public const PACK = 'pack';
    /** Sachet de pads adhésifs supplémentaire. */
    public const PADS = 'pads';
    /** Mini kit de pose supplémentaire (désinfectant, lime, bâtonnet…). */
    public const KIT_POSE = 'kit_pose';
    public const LIVRAISON_RELAIS = 'livraison_relais';
    public const LIVRAISON_DOMICILE = 'livraison_domicile';
    /** Retrait au salon (gratuit par défaut). */
    public const RETRAIT_SALON = 'retrait_salon';

    public const CODES = [self::PACK, self::PADS, self::KIT_POSE, self::LIVRAISON_RELAIS, self::LIVRAISON_DOMICILE, self::RETRAIT_SALON];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 30, unique: true)]
    private string $code;

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 120)]
    private string $nom;

    /** Contenu affiché à la cliente (« 24 pads adhésifs double face »…). */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Assert\Length(max: 1000)]
    private ?string $description = null;

    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $prixCentimes;

    /** Quantité maximale ajoutée à une commande (compléments). */
    #[ORM\Column]
    #[Assert\Range(min: 0, max: 50)]
    private int $quantiteMax = 5;

    /** Livraison : option de transport Sendcloud (ex. « mondial_relay:… »), voir Réglages → Vérifier Sendcloud. */
    #[ORM\Column(length: 150, nullable: true)]
    #[Assert\Length(max: 150)]
    private ?string $codeTransport = null;

    #[ORM\Column]
    private bool $actif = true;

    public function __construct(string $code, string $nom, int $prixCentimes)
    {
        $this->code = $code;
        $this->nom = $nom;
        $this->prixCentimes = $prixCentimes;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function estLivraison(): bool
    {
        return \in_array($this->code, [self::LIVRAISON_RELAIS, self::LIVRAISON_DOMICILE, self::RETRAIT_SALON], true);
    }

    public function estComplement(): bool
    {
        return \in_array($this->code, [self::PADS, self::KIT_POSE], true);
    }

    public function getNom(): string
    {
        return $this->nom;
    }

    public function setNom(string $nom): static
    {
        $this->nom = trim($nom);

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

    public function setPrixCentimes(int $prixCentimes): static
    {
        $this->prixCentimes = $prixCentimes;

        return $this;
    }

    public function getQuantiteMax(): int
    {
        return $this->quantiteMax;
    }

    public function setQuantiteMax(int $quantiteMax): static
    {
        $this->quantiteMax = $quantiteMax;

        return $this;
    }

    public function getCodeTransport(): ?string
    {
        return $this->codeTransport;
    }

    public function setCodeTransport(?string $codeTransport): static
    {
        $this->codeTransport = null === $codeTransport || '' === trim($codeTransport) ? null : trim($codeTransport);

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

    public function __toString(): string
    {
        return $this->nom;
    }
}
