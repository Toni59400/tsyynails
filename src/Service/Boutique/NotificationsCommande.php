<?php

declare(strict_types=1);

namespace App\Service\Boutique;

use App\Entity\Commande;
use App\Entity\Parametre;
use App\Repository\ParametreRepository;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

/**
 * Emails des commandes de press-on, envoyés tout de suite (pas de file d'attente sur OVH mutualisé).
 * Un email qui échoue est journalisé (sans adresse ni contenu) mais ne bloque jamais la commande.
 */
final class NotificationsCommande
{
    /**
     * @param array<string, string|null> $salon
     */
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly LoggerInterface $logger,
        private readonly ParametreRepository $parametres,
        #[Autowire('%app.salon%')] private readonly array $salon,
        #[Autowire(env: 'MAILER_EXPEDITEUR')] private readonly string $expediteur,
    ) {
    }

    /** Paiement reçu : confirmation à la cliente, alerte à la prothésiste. */
    public function payee(Commande $commande): void
    {
        $this->envoyerALaCliente($commande, 'Votre commande de press-on est confirmée', 'emails/commande/confirmee.html.twig', [
            'delai_jours' => $this->parametres->valeur(Parametre::BOUTIQUE_DELAI_FABRICATION_JOURS),
        ]);
        $this->envoyer(
            (new TemplatedEmail())
                ->to((string) $this->salon['email'])
                ->subject('Nouvelle commande de press-on '.$commande->getReference())
                ->htmlTemplate('emails/commande/nouvelle_commande_admin.html.twig')
                ->context(['commande' => $commande]),
            $commande,
            'nouvelle_commande_admin',
        );
    }

    public function expediee(Commande $commande): void
    {
        $this->envoyerALaCliente($commande, 'Vos press-on sont en route', 'emails/commande/expediee.html.twig');
    }

    public function prete(Commande $commande): void
    {
        $this->envoyerALaCliente($commande, 'Vos press-on vous attendent au salon', 'emails/commande/prete.html.twig');
    }

    public function remboursee(Commande $commande): void
    {
        $this->envoyerALaCliente($commande, 'Votre commande est annulée et remboursée', 'emails/commande/remboursee.html.twig');
    }

    /**
     * @param array<string, mixed> $contexte
     */
    private function envoyerALaCliente(Commande $commande, string $sujet, string $gabarit, array $contexte = []): void
    {
        if (null === $commande->getEmail()) {
            return;
        }

        $this->envoyer(
            (new TemplatedEmail())
                ->to(new Address($commande->getEmail(), $commande->getNomComplet()))
                ->subject($sujet.' · '.$this->salon['nom'])
                ->htmlTemplate($gabarit)
                ->context($contexte + ['commande' => $commande]),
            $commande,
            basename($gabarit, '.html.twig'),
        );
    }

    private function envoyer(TemplatedEmail $email, Commande $commande, string $type): void
    {
        $email
            ->from(new Address($this->expediteur, (string) $this->salon['nom']))
            ->replyTo((string) $this->salon['email']);

        try {
            $this->mailer->send($email);
        } catch (TransportExceptionInterface $erreur) {
            $this->logger->error('Email de commande non envoyé.', ['type' => $type, 'commande' => $commande->getId(), 'erreur' => $erreur->getMessage()]);
        }
    }
}
