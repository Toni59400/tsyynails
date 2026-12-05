<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\CommandeRepository;
use App\Service\Boutique\CommandeWorkflow;
use App\Service\Boutique\Expedition\ExpeditionException;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Notifications de Sendcloud (changement de statut d'un colis). À déclarer dans Sendcloud :
 * Paramètres → Intégrations → « Sendcloud API » → Webhook, URL https://<domaine>/sendcloud/webhook.
 *
 * Signature HMAC-SHA256 (en-tête Sendcloud-Signature) vérifiée sur le corps brut. Le contenu sert seulement
 * à retrouver la commande : le statut est relu auprès de Sendcloud (source sûre), ce qui rend le traitement idempotent.
 * La tâche horaire fait la même vérification si un webhook se perd.
 */
final class SendcloudWebhookController
{
    public function __construct(
        #[Autowire(env: 'SENDCLOUD_WEBHOOK_KEY')] private readonly string $cleWebhook,
        #[Autowire(env: 'SENDCLOUD_SECRET_KEY')] private readonly string $cleSecrete,
        private readonly CommandeRepository $commandes,
        private readonly CommandeWorkflow $workflow,
        private readonly LoggerInterface $logger,
    ) {
    }

    #[Route('/sendcloud/webhook', name: 'app_sendcloud_webhook', methods: ['POST'])]
    public function __invoke(Request $request): Response
    {
        $cle = '' !== $this->cleWebhook ? $this->cleWebhook : $this->cleSecrete;
        if ('' === $cle) {
            return new Response('Webhook non configuré.', Response::HTTP_SERVICE_UNAVAILABLE);
        }

        $corps = $request->getContent();
        $signature = (string) $request->headers->get('Sendcloud-Signature');
        if ('' === $signature || !hash_equals(hash_hmac('sha256', $corps, $cle), $signature)) {
            $this->logger->warning('Webhook Sendcloud refusé : signature invalide.');

            return new Response('Signature invalide.', Response::HTTP_BAD_REQUEST);
        }

        try {
            $donnees = json_decode($corps, true, 32, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return new Response('Contenu illisible.', Response::HTTP_BAD_REQUEST);
        }
        $colis = \is_array($donnees) ? ($donnees['parcel'] ?? $donnees['data']['parcel'] ?? $donnees['data'] ?? null) : null;
        $colisId = \is_array($colis) && isset($colis['id']) && is_numeric($colis['id']) ? (int) $colis['id'] : null;
        $commande = null === $colisId ? null : $this->commandes->findOneBy(['colisId' => $colisId]);
        if (null === $commande) {
            // Événement sans rapport avec une commande (test de Sendcloud, autre intégration) : accepté sans rien faire.
            return new Response('Ignoré.');
        }

        try {
            if ($this->workflow->actualiserLivraison($commande)) {
                $this->logger->notice('Commande livrée (webhook Sendcloud).', ['commande' => $commande->getId()]);
            }
        } catch (ExpeditionException $erreur) {
            // Sendcloud renverra l'événement ; la tâche horaire vérifie aussi les colis en route.
            return new Response($erreur->getMessage(), Response::HTTP_SERVICE_UNAVAILABLE);
        }

        return new Response('OK');
    }
}
