<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\CarteCadeauRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Carte cadeau prépayée (montant en euros), imprimée puis vendue au salon ou sur un événement.
 *
 * Sécurité : code aléatoire unique (12 caractères, ~59 bits) ; une carte imprimée ne vaut rien tant qu'elle
 * n'est pas activée à la vente ; validité d'un an à partir de la vente. Le solde n'est pas stocké : il se
 * calcule à partir des rendez-vous qui l'utilisent (CarteCadeauRepository::montantUtilise), si bien qu'un
 * rendez-vous annulé ou refusé rend automatiquement le montant à la carte.
 */
#[ORM\Entity(repositoryClass: CarteCadeauRepository::class)]
#[ORM\Index(name: 'idx_carte_cadeau_lot', fields: ['lot'])]
class CarteCadeau
{
    /** Sans I, L, O, 0 ni 1 : aucun caractère ne se confond à la lecture. */
    public const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    public const LONGUEUR_CODE = 12;
    public const PREFIXE = 'TSYY';
    public const VALIDITE = '+1 year';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 16, unique: true)]
    private string $code;

    #[ORM\Column]
    private int $montantCentimes;

    /** Lot de génération (ex. « Marché de Noël 2026 ») : pour imprimer et suivre les cartes ensemble. */
    #[ORM\Column(length: 80)]
    private string $lot;

    #[ORM\Column]
    private \DateTimeImmutable $creeLe;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $vendueLe = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $expireLe = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $annuleeLe = null;

    public function __construct(string $code, int $montantCentimes, string $lot, \DateTimeImmutable $creeLe)
    {
        if ($montantCentimes <= 0) {
            throw new \InvalidArgumentException('Le montant d\'une carte cadeau doit être positif.');
        }
        $this->code = self::normaliser($code);
        $this->montantCentimes = $montantCentimes;
        $this->lot = trim($lot);
        $this->creeLe = $creeLe;
    }

    /** Nouveau code aléatoire (générateur cryptographique). */
    public static function genererCode(): string
    {
        $code = '';
        for ($i = 0; $i < self::LONGUEUR_CODE; ++$i) {
            $code .= self::ALPHABET[random_int(0, \strlen(self::ALPHABET) - 1)];
        }

        return $code;
    }

    /** Code saisi ou scanné (« tsyy-k7qm 4xpa-9rwd ») ramené à sa forme stockée (« K7QM4XPA9RWD »). */
    public static function normaliser(string $saisie): string
    {
        $code = (string) preg_replace('/[^A-Z0-9]/', '', mb_strtoupper($saisie));
        if (\strlen($code) === self::LONGUEUR_CODE + \strlen(self::PREFIXE) && str_starts_with($code, self::PREFIXE)) {
            $code = substr($code, \strlen(self::PREFIXE));
        }

        return $code;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    /** Code imprimé : « TSYY-K7QM-4XPA-9RWD ». */
    public function getCodeAffiche(): string
    {
        return self::PREFIXE.'-'.implode('-', str_split($this->code, 4));
    }

    public function getMontantCentimes(): int
    {
        return $this->montantCentimes;
    }

    public function getLot(): string
    {
        return $this->lot;
    }

    public function getCreeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }

    public function getVendueLe(): ?\DateTimeImmutable
    {
        return $this->vendueLe;
    }

    public function getExpireLe(): ?\DateTimeImmutable
    {
        return $this->expireLe;
    }

    public function getAnnuleeLe(): ?\DateTimeImmutable
    {
        return $this->annuleeLe;
    }

    /** Vendue : la carte devient utilisable pour un an. */
    public function activer(\DateTimeImmutable $at): void
    {
        if (null !== $this->annuleeLe) {
            throw new \LogicException('Cette carte a été annulée.');
        }
        if (null !== $this->vendueLe) {
            return;
        }
        $this->vendueLe = $at;
        $this->expireLe = $at->modify(self::VALIDITE);
    }

    /** Carte perdue, détruite ou retirée de la vente : plus jamais utilisable. */
    public function annuler(\DateTimeImmutable $at): void
    {
        $this->annuleeLe ??= $at;
    }

    /** Utilisable à cette date (vendue, non annulée, non expirée) ; le solde est vérifié à part. */
    public function estValable(\DateTimeImmutable $at): bool
    {
        return null !== $this->vendueLe && null === $this->annuleeLe && null !== $this->expireLe && $at < $this->expireLe;
    }

    /** generee, active, expiree ou annulee (le solde épuisé se calcule à part). */
    public function statut(\DateTimeImmutable $at): string
    {
        return match (true) {
            null !== $this->annuleeLe => 'annulee',
            null === $this->vendueLe => 'generee',
            $this->estValable($at) => 'active',
            default => 'expiree',
        };
    }
}
