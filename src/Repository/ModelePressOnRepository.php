<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ModelePressOn;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ModelePressOn>
 */
class ModelePressOnRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ModelePressOn::class);
    }

    /**
     * Modèles visibles sur le site (actifs, avec photo et prix), dans l'ordre d'affichage.
     *
     * @return list<ModelePressOn>
     */
    public function findPublies(): array
    {
        /** @var list<ModelePressOn> */
        return $this->createQueryBuilder('m')
            ->andWhere('m.actif = true')
            ->andWhere('m.photo IS NOT NULL')
            ->andWhere('m.prixCentimes > 0')
            ->orderBy('m.ordre', 'ASC')
            ->addOrderBy('m.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findPublieParSlug(string $slug): ?ModelePressOn
    {
        $modele = $this->findOneBy(['slug' => $slug]);

        return null !== $modele && $modele->estPublie() ? $modele : null;
    }
}
