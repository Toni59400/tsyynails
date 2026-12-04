<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Evenement;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Evenement>
 */
class EvenementRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Evenement::class);
    }

    /**
     * Événements publiés pas encore terminés, du plus proche au plus lointain.
     *
     * @return list<Evenement>
     */
    public function findAVenir(\DateTimeImmutable $maintenant, int $limite = 3): array
    {
        /** @var list<Evenement> */
        return $this->createQueryBuilder('e')
            ->andWhere('e.publie = true')
            ->andWhere('e.fin > :maintenant')
            ->setParameter('maintenant', $maintenant)
            ->orderBy('e.debut', 'ASC')
            ->setMaxResults($limite)
            ->getQuery()
            ->getResult();
    }
}
