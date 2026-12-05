<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Familles de choix du créateur de press-on, ongle par ongle.
 * Formes, nail arts et finitions sont dessinés par le créateur (code fixe) : l'admin peut les renommer,
 * les tarifer ou les masquer, pas en inventer. Couleurs, motifs (image) et longueurs se créent librement.
 */
enum TypeOptionPressOn: string
{
    case FORME = 'forme';
    case LONGUEUR = 'longueur';
    case COULEUR = 'couleur';
    case NAIL_ART = 'nail_art';
    case MOTIF = 'motif';
    case FINITION = 'finition';

    /** Codes dessinés par le créateur (assets/press_on/rendu.js). */
    public const CODES = [
        'forme' => ['carre', 'squoval', 'rond', 'amande', 'ballerine', 'stiletto'],
        'nail_art' => ['uni', 'french', 'baby_boomer', 'degrade', 'french_inversee'],
        'finition' => ['brillant', 'mat', 'chrome', 'paillettes'],
        'motif' => ['pois', 'coeurs', 'etoiles', 'rayures', 'marbre', 'fleurs'],
    ];

    public function libelle(): string
    {
        return match ($this) {
            self::FORME => 'Forme',
            self::LONGUEUR => 'Longueur',
            self::COULEUR => 'Couleur',
            self::NAIL_ART => 'Nail art',
            self::MOTIF => 'Motif',
            self::FINITION => 'Finition',
        };
    }

    /** Le motif est facultatif ; tout le reste est choisi pour chaque ongle. */
    public function estObligatoire(): bool
    {
        return self::MOTIF !== $this;
    }

    /** Clé du choix dans la configuration d'un ongle (JSON). */
    public function cle(): string
    {
        return match ($this) {
            self::NAIL_ART => 'nailArt',
            default => $this->value,
        };
    }
}
