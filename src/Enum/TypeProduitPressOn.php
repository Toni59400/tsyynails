<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Les trois façons de commander des press-on : un modèle de la collection, une création au créateur en ligne,
 * ou une création d'après une photo d'inspiration (prix proposé par la prothésiste).
 */
enum TypeProduitPressOn: string
{
    case MODELE = 'modele';
    case SUR_MESURE = 'sur_mesure';
    case DEVIS = 'devis';

    public function libelle(): string
    {
        return match ($this) {
            self::MODELE => 'Modèle de la collection',
            self::SUR_MESURE => 'Création au créateur',
            self::DEVIS => 'Création sur devis',
        };
    }

    /** Seule la création au créateur passe par l'étape « Création » ; les autres vont des tailles au récapitulatif. */
    public function aUneEtapeCreation(): bool
    {
        return self::SUR_MESURE === $this;
    }
}
