<?php

declare(strict_types=1);

namespace App\Service\Boutique\Expedition;

final class EnvoiCree
{
    public function __construct(
        public readonly string $envoiId,
        public readonly int $colisId,
        public readonly string $transporteur,
        public readonly ?string $numeroSuivi,
        /** Page de suivi du transporteur, envoyée à la cliente. */
        public readonly ?string $urlSuivi,
    ) {
    }
}
