<?php

declare(strict_types=1);

namespace App\Enum;

use App\Entity\ArticleBoutique;

enum ModeLivraison: string
{
    case POINT_RELAIS = 'point_relais';
    case DOMICILE = 'domicile';
    /** La cliente vient chercher son kit au salon : pas de colis, pas d'étiquette. */
    case RETRAIT_SALON = 'retrait_salon';

    public function libelle(): string
    {
        return match ($this) {
            self::POINT_RELAIS => 'Livraison en point relais',
            self::DOMICILE => 'Livraison à domicile (suivie)',
            self::RETRAIT_SALON => 'Retrait au salon',
        };
    }

    /** Article de la boutique qui porte le prix (et l'option de transport) de ce mode ; inactif = mode non proposé. */
    public function codeArticle(): string
    {
        return match ($this) {
            self::POINT_RELAIS => ArticleBoutique::LIVRAISON_RELAIS,
            self::DOMICILE => ArticleBoutique::LIVRAISON_DOMICILE,
            self::RETRAIT_SALON => ArticleBoutique::RETRAIT_SALON,
        };
    }

    /**
     * Délai d'acheminement annoncé (jours ouvrés, après l'expédition) : données structurées et flux Google Merchant.
     *
     * @return array{0: int, 1: int} minimum, maximum
     */
    public function delaiTransitJours(): array
    {
        return match ($this) {
            self::POINT_RELAIS => [2, 5],
            self::DOMICILE => [1, 3],
            self::RETRAIT_SALON => [0, 0],
        };
    }

    /** Colis à expédier par un transporteur (étiquette Sendcloud). */
    public function estExpedie(): bool
    {
        return self::RETRAIT_SALON !== $this;
    }
}
