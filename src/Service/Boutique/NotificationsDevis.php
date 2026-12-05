<?php

declare(strict_types=1);

namespace App\Service\Boutique;

use App\Entity\DemandeDevis;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

/**
 * Emails des demandes de devis, envoyés tout de suite. Les photos ne sont jamais jointes :
 * la prothésiste les voit dans l'admin, la cliente sur la page de sa demande.
 */
final class NotificationsDevis
{
    /**
     * @param array<string, string|null> $salon
     */
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly LoggerInterface $logger,
        #[Autowire('%app.salon%')] private readonly array $salon,
        #[Autowire(env: 'MAILER_EXPEDITEUR')] private readonly string $expediteur,
    ) {
    }

    /** Demande reçue : accusé de réception à la cliente, alerte à la prothésiste. */
    public function recue(DemandeDevis $demande): void
    {
        $this->envoyerALaCliente($demande, 'Votre demande de press-on est bien reçue', 'emails/devis/recue.html.twig');
        $this->envoyer(
            (new TemplatedEmail())
                ->to((string) $this->salon['email'])
                ->subject('Nouvelle demande de devis press-on '.$demande->getReference())
                ->htmlTemplate('emails/devis/nouvelle_demande_admin.html.twig')
                ->context(['demande' => $demande]),
            $demande,
            'nouvelle_demande_admin',
        );
    }

    public function proposee(DemandeDevis $demande): void
    {
        $this->envoyerALaCliente($demande, 'Votre création est possible : voici mon prix', 'emails/devis/proposee.html.twig');
    }

    public function refusee(DemandeDevis $demande): void
    {
        $this->envoyerALaCliente($demande, 'Réponse à votre demande de press-on', 'emails/devis/refusee.html.twig');
    }

    private function envoyerALaCliente(DemandeDevis $demande, string $sujet, string $gabarit): void
    {
        if (null === $demande->getEmail()) {
            return;
        }

        $this->envoyer(
            (new TemplatedEmail())
                ->to(new Address($demande->getEmail(), $demande->getNomComplet()))
                ->subject($sujet.' · '.$this->salon['nom'])
                ->htmlTemplate($gabarit)
                ->context(['demande' => $demande]),
            $demande,
            basename($gabarit, '.html.twig'),
        );
    }

    private function envoyer(TemplatedEmail $email, DemandeDevis $demande, string $type): void
    {
        $email
            ->from(new Address($this->expediteur, (string) $this->salon['nom']))
            ->replyTo((string) $this->salon['email']);

        try {
            $this->mailer->send($email);
        } catch (TransportExceptionInterface $erreur) {
            $this->logger->error('Email de devis non envoyé.', ['type' => $type, 'demande' => $demande->getId(), 'erreur' => $erreur->getMessage()]);
        }
    }
}
