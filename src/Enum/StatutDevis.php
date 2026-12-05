<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Demande de devis d'après une photo d'inspiration : envoyée → proposée (prix) ou refusée → commandée.
 * Une proposition non commandée expire au bout de DemandeDevis::VALIDITE_JOURS jours.
 */
enum StatutDevis: string
{
    case NOUVELLE = 'nouvelle';
    case PROPOSEE = 'proposee';
    case REFUSEE = 'refusee';
    case COMMANDEE = 'commandee';
    case EXPIREE = 'expiree';

    public function libelle(): string
    {
        return match ($this) {
            self::NOUVELLE => 'À étudier',
            self::PROPOSEE => 'Prix proposé',
            self::REFUSEE => 'Refusée',
            self::COMMANDEE => 'Commandée',
            self::EXPIREE => 'Expirée',
        };
    }

    public function couleur(): string
    {
        return match ($this) {
            self::NOUVELLE => 'warning',
            self::PROPOSEE => 'info',
            self::COMMANDEE => 'success',
            self::REFUSEE, self::EXPIREE => 'secondary',
        };
    }
}
