<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Client;
use App\Entity\DemandeDevis;
use App\Enum\StatutDevis;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<DemandeDevis>
 */
class DemandeDevisRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DemandeDevis::class);
    }

    /** Demandes en attente d'une réponse (badge du menu admin). */
    public function countNouvelles(): int
    {
        return $this->count(['statut' => StatutDevis::NOUVELLE]);
    }

    /**
     * Propositions de prix dont la validité est passée.
     *
     * @return list<DemandeDevis>
     */
    public function findPropositionsAvant(\DateTimeImmutable $reponduAvant): array
    {
        /** @var list<DemandeDevis> */
        return $this->createQueryBuilder('d')
            ->andWhere('d.statut = :statut')
            ->andWhere('d.reponduLe < :limite')
            ->setParameter('statut', StatutDevis::PROPOSEE)
            ->setParameter('limite', $reponduAvant)
            ->getQuery()
            ->getResult();
    }

    /**
     * Demandes jamais commandées, envoyées avant la date : à supprimer (RGPD).
     *
     * @return list<DemandeDevis>
     */
    public function findNonCommandeesAvant(\DateTimeImmutable $creeesAvant): array
    {
        /** @var list<DemandeDevis> */
        return $this->createQueryBuilder('d')
            ->andWhere('d.statut != :commandee')
            ->andWhere('d.creeLe < :limite')
            ->setParameter('commandee', StatutDevis::COMMANDEE)
            ->setParameter('limite', $creeesAvant)
            ->getQuery()
            ->getResult();
    }

    /**
     * Demandes commandées avant la date, pas encore anonymisées (RGPD, même durée que les commandes).
     *
     * @return list<DemandeDevis>
     */
    public function findCommandeesAAnonymiser(\DateTimeImmutable $commandeesAvant): array
    {
        /** @var list<DemandeDevis> */
        return $this->createQueryBuilder('d')
            ->andWhere('d.statut = :commandee')
            ->andWhere('d.commandeeLe < :limite')
            ->andWhere('d.anonymiseeLe IS NULL')
            ->setParameter('commandee', StatutDevis::COMMANDEE)
            ->setParameter('limite', $commandeesAvant)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<DemandeDevis>
     */
    public function findPourClient(Client $client): array
    {
        /** @var list<DemandeDevis> */
        return $this->createQueryBuilder('d')
            ->andWhere('d.client = :client')
            ->setParameter('client', $client)
            ->orderBy('d.creeLe', 'DESC')
            ->getQuery()
            ->getResult();
    }
}
