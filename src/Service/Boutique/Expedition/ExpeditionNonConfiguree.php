<?php

declare(strict_types=1);

namespace App\Service\Boutique\Expedition;

use App\Entity\Commande;

/**
 * Production sans clés Sendcloud : pas d'étiquette automatique ni de point relais.
 * La livraison à domicile et le retrait au salon restent possibles ; la prothésiste saisit le suivi à la main.
 */
final class ExpeditionNonConfiguree implements Expedition
{
    private const MESSAGE = 'Sendcloud n\'est pas configuré (SENDCLOUD_PUBLIC_KEY et SENDCLOUD_SECRET_KEY) : saisissez le numéro de suivi à la main.';

    public function estConfiguree(): bool
    {
        return false;
    }

    public function estSimulation(): bool
    {
        return false;
    }

    public function creerEnvoi(Commande $commande, string $codeTransport, int $poidsGrammes): EnvoiCree
    {
        throw new ExpeditionException(self::MESSAGE);
    }

    public function etiquettePdf(int $colisId, string $format): string
    {
        throw new ExpeditionException(self::MESSAGE);
    }

    public function statutColis(string $envoiId): ?string
    {
        return null;
    }

    public function pointsRelais(string $codePostal, string $ville, string $codeTransport): array
    {
        throw new ExpeditionException('Recherche de points relais indisponible.');
    }

    public function optionsTransport(int $poidsGrammes): array
    {
        throw new ExpeditionException(self::MESSAGE);
    }
}
