<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\CarteCadeau;
use App\Entity\Reservation;
use App\Enum\StatutReservation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CarteCadeau>
 */
class CarteCadeauRepository extends ServiceEntityRepository
{
    /** Un rendez-vous dans l'un de ces statuts rend son montant à la carte. */
    public const STATUTS_RESTITUES = [StatutReservation::REFUSEE, StatutReservation::EXPIREE, StatutReservation::ANNULEE];

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CarteCadeau::class);
    }

    public function findParCode(string $saisie): ?CarteCadeau
    {
        $code = CarteCadeau::normaliser($saisie);

        return CarteCadeau::LONGUEUR_CODE === \strlen($code) ? $this->findOneBy(['code' => $code]) : null;
    }

    /** Montant déjà utilisé par des rendez-vous (hors annulés, refusés, expirés). */
    public function montantUtilise(CarteCadeau $carte): int
    {
        return (int) $this->getEntityManager()->createQueryBuilder()
            ->select('COALESCE(SUM(r.carteCadeauCentimes), 0)')
            ->from(Reservation::class, 'r')
            ->andWhere('r.carteCadeau = :carte')
            ->andWhere('r.statut NOT IN (:restitues)')
            ->setParameter('carte', $carte)
            ->setParameter('restitues', self::STATUTS_RESTITUES)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function solde(CarteCadeau $carte): int
    {
        return max(0, $carte->getMontantCentimes() - $this->montantUtilise($carte));
    }

    /**
     * Soldes de plusieurs cartes en une requête (liste de l'admin, impression).
     *
     * @param list<CarteCadeau> $cartes
     *
     * @return array<int, int> solde par identifiant de carte
     */
    public function soldes(array $cartes): array
    {
        if ([] === $cartes) {
            return [];
        }
        /** @var list<array{carte: int|string, utilise: int|string}> $lignes */
        $lignes = $this->getEntityManager()->createQueryBuilder()
            ->select('IDENTITY(r.carteCadeau) AS carte', 'SUM(r.carteCadeauCentimes) AS utilise')
            ->from(Reservation::class, 'r')
            ->andWhere('r.carteCadeau IN (:cartes)')
            ->andWhere('r.statut NOT IN (:restitues)')
            ->setParameter('cartes', $cartes)
            ->setParameter('restitues', self::STATUTS_RESTITUES)
            ->groupBy('r.carteCadeau')
            ->getQuery()
            ->getArrayResult();
        $utilises = [];
        foreach ($lignes as $ligne) {
            $utilises[(int) $ligne['carte']] = (int) $ligne['utilise'];
        }

        $soldes = [];
        foreach ($cartes as $carte) {
            $soldes[(int) $carte->getId()] = max(0, $carte->getMontantCentimes() - ($utilises[(int) $carte->getId()] ?? 0));
        }

        return $soldes;
    }

    /**
     * @return list<CarteCadeau>
     */
    public function findParLot(string $lot): array
    {
        /** @var list<CarteCadeau> */
        return $this->findBy(['lot' => $lot], ['id' => 'ASC']);
    }

    /**
     * Lots existants, du plus récent au plus ancien (page d'impression).
     *
     * @return list<string>
     */
    public function lots(): array
    {
        /** @var list<array{lot: string}> $lignes */
        $lignes = $this->createQueryBuilder('c')
            ->select('c.lot AS lot', 'MAX(c.creeLe) AS dernier')
            ->groupBy('c.lot')
            ->orderBy('dernier', 'DESC')
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn (array $l): string => $l['lot'], $lignes);
    }
}
