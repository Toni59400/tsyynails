<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Client;
use App\Entity\Commande;
use App\Enum\StatutCommande;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Commande>
 */
class CommandeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Commande::class);
    }

    /**
     * @return list<Commande>
     */
    public function findParStatutCreeesAvant(StatutCommande $statut, \DateTimeImmutable $avant): array
    {
        /** @var list<Commande> */
        return $this->createQueryBuilder('c')
            ->andWhere('c.statut = :statut')
            ->andWhere('c.creeLe < :avant')
            ->setParameter('statut', $statut)
            ->setParameter('avant', $avant)
            ->getQuery()
            ->getResult();
    }

    /**
     * Colis en route dont on suit la livraison auprès du transporteur (depuis moins de 30 jours).
     *
     * @return list<Commande>
     */
    public function findExpedieesASuivre(\DateTimeImmutable $depuis): array
    {
        /** @var list<Commande> */
        return $this->createQueryBuilder('c')
            ->andWhere('c.statut = :statut')
            ->andWhere('c.envoiId IS NOT NULL')
            ->andWhere('c.expedieeLe >= :depuis')
            ->setParameter('statut', StatutCommande::EXPEDIEE)
            ->setParameter('depuis', $depuis)
            ->getQuery()
            ->getResult();
    }

    public function countAPreparer(): int
    {
        return (int) $this->createQueryBuilder('c')
            ->select('COUNT(c.id)')
            ->andWhere('c.statut = :statut')
            ->setParameter('statut', StatutCommande::PAYEE)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Commandes passées (payées) de la cliente, les plus récentes d'abord.
     *
     * @return list<Commande>
     */
    public function findPayeesPour(Client $client): array
    {
        /** @var list<Commande> */
        return $this->createQueryBuilder('c')
            ->andWhere('c.client = :client')
            ->andWhere('c.statut IN (:statuts)')
            ->setParameter('client', $client)
            ->setParameter('statuts', [StatutCommande::PAYEE, StatutCommande::EXPEDIEE, StatutCommande::PRETE, StatutCommande::LIVREE, StatutCommande::REMBOURSEE])
            ->orderBy('c.creeLe', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Toutes les commandes de la cliente, quel que soit leur statut (export et suppression du compte).
     *
     * @return list<Commande>
     */
    public function findPourClient(Client $client): array
    {
        /** @var list<Commande> */
        return $this->createQueryBuilder('c')
            ->andWhere('c.client = :client')
            ->setParameter('client', $client)
            ->orderBy('c.creeLe', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Commandes terminées depuis longtemps, encore nominatives (purge RGPD).
     * Terminée = livrée, annulée, remboursée ; une commande expédiée jamais confirmée livrée compte à partir de l'expédition.
     *
     * @return list<Commande>
     */
    public function findAAnonymiser(\DateTimeImmutable $avant): array
    {
        /** @var list<Commande> */
        return $this->createQueryBuilder('c')
            ->andWhere('c.anonymiseeLe IS NULL')
            ->andWhere('(c.livreeLe IS NOT NULL AND c.livreeLe < :avant)
                OR (c.livreeLe IS NULL AND c.annuleeLe IS NOT NULL AND c.annuleeLe < :avant)
                OR (c.livreeLe IS NULL AND c.annuleeLe IS NULL AND c.expedieeLe IS NOT NULL AND c.expedieeLe < :avant)')
            ->setParameter('avant', $avant)
            ->getQuery()
            ->getResult();
    }

    /**
     * Date de la dernière commande payée de chaque cliente (activité prise en compte par la purge RGPD).
     *
     * @return array<int, \DateTimeImmutable>
     */
    public function dernieresCommandesParClient(): array
    {
        /** @var list<array{client: int|string, derniere: string}> $lignes */
        $lignes = $this->createQueryBuilder('c')
            ->select('IDENTITY(c.client) AS client', 'MAX(c.creeLe) AS derniere')
            ->andWhere('c.client IS NOT NULL')
            ->andWhere('c.payeeLe IS NOT NULL')
            ->groupBy('c.client')
            ->getQuery()
            ->getArrayResult();

        $dates = [];
        foreach ($lignes as $ligne) {
            $dates[(int) $ligne['client']] = new \DateTimeImmutable($ligne['derniere']);
        }

        return $dates;
    }

    /**
     * Commandes jamais payées (paiement abandonné), encore nominatives : rien à garder pour la comptabilité.
     *
     * @return list<Commande>
     */
    public function findAbandonneesAvant(\DateTimeImmutable $avant): array
    {
        /** @var list<Commande> */
        return $this->createQueryBuilder('c')
            ->andWhere('c.anonymiseeLe IS NULL')
            ->andWhere('c.statut = :statut')
            ->andWhere('c.annuleeLe < :avant')
            ->setParameter('statut', StatutCommande::ANNULEE)
            ->setParameter('avant', $avant)
            ->getQuery()
            ->getResult();
    }
}
