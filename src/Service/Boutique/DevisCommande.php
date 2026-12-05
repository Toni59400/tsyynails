<?php

declare(strict_types=1);

namespace App\Service\Boutique;

use App\Enum\ModeLivraison;

/**
 * Prix d'une commande, toujours calculé côté serveur.
 */
final class DevisCommande
{
    /**
     * @param list<array{libelle: string, quantite: int, unitaire: int, montant: int}> $lignes articles (hors livraison)
     */
    public function __construct(
        public readonly array $lignes,
        public readonly int $sousTotalCentimes,
        public readonly ModeLivraison $modeLivraison,
        public readonly string $libelleLivraison,
        public readonly int $fraisPortCentimes,
        /** Livraison offerte grâce au seuil de gratuité. */
        public readonly bool $livraisonOfferte,
    ) {
    }

    public function totalCentimes(): int
    {
        return $this->sousTotalCentimes + $this->fraisPortCentimes;
    }

    /**
     * Lignes enregistrées sur la commande : articles puis livraison.
     *
     * @return list<array{libelle: string, quantite: int, unitaire: int, montant: int}>
     */
    public function lignesAvecLivraison(): array
    {
        return [...$this->lignes, [
            'libelle' => $this->libelleLivraison.($this->livraisonOfferte ? ' (offerte)' : ''),
            'quantite' => 1,
            'unitaire' => $this->fraisPortCentimes,
            'montant' => $this->fraisPortCentimes,
        ]];
    }
}
