<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\TaillePressOn;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TaillePressOn>
 */
class TaillePressOnRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TaillePressOn::class);
    }

    /**
     * Tailles proposées, de la plus large à la plus étroite, indexées par numéro.
     *
     * @return array<int, TaillePressOn>
     */
    public function findActivesParNumero(): array
    {
        /** @var list<TaillePressOn> $tailles */
        $tailles = $this->createQueryBuilder('t')
            ->andWhere('t.active = true')
            ->orderBy('t.largeurDixiemesMm', 'DESC')
            ->addOrderBy('t.numero', 'ASC')
            ->getQuery()
            ->getResult();

        $parNumero = [];
        foreach ($tailles as $taille) {
            $parNumero[$taille->getNumero()] = $taille;
        }

        return $parNumero;
    }
}
