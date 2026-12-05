<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\OptionPressOn;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<OptionPressOn>
 */
class OptionPressOnRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, OptionPressOn::class);
    }

    /**
     * Options proposées dans le créateur, par type puis dans l'ordre d'affichage.
     *
     * @return list<OptionPressOn>
     */
    public function findActives(): array
    {
        /** @var list<OptionPressOn> */
        return $this->createQueryBuilder('o')
            ->andWhere('o.active = true')
            ->orderBy('o.type', 'ASC')
            ->addOrderBy('o.ordre', 'ASC')
            ->addOrderBy('o.id', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
