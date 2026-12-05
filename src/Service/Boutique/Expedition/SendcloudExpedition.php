<?php

declare(strict_types=1);

namespace App\Service\Boutique\Expedition;

use App\Entity\Commande;
use App\Enum\ModeLivraison;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Sendcloud, API v3 (https://sendcloud.dev) : authentification Basic avec la clé publique et la clé secrète
 * de l'intégration « Sendcloud API » (Sendcloud → Paramètres → Intégrations).
 *
 * Données transmises (sous-traitant, voir la politique de confidentialité) : nom, email et téléphone
 * de la cliente (le transporteur la prévient de l'arrivée du colis), adresse de livraison ou point relais.
 * Jamais de donnée personnelle dans les journaux.
 */
final class SendcloudExpedition implements Expedition
{
    public const API = 'https://panel.sendcloud.sc/api/v3';

    /** Codes transporteur Sendcloud → nom affiché à la cliente. */
    private const TRANSPORTEURS = [
        'mondial_relay' => 'Mondial Relay',
        'colissimo' => 'Colissimo',
        'chronopost' => 'Chronopost',
        'dpd' => 'DPD',
        'ups' => 'UPS',
        'dhl' => 'DHL',
        'gls' => 'GLS',
        'relais_colis' => 'Relais Colis',
        'colis_prive' => 'Colis Privé',
    ];

    private const JOURS = ['monday' => 'Lun.', 'tuesday' => 'Mar.', 'wednesday' => 'Mer.', 'thursday' => 'Jeu.', 'friday' => 'Ven.', 'saturday' => 'Sam.', 'sunday' => 'Dim.'];

    /**
     * @param array<string, string|null> $salon coordonnées de l'expéditeur (paramètre app.salon)
     */
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly LoggerInterface $logger,
        private readonly string $clePublique,
        private readonly string $cleSecrete,
        private readonly array $salon,
    ) {
    }

    public function estConfiguree(): bool
    {
        return true;
    }

    public function estSimulation(): bool
    {
        return false;
    }

    public static function nomTransporteur(string $codeTransport): string
    {
        $code = explode(':', $codeTransport)[0];

        return self::TRANSPORTEURS[$code] ?? ucwords(str_replace('_', ' ', $code));
    }

    public function creerEnvoi(Commande $commande, string $codeTransport, int $poidsGrammes): EnvoiCree
    {
        $destinataire = [
            'name' => $commande->getNomComplet(),
            'email' => (string) $commande->getEmail(),
            'phone_number' => (string) $commande->getTelephone(),
            'country_code' => $commande->getPays(),
        ];
        $corps = [
            'from_address' => array_filter([
                'name' => (string) ($this->salon['responsable_publication'] ?? $this->salon['nom']),
                'company_name' => (string) $this->salon['nom'],
                'address_line_1' => (string) $this->salon['adresse'],
                'postal_code' => (string) $this->salon['code_postal'],
                'city' => (string) $this->salon['ville'],
                'country_code' => 'FR',
                'email' => (string) $this->salon['email'],
                'phone_number' => (string) $this->salon['telephone'],
            ]),
            'ship_with' => [
                'type' => 'shipping_option_code',
                'properties' => ['shipping_option_code' => $codeTransport],
            ],
            'parcels' => [[
                'weight' => ['value' => number_format($poidsGrammes / 1000, 3, '.', ''), 'unit' => 'kg'],
            ]],
            'order_number' => $commande->getReference(),
            // Une deuxième demande pour la même commande (double clic, nouvel essai) renvoie l'envoi existant (409).
            'external_reference_id' => $commande->getReference(),
            'total_order_price' => ['value' => number_format($commande->getTotalCentimes() / 100, 2, '.', ''), 'currency' => 'EUR'],
        ];

        $point = $commande->getPointRelais();
        if (ModeLivraison::POINT_RELAIS === $commande->getModeLivraison() && null !== $point && null !== $commande->getPointRelaisId()) {
            // En point relais, l'adresse est celle du relais : l'adresse personnelle de la cliente n'est pas demandée.
            $corps['to_address'] = $destinataire + [
                'address_line_1' => $point['adresse'],
                'postal_code' => $point['code_postal'],
                'city' => $point['ville'],
            ];
            $corps['to_service_point'] = ['id' => $commande->getPointRelaisId()];
        } else {
            $corps['to_address'] = array_filter($destinataire + [
                'address_line_1' => (string) $commande->getAdresseLigne1(),
                'address_line_2' => (string) $commande->getAdresseLigne2(),
                'postal_code' => (string) $commande->getCodePostal(),
                'city' => (string) $commande->getVille(),
            ]);
        }

        $donnees = $this->appeler('POST', '/shipments/announce', ['json' => $corps], [409]);
        $envoi = \is_array($donnees['data'] ?? null) ? $donnees['data'] : $donnees;
        $colis = $envoi['parcels'][0] ?? null;
        if (!\is_array($colis) || !isset($envoi['id'], $colis['id'])) {
            throw new ExpeditionException('Sendcloud n\'a pas renvoyé d\'étiquette. '.$this->erreurs($donnees));
        }
        if ('ANNOUNCEMENT_FAILED' === ($colis['status']['code'] ?? null)) {
            throw new ExpeditionException('Le transporteur a refusé l\'envoi. '.$this->erreurs($donnees));
        }

        $this->logger->notice('Envoi Sendcloud créé.', ['commande' => $commande->getId(), 'envoi' => $envoi['id']]);

        return new EnvoiCree(
            (string) $envoi['id'],
            (int) $colis['id'],
            self::nomTransporteur($codeTransport),
            isset($colis['tracking_number']) ? (string) $colis['tracking_number'] : null,
            isset($colis['tracking_url']) ? (string) $colis['tracking_url'] : null,
        );
    }

    public function etiquettePdf(int $colisId, string $format): string
    {
        try {
            $reponse = $this->httpClient->request('GET', self::API.'/parcels/'.$colisId.'/documents/label', [
                'auth_basic' => [$this->clePublique, $this->cleSecrete],
                'headers' => ['Accept' => 'application/pdf'],
                'query' => ['paper_size' => 'A4' === $format ? 'A4' : 'A6'],
                'timeout' => 20,
            ]);
            if (200 !== $reponse->getStatusCode()) {
                throw new ExpeditionException(\sprintf('Étiquette indisponible chez Sendcloud (erreur %d). Réessayez dans un instant.', $reponse->getStatusCode()));
            }

            return $reponse->getContent();
        } catch (ExceptionInterface $erreur) {
            $this->logger->error('Étiquette Sendcloud inaccessible.', ['colis' => $colisId, 'erreur' => $erreur->getMessage()]);

            throw new ExpeditionException('Sendcloud ne répond pas. Réessayez dans un instant.', 0, $erreur);
        }
    }

    public function statutColis(string $envoiId): ?string
    {
        $donnees = $this->appeler('GET', '/shipments/'.rawurlencode($envoiId), []);
        $code = $donnees['data']['parcels'][0]['status']['code'] ?? null;

        return \is_string($code) ? $code : null;
    }

    public function pointsRelais(string $codePostal, string $ville, string $codeTransport): array
    {
        $donnees = $this->appeler('GET', '/service-points', ['query' => [
            'country_code' => 'FR',
            'carrier_code' => explode(':', $codeTransport)[0],
            'address' => trim($codePostal.' '.$ville).', France',
            'radius' => 10000,
            'limit' => 12,
        ]]);

        $resultats = $donnees['data']['results'] ?? $donnees['data'] ?? [];
        $points = [];
        foreach (\is_array($resultats) ? $resultats : [] as $resultat) {
            if (!\is_array($resultat) || !isset($resultat['id'], $resultat['name']) || true === ($resultat['is_expired'] ?? false)) {
                continue;
            }
            $adresse = \is_array($resultat['address'] ?? null) ? $resultat['address'] : [];
            $points[] = new PointRelais(
                (int) $resultat['id'],
                (string) $resultat['name'],
                trim(($adresse['house_number'] ?? '').' '.($adresse['street'] ?? '')),
                (string) ($adresse['postal_code'] ?? ''),
                (string) ($adresse['city'] ?? ''),
                (string) ($resultat['carrier']['name'] ?? self::nomTransporteur($codeTransport)),
                isset($resultat['distance']) ? (int) $resultat['distance'] : null,
                self::horaires($resultat['opening_times'] ?? null),
            );
        }

        return $points;
    }

    public function optionsTransport(int $poidsGrammes): array
    {
        $donnees = $this->appeler('POST', '/shipping-options', ['json' => [
            'from_address' => ['country_code' => 'FR', 'postal_code' => (string) $this->salon['code_postal']],
            'to_address' => ['country_code' => 'FR', 'postal_code' => '75001'],
            'parcels' => [['weight' => ['value' => number_format($poidsGrammes / 1000, 3, '.', ''), 'unit' => 'kg']]],
            'calculate_quotes' => true,
        ]]);

        $options = [];
        foreach (\is_array($donnees['data'] ?? null) ? $donnees['data'] : [] as $option) {
            if (!\is_array($option) || !isset($option['code'])) {
                continue;
            }
            $prix = $option['quotes'][0]['price']['total']['value'] ?? null;
            $options[] = [
                'code' => (string) $option['code'],
                'nom' => (string) ($option['name'] ?? $option['code']),
                'transporteur' => (string) ($option['carrier']['name'] ?? self::nomTransporteur((string) $option['code'])),
                'prix' => null === $prix ? null : str_replace('.', ',', (string) $prix).' €',
            ];
        }

        return $options;
    }

    /**
     * @param array<string, mixed> $options
     * @param list<int>            $statutsAcceptes statuts d'erreur dont la réponse reste exploitable (409 : envoi déjà créé)
     *
     * @return array<string, mixed>
     */
    private function appeler(string $methode, string $chemin, array $options, array $statutsAcceptes = []): array
    {
        try {
            $reponse = $this->httpClient->request($methode, self::API.$chemin, $options + [
                'auth_basic' => [$this->clePublique, $this->cleSecrete],
                'headers' => ['Accept' => 'application/json'],
                'timeout' => 20,
            ]);
            $statut = $reponse->getStatusCode();
            $donnees = $this->json($reponse);
        } catch (ExceptionInterface $erreur) {
            $this->logger->error('Sendcloud injoignable.', ['chemin' => $chemin, 'erreur' => $erreur->getMessage()]);

            throw new ExpeditionException('Sendcloud ne répond pas. Réessayez dans un instant.', 0, $erreur);
        }

        if ($statut >= 400 && !\in_array($statut, $statutsAcceptes, true)) {
            $this->logger->error('Sendcloud a refusé la demande.', ['chemin' => $chemin, 'statut' => $statut, 'erreurs' => $this->erreurs($donnees)]);

            throw new ExpeditionException(match ($statut) {
                401, 403 => 'Clés Sendcloud refusées : vérifiez SENDCLOUD_PUBLIC_KEY et SENDCLOUD_SECRET_KEY.', 429 => 'Trop de demandes envoyées à Sendcloud : réessayez dans une minute.', default => \sprintf('Sendcloud a refusé la demande (erreur %d). %s', $statut, $this->erreurs($donnees)),
            });
        }

        return $donnees;
    }

    /**
     * @return array<string, mixed>
     */
    private function json(ResponseInterface $reponse): array
    {
        $contenu = $reponse->getContent(false);
        if ('' === $contenu) {
            return [];
        }

        try {
            $donnees = json_decode($contenu, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }

        return \is_array($donnees) ? $donnees : [];
    }

    /**
     * Détail des erreurs Sendcloud (format JSON:API), pour l'admin.
     *
     * @param array<string, mixed> $donnees
     */
    private function erreurs(array $donnees): string
    {
        $erreurs = $donnees['errors'] ?? $donnees['data']['errors'] ?? [];
        $messages = [];
        foreach (\is_array($erreurs) ? $erreurs : [] as $erreur) {
            if (\is_array($erreur)) {
                $messages[] = trim(($erreur['source']['pointer'] ?? '').' '.($erreur['detail'] ?? $erreur['message'] ?? $erreur['code'] ?? ''));
            }
        }

        return implode(' ; ', array_filter($messages));
    }

    /**
     * @return list<string>
     */
    private static function horaires(mixed $horaires): array
    {
        if (!\is_array($horaires)) {
            return [];
        }

        $lignes = [];
        foreach (self::JOURS as $jour => $libelle) {
            $plages = $horaires[$jour] ?? null;
            if (!\is_array($plages) || [] === $plages) {
                continue;
            }
            $textes = [];
            foreach ($plages as $plage) {
                if (\is_array($plage) && isset($plage['start_time'], $plage['end_time'])) {
                    $textes[] = substr((string) $plage['start_time'], 0, 5).'–'.substr((string) $plage['end_time'], 0, 5);
                }
            }
            if ([] !== $textes) {
                $lignes[] = $libelle.' '.implode(', ', $textes);
            }
        }

        return $lignes;
    }
}
