<?php

declare(strict_types=1);

namespace App\Service\Boutique\Expedition;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Sendcloud dès que les clés sont configurées ; sinon simulation en développement,
 * et en production un service « non configuré » (suivi saisi à la main, pas de point relais).
 */
final class FabriqueExpedition
{
    /**
     * @param array<string, string|null> $salon
     */
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly LoggerInterface $logger,
        #[Autowire(env: 'SENDCLOUD_PUBLIC_KEY')] private readonly string $clePublique,
        #[Autowire(env: 'SENDCLOUD_SECRET_KEY')] private readonly string $cleSecrete,
        #[Autowire('%app.salon%')] private readonly array $salon,
        #[Autowire('%kernel.environment%')] private readonly string $environnement,
    ) {
    }

    public function creer(): Expedition
    {
        if ('' !== $this->clePublique && '' !== $this->cleSecrete) {
            return new SendcloudExpedition($this->httpClient, $this->logger, $this->clePublique, $this->cleSecrete, $this->salon);
        }

        return 'prod' === $this->environnement ? new ExpeditionNonConfiguree() : new SimulationExpedition();
    }
}
