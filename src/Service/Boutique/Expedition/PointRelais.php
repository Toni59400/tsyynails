<?php

declare(strict_types=1);

namespace App\Service\Boutique\Expedition;

final class PointRelais
{
    /**
     * @param list<string> $horaires une ligne par jour ouvert (« Lun. 09:00–12:00, 14:00–19:00 »)
     */
    public function __construct(
        public readonly int $id,
        public readonly string $nom,
        public readonly string $adresse,
        public readonly string $codePostal,
        public readonly string $ville,
        public readonly string $transporteur,
        public readonly ?int $distanceMetres,
        public readonly array $horaires,
    ) {
    }

    /**
     * Copie gardée en session puis sur la commande.
     *
     * @return array{nom: string, adresse: string, code_postal: string, ville: string, transporteur: string}
     */
    public function copie(): array
    {
        return [
            'nom' => $this->nom,
            'adresse' => $this->adresse,
            'code_postal' => $this->codePostal,
            'ville' => $this->ville,
            'transporteur' => $this->transporteur,
        ];
    }

    /**
     * @return array{id: int, nom: string, adresse: string, code_postal: string, ville: string, transporteur: string, distance: ?int, horaires: list<string>}
     */
    public function enTableau(): array
    {
        return ['id' => $this->id] + $this->copie() + ['distance' => $this->distanceMetres, 'horaires' => $this->horaires];
    }

    /**
     * @param array{id: int, nom: string, adresse: string, code_postal: string, ville: string, transporteur: string, distance: ?int, horaires: list<string>} $tableau
     */
    public static function depuisTableau(array $tableau): self
    {
        return new self($tableau['id'], $tableau['nom'], $tableau['adresse'], $tableau['code_postal'], $tableau['ville'], $tableau['transporteur'], $tableau['distance'], $tableau['horaires']);
    }
}
