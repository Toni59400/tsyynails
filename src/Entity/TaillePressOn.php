<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\TaillePressOnRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Taille de capsule (numéro de la boîte de tips) et sa largeur réelle, d'un bord à l'autre, mesurée à plat.
 * C'est cette largeur que le guide des tailles affiche à l'échelle réelle sur l'écran de la cliente :
 * elle doit correspondre exactement aux capsules utilisées.
 */
#[ORM\Entity(repositoryClass: TaillePressOnRepository::class)]
#[UniqueEntity(fields: ['numero'], message: 'Ce numéro de taille existe déjà.')]
class TaillePressOn
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(unique: true)]
    #[Assert\Range(min: 0, max: 30)]
    private int $numero;

    /** Largeur en dixièmes de millimètre (145 = 14,5 mm) : pas de nombre à virgule en base. */
    #[ORM\Column]
    #[Assert\Range(min: 40, max: 250, notInRangeMessage: 'La largeur doit être comprise entre 4 et 25 mm.')]
    private int $largeurDixiemesMm;

    #[ORM\Column]
    private bool $active = true;

    public function __construct(int $numero = 0, int $largeurDixiemesMm = 100)
    {
        $this->numero = $numero;
        $this->largeurDixiemesMm = $largeurDixiemesMm;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNumero(): int
    {
        return $this->numero;
    }

    public function setNumero(int $numero): static
    {
        $this->numero = $numero;

        return $this;
    }

    public function getLargeurDixiemesMm(): int
    {
        return $this->largeurDixiemesMm;
    }

    public function setLargeurDixiemesMm(int $largeurDixiemesMm): static
    {
        $this->largeurDixiemesMm = $largeurDixiemesMm;

        return $this;
    }

    /** Champ du formulaire d'admin, saisi en millimètres (14,5). */
    public function getLargeurMm(): float
    {
        return $this->largeurDixiemesMm / 10;
    }

    public function setLargeurMm(float $largeurMm): static
    {
        $this->largeurDixiemesMm = (int) round($largeurMm * 10);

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

    public function __toString(): string
    {
        return \sprintf('Taille %d (%s mm)', $this->numero, str_replace('.', ',', (string) $this->getLargeurMm()));
    }
}
