<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Cycle de vie d'une commande de press-on. Les transitions passent toutes par CommandeWorkflow.
 */
enum StatutCommande: string
{
    /** Créée, en attente du paiement par carte. Expire si la cliente abandonne. */
    case PAIEMENT_EN_COURS = 'paiement_en_cours';
    /** Payée : à fabriquer puis expédier. */
    case PAYEE = 'payee';
    /** Étiquette créée, colis remis au transporteur, lien de suivi envoyé. */
    case EXPEDIEE = 'expediee';
    /** Retrait au salon : le kit est prêt, la cliente est prévenue. */
    case PRETE = 'prete';
    /** Colis livré, ou kit remis en main propre au salon. */
    case LIVREE = 'livree';
    /** Jamais payée (abandon) ou annulée avant paiement. */
    case ANNULEE = 'annulee';
    /** Payée puis annulée par le salon : paiement remboursé. */
    case REMBOURSEE = 'remboursee';

    public function libelle(): string
    {
        return match ($this) {
            self::PAIEMENT_EN_COURS => 'Paiement en cours',
            self::PAYEE => 'À préparer',
            self::EXPEDIEE => 'Expédiée',
            self::PRETE => 'Prête à retirer',
            self::LIVREE => 'Livrée / remise',
            self::ANNULEE => 'Annulée',
            self::REMBOURSEE => 'Remboursée',
        };
    }

    /** Commande réellement passée (payée), visible dans l'espace cliente et les statistiques. */
    public function estPayee(): bool
    {
        return \in_array($this, [self::PAYEE, self::EXPEDIEE, self::PRETE, self::LIVREE], true);
    }
}
