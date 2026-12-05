<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\DemandeDevis;
use App\Enum\StatutCommande;
use App\Repository\CommandeRepository;
use App\Repository\DemandeDevisRepository;
use App\Service\Boutique\CommandeWorkflow;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Commandes de press-on, chaque heure (tâche planifiée OVH, via app:taches:horaires) :
 * - paiement jamais terminé depuis 24 h : revérifié chez Stripe, sinon commande annulée ;
 * - colis expédiés depuis moins de 30 jours : statut relu chez Sendcloud, commande passée en livrée ;
 * - propositions de devis de plus de 30 jours, jamais commandées : expirées.
 * Idempotente.
 */
#[AsCommand(name: 'app:commandes:actualiser', description: 'Annule les paiements abandonnés et suit la livraison des colis')]
final class ActualiserCommandesCommand extends Command
{
    public function __construct(
        private readonly CommandeRepository $commandes,
        private readonly CommandeWorkflow $workflow,
        private readonly DemandeDevisRepository $demandesDevis,
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $maintenant = $this->clock->now();
        $compteurs = ['expirees' => 0, 'livrees' => 0, 'devis_expires' => 0, 'erreurs' => 0];

        $abandonnees = $this->commandes->findParStatutCreeesAvant(StatutCommande::PAIEMENT_EN_COURS, $maintenant->modify(\sprintf('-%d hours', CommandeWorkflow::DELAI_PAIEMENT_HEURES)));
        foreach ($abandonnees as $commande) {
            try {
                $this->workflow->expirer($commande);
                ++$compteurs['expirees'];
            } catch (\Throwable $erreur) {
                ++$compteurs['erreurs'];
                $this->logger->error('Expiration de commande impossible.', ['commande' => $commande->getId(), 'erreur' => $erreur->getMessage()]);
            }
        }

        foreach ($this->commandes->findExpedieesASuivre($maintenant->modify('-30 days')) as $commande) {
            try {
                if ($this->workflow->actualiserLivraison($commande)) {
                    ++$compteurs['livrees'];
                }
            } catch (\Throwable $erreur) {
                ++$compteurs['erreurs'];
                $this->logger->error('Suivi de colis impossible.', ['commande' => $commande->getId(), 'erreur' => $erreur->getMessage()]);
            }
        }

        foreach ($this->demandesDevis->findPropositionsAvant($maintenant->modify(\sprintf('-%d days', DemandeDevis::VALIDITE_JOURS))) as $demande) {
            $demande->expirer();
            ++$compteurs['devis_expires'];
        }
        $this->entityManager->flush();

        $this->logger->info('Actualisation des commandes terminée.', $compteurs);
        (new SymfonyStyle($input, $output))->success(\sprintf('%d commande(s) expirée(s) ou confirmée(s), %d livrée(s), %d proposition(s) de devis expirée(s), %d erreur(s).', ...array_values($compteurs)));

        return 0 === $compteurs['erreurs'] ? Command::SUCCESS : Command::FAILURE;
    }
}
