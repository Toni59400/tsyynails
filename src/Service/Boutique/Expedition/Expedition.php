<?php

declare(strict_types=1);

namespace App\Service\Boutique\Expedition;

use App\Entity\Commande;

/**
 * Transporteur des commandes de press-on : étiquette, suivi, points relais.
 * Implémentée par Sendcloud (production) et par une simulation (développement, tests).
 */
interface Expedition
{
    /** Vrai si les étiquettes peuvent être créées (Sendcloud configuré, ou simulation hors production). */
    public function estConfiguree(): bool;

    public function estSimulation(): bool;

    /**
     * Crée l'envoi chez le transporteur et son étiquette.
     *
     * @throws ExpeditionException message lisible par la prothésiste
     */
    public function creerEnvoi(Commande $commande, string $codeTransport, int $poidsGrammes): EnvoiCree;

    /**
     * Étiquette PDF à imprimer et coller sur le colis.
     *
     * @param 'A4'|'A6' $format
     *
     * @throws ExpeditionException
     */
    public function etiquettePdf(int $colisId, string $format): string;

    /**
     * Statut du colis chez le transporteur (ex. ANNOUNCED, DELIVERED), null s'il est inconnu.
     *
     * @throws ExpeditionException
     */
    public function statutColis(string $envoiId): ?string;

    /**
     * Points relais du transporteur autour d'une adresse.
     *
     * @return list<PointRelais>
     *
     * @throws ExpeditionException
     */
    public function pointsRelais(string $codePostal, string $ville, string $codeTransport): array;

    /**
     * Options de transport disponibles depuis le salon (diagnostic de l'admin).
     *
     * @return list<array{code: string, nom: string, transporteur: string, prix: ?string}>
     *
     * @throws ExpeditionException
     */
    public function optionsTransport(int $poidsGrammes): array;
}
