<?php

declare(strict_types=1);

namespace App\Service\CarteCadeau;

use App\Entity\CarteCadeau;
use App\Repository\CarteCadeauRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Cartes cadeaux : génération par lot, activation à la vente, annulation, vérification d'un code.
 * L'utilisation sur un rendez-vous passe par ReservationWorkflow (sous verrou, comme la réservation du créneau).
 */
final class CartesCadeaux
{
    public const MAX_PAR_LOT = 80;

    public function __construct(
        private readonly CarteCadeauRepository $cartes,
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Crée un lot de cartes à imprimer (non activées : elles ne valent rien avant la vente).
     *
     * @return list<CarteCadeau>
     */
    public function generer(int $nombre, int $montantCentimes, string $lot, string $auteur): array
    {
        $lot = trim($lot);
        if ($nombre < 1 || $nombre > self::MAX_PAR_LOT) {
            throw new \LogicException(\sprintf('Entre 1 et %d cartes par lot.', self::MAX_PAR_LOT));
        }
        if ($montantCentimes < 100 || $montantCentimes > 100000) {
            throw new \LogicException('Montant entre 1 € et 1 000 €.');
        }
        if ('' === $lot || mb_strlen($lot) > 80) {
            throw new \LogicException('Donnez un nom au lot (80 caractères au plus).');
        }

        $maintenant = $this->clock->now();
        $codes = [];
        while (\count($codes) < $nombre) {
            $code = CarteCadeau::genererCode();
            // Collision quasi impossible (31^12 codes) mais vérifiée : le code est aussi unique en base.
            if (!isset($codes[$code]) && null === $this->cartes->findOneBy(['code' => $code])) {
                $codes[$code] = new CarteCadeau($code, $montantCentimes, $lot, $maintenant);
                $this->entityManager->persist($codes[$code]);
            }
        }
        $this->entityManager->flush();
        $this->logger->notice('Cartes cadeaux générées.', ['nombre' => $nombre, 'montant' => $montantCentimes, 'lot' => $lot, 'par' => $auteur]);

        return array_values($codes);
    }

    public function activer(CarteCadeau $carte, string $auteur): void
    {
        $carte->activer($this->clock->now());
        $this->entityManager->flush();
        $this->logger->notice('Carte cadeau activée (vendue).', ['carte' => $carte->getId(), 'par' => $auteur]);
    }

    public function annuler(CarteCadeau $carte, string $auteur): void
    {
        $carte->annuler($this->clock->now());
        $this->entityManager->flush();
        $this->logger->notice('Carte cadeau annulée.', ['carte' => $carte->getId(), 'par' => $auteur]);
    }

    /**
     * Carte utilisable pour ce code, avec son solde ; sinon une explication pour la cliente.
     *
     * @throws \LogicException
     */
    public function utilisable(string $saisie): CarteCadeau
    {
        $carte = $this->cartes->findParCode($saisie) ?? throw new \LogicException('Ce code de carte cadeau est inconnu : vérifiez-le.');
        $maintenant = $this->clock->now();

        match ($carte->statut($maintenant)) {
            'generee' => throw new \LogicException('Cette carte cadeau n\'est pas encore activée : contactez-moi.'),
            'annulee' => throw new \LogicException('Cette carte cadeau n\'est plus valable.'),
            'expiree' => throw new \LogicException(\sprintf('Cette carte cadeau a expiré le %s.', $carte->getExpireLe()?->format('d/m/Y'))),
            default => null,
        };
        if ($this->cartes->solde($carte) <= 0) {
            throw new \LogicException('Cette carte cadeau a déjà été entièrement utilisée.');
        }

        return $carte;
    }

    public function solde(CarteCadeau $carte): int
    {
        return $this->cartes->solde($carte);
    }
}
