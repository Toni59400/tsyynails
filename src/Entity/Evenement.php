<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\EvenementRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Événement où la prothésiste est présente (marché de Noël, salon, pop-up…) : annoncé sur l'accueil
 * tant qu'il n'est pas terminé, et déclaré à Google (schema.org Event).
 */
#[ORM\Entity(repositoryClass: EvenementRepository::class)]
#[ORM\Index(name: 'idx_evenement_fin', fields: ['fin'])]
class Evenement
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank(message: 'Donnez un nom à l\'événement.')]
    #[Assert\Length(max: 120)]
    private string $nom;

    /** Lieu précis (salle, place, boutique) ; peut reprendre le nom de l'événement. */
    #[ORM\Column(length: 120)]
    #[Assert\NotBlank(message: 'Indiquez le lieu.')]
    #[Assert\Length(max: 120)]
    private string $lieu;

    #[ORM\Column(length: 80)]
    #[Assert\NotBlank(message: 'Indiquez la ville.')]
    #[Assert\Length(max: 80)]
    private string $ville;

    #[ORM\Column(length: 180, nullable: true)]
    #[Assert\Length(max: 180)]
    private ?string $adresse = null;

    #[ORM\Column]
    private \DateTimeImmutable $debut;

    #[ORM\Column]
    #[Assert\GreaterThan(propertyPath: 'debut', message: 'La fin doit être après le début.')]
    private \DateTimeImmutable $fin;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Assert\Length(max: 500)]
    private ?string $description = null;

    /** Page de l'événement (site de l'organisateur, publication Facebook…). */
    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Url(requireTld: true, message: 'Adresse web invalide.')]
    #[Assert\Length(max: 255)]
    private ?string $lien = null;

    #[ORM\Column]
    private bool $publie = true;

    public function __construct(string $nom, string $lieu, string $ville, \DateTimeImmutable $debut, \DateTimeImmutable $fin)
    {
        $this->nom = $nom;
        $this->lieu = $lieu;
        $this->ville = $ville;
        $this->debut = $debut;
        $this->fin = $fin;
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

    public function getLieu(): string
    {
        return $this->lieu;
    }

    public function setLieu(?string $lieu): static
    {
        $this->lieu = trim((string) $lieu);

        return $this;
    }

    public function getVille(): string
    {
        return $this->ville;
    }

    public function setVille(?string $ville): static
    {
        $this->ville = trim((string) $ville);

        return $this;
    }

    public function getAdresse(): ?string
    {
        return $this->adresse;
    }

    public function setAdresse(?string $adresse): static
    {
        $this->adresse = null === $adresse || '' === trim($adresse) ? null : trim($adresse);

        return $this;
    }

    public function getDebut(): \DateTimeImmutable
    {
        return $this->debut;
    }

    public function setDebut(\DateTimeImmutable $debut): static
    {
        $this->debut = $debut;

        return $this;
    }

    public function getFin(): \DateTimeImmutable
    {
        return $this->fin;
    }

    public function setFin(\DateTimeImmutable $fin): static
    {
        $this->fin = $fin;

        return $this;
    }

    /** Commence et finit le même jour (affichage « samedi 13 décembre, 10h – 18h »). */
    public function surUneJournee(): bool
    {
        return $this->debut->format('Y-m-d') === $this->fin->format('Y-m-d');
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

    public function getLien(): ?string
    {
        return $this->lien;
    }

    public function setLien(?string $lien): static
    {
        $this->lien = null === $lien || '' === trim($lien) ? null : trim($lien);

        return $this;
    }

    public function isPublie(): bool
    {
        return $this->publie;
    }

    public function setPublie(bool $publie): static
    {
        $this->publie = $publie;

        return $this;
    }
}
