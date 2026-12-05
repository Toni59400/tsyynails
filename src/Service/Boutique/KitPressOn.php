<?php

declare(strict_types=1);

namespace App\Service\Boutique;

use App\Enum\TypeProduitPressOn;

/**
 * Kit commandé, vérifié et figé : taille de chacun des 10 ongles et, selon le produit,
 * - création au créateur : les choix de chaque ongle avec une copie des noms, couleurs et suppléments ;
 * - modèle de la collection ou création sur devis : une copie du produit (nom, prix, photo).
 * La commande ne change pas si l'admin modifie ensuite une option, un modèle ou un prix.
 */
final class KitPressOn
{
    /**
     * @param array<string, array<string, mixed>> $doigts  configuration figée de chaque doigt (clés g1…g5, d1…d5)
     * @param array<string, mixed>|null           $produit copie du modèle ou de la demande de devis (voir ProduitsPressOn), null pour le créateur
     */
    public function __construct(
        public readonly array $doigts,
        public readonly bool $mainsDifferentes,
        public readonly string $teintePeau,
        public readonly ?array $produit = null,
    ) {
    }

    public function typeProduit(): TypeProduitPressOn
    {
        return null === $this->produit ? TypeProduitPressOn::SUR_MESURE : TypeProduitPressOn::from((string) $this->produit['type']);
    }

    /** Total des suppléments des 10 ongles (formes, longueurs, nail arts… payants) ; 0 hors créateur. */
    public function supplementsCentimes(): int
    {
        return array_sum(array_map(static fn (array $doigt): int => (int) ($doigt['supplement'] ?? 0), $this->doigts));
    }

    /**
     * Configuration enregistrée sur la commande (et lue par l'aperçu des mains pour une création au créateur).
     *
     * @return array<string, mixed>
     */
    public function configuration(): array
    {
        return array_filter([
            'version' => 1,
            'mains_differentes' => $this->mainsDifferentes,
            'peau' => $this->teintePeau,
            'doigts' => $this->doigts,
            'produit' => $this->produit,
        ], static fn (mixed $valeur): bool => null !== $valeur);
    }
}
