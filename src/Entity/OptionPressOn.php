<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\TypeOptionPressOn;
use App\Repository\OptionPressOnRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Choix proposé dans le créateur de press-on (forme, longueur, couleur, nail art, motif, finition).
 * Son supplément s'ajoute au prix du kit pour chaque ongle qui l'utilise.
 * Les commandes gardent une copie (nom, prix) : modifier une option ne change pas une commande passée.
 */
#[ORM\Entity(repositoryClass: OptionPressOnRepository::class)]
#[ORM\Index(name: 'idx_option_press_on_type', fields: ['type', 'active'])]
class OptionPressOn
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20, enumType: TypeOptionPressOn::class)]
    private TypeOptionPressOn $type;

    /** Dessin fourni par le créateur (formes, nail arts, finitions, motifs intégrés) ; null pour une couleur, une longueur ou un motif image. */
    #[ORM\Column(length: 40, nullable: true)]
    private ?string $code = null;

    #[ORM\Column(length: 80)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 80)]
    private string $nom;

    /** Couleur (#rrggbb) : obligatoire pour le type « couleur ». */
    #[ORM\Column(length: 7, nullable: true)]
    #[Assert\Regex(pattern: '/^#[0-9a-fA-F]{6}$/', message: 'Couleur au format #rrggbb (exemple : #d8a7a7).')]
    private ?string $couleurHex = null;

    /** Longueur ajoutée au-delà du bout du doigt, en millimètres : obligatoire pour le type « longueur ». */
    #[ORM\Column(nullable: true)]
    #[Assert\Range(min: 0, max: 40)]
    private ?int $longueurMm = null;

    /** Motif importé (PNG ou WebP, fond transparent conseillé), dans public/uploads/motifs. */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $image = null;

    /** Ajouté au prix du kit pour chaque ongle qui utilise ce choix. */
    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $supplementCentimes = 0;

    #[ORM\Column]
    private bool $active = true;

    #[ORM\Column]
    private int $ordre = 0;

    public function __construct(TypeOptionPressOn $type = TypeOptionPressOn::COULEUR, string $nom = '', ?string $code = null)
    {
        $this->type = $type;
        $this->nom = trim($nom);
        $this->code = $code;
    }

    #[Assert\Callback]
    public function valider(ExecutionContextInterface $contexte): void
    {
        if (TypeOptionPressOn::COULEUR === $this->type && null === $this->couleurHex) {
            $contexte->buildViolation('Indiquez la couleur.')->atPath('couleurHex')->addViolation();
        }
        if (TypeOptionPressOn::LONGUEUR === $this->type && null === $this->longueurMm) {
            $contexte->buildViolation('Indiquez la longueur en millimètres.')->atPath('longueurMm')->addViolation();
        }
        if (TypeOptionPressOn::MOTIF === $this->type && null === $this->code && null === $this->image) {
            $contexte->buildViolation('Importez l\'image du motif.')->atPath('image')->addViolation();
        }
        $codes = TypeOptionPressOn::CODES[$this->type->value] ?? [];
        if (null !== $this->code && !\in_array($this->code, $codes, true)) {
            $contexte->buildViolation('Ce dessin n\'existe pas dans le créateur.')->atPath('type')->addViolation();
        }
        if (null === $this->code && \in_array($this->type, [TypeOptionPressOn::FORME, TypeOptionPressOn::NAIL_ART, TypeOptionPressOn::FINITION], true)) {
            $contexte->buildViolation('Les formes, nail arts et finitions sont dessinés par le créateur : modifiez ceux qui existent.')->atPath('type')->addViolation();
        }
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getType(): TypeOptionPressOn
    {
        return $this->type;
    }

    public function setType(TypeOptionPressOn $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getCode(): ?string
    {
        return $this->code;
    }

    /** Dessin intégré : non supprimable, seulement masquable. */
    public function estIntegree(): bool
    {
        return null !== $this->code;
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

    public function getCouleurHex(): ?string
    {
        return $this->couleurHex;
    }

    public function setCouleurHex(?string $couleurHex): static
    {
        $this->couleurHex = null === $couleurHex || '' === trim($couleurHex) ? null : strtolower(trim($couleurHex));

        return $this;
    }

    public function getLongueurMm(): ?int
    {
        return $this->longueurMm;
    }

    public function setLongueurMm(?int $longueurMm): static
    {
        $this->longueurMm = $longueurMm;

        return $this;
    }

    public function getImage(): ?string
    {
        return $this->image;
    }

    public function setImage(?string $image): static
    {
        $this->image = $image;

        return $this;
    }

    public function getSupplementCentimes(): int
    {
        return $this->supplementCentimes;
    }

    public function setSupplementCentimes(int $supplementCentimes): static
    {
        $this->supplementCentimes = $supplementCentimes;

        return $this;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): static
    {
        $this->active = $active;

        return $this;
    }

    public function getOrdre(): int
    {
        return $this->ordre;
    }

    public function setOrdre(int $ordre): static
    {
        $this->ordre = $ordre;

        return $this;
    }

    public function __toString(): string
    {
        return $this->type->libelle().' : '.$this->nom;
    }
}
