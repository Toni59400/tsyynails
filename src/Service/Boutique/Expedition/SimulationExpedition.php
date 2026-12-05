<?php

declare(strict_types=1);

namespace App\Service\Boutique\Expedition;

use App\Entity\Commande;

/**
 * Transporteur simulé (développement et tests, sans clés Sendcloud) : jamais utilisé en production.
 */
final class SimulationExpedition implements Expedition
{
    /** @var list<string> opérations effectuées, pour les tests */
    public array $journal = [];

    /** Statut renvoyé par statutColis() (les tests le modifient pour simuler la livraison). */
    public ?string $statut = 'ANNOUNCED';

    public function estConfiguree(): bool
    {
        return true;
    }

    public function estSimulation(): bool
    {
        return true;
    }

    public function creerEnvoi(Commande $commande, string $codeTransport, int $poidsGrammes): EnvoiCree
    {
        $this->journal[] = 'envoi:'.$commande->getReference().':'.$codeTransport.':'.$poidsGrammes;
        $numero = 'SIM'.strtoupper(bin2hex(random_bytes(5)));

        return new EnvoiCree('sim-'.bin2hex(random_bytes(6)), random_int(100000, 999999), SendcloudExpedition::nomTransporteur($codeTransport), $numero, 'https://exemple.invalid/suivi/'.$numero);
    }

    public function etiquettePdf(int $colisId, string $format): string
    {
        $this->journal[] = 'etiquette:'.$colisId.':'.$format;

        // Un PDF minimal valide d'une page vierge : suffit pour vérifier le téléchargement.
        return "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 298 420]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";
    }

    public function statutColis(string $envoiId): ?string
    {
        return $this->statut;
    }

    public function pointsRelais(string $codePostal, string $ville, string $codeTransport): array
    {
        $this->journal[] = 'relais:'.$codePostal;

        return [
            new PointRelais(1001, 'Relais simulé · Tabac de la Gare', '1 place de la Gare', $codePostal, '' !== $ville ? $ville : 'Ville', 'Mondial Relay', 350, ['Lun. 09:00–19:00', 'Sam. 09:00–12:00']),
            new PointRelais(1002, 'Relais simulé · Fleuriste du centre', '12 rue Principale', $codePostal, '' !== $ville ? $ville : 'Ville', 'Mondial Relay', 900, ['Mar. 10:00–18:30']),
        ];
    }

    public function optionsTransport(int $poidsGrammes): array
    {
        return [
            ['code' => 'mondial_relay:standard/simulation', 'nom' => 'Mondial Relay Point Relais (simulation)', 'transporteur' => 'Mondial Relay', 'prix' => '4,20 €'],
            ['code' => 'colissimo:home/simulation', 'nom' => 'Colissimo Domicile sans signature (simulation)', 'transporteur' => 'Colissimo', 'prix' => '6,90 €'],
        ];
    }
}
