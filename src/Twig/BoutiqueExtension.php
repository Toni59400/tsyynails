<?php

declare(strict_types=1);

namespace App\Twig;

use App\Service\Boutique\CatalogueCreation;
use App\Service\Boutique\TarificationBoutique;
use Twig\Attribute\AsTwigFunction;

/**
 * Boutique press-on dans les gabarits : lien du menu (seulement si ouverte), teintes des mains virtuelles.
 */
final class BoutiqueExtension
{
    private ?bool $ouverte = null;

    public function __construct(private readonly TarificationBoutique $tarification)
    {
    }

    #[AsTwigFunction('boutique_ouverte')]
    public function boutiqueOuverte(): bool
    {
        try {
            return $this->ouverte ??= $this->tarification->boutiqueOuverte();
        } catch (\Throwable) {
            // Base pas encore migrée : le site s'affiche sans la boutique.
            return $this->ouverte = false;
        }
    }

    /**
     * @return array<int, string> teinte (1 à 6, clé de la configuration) => couleur hexadécimale
     */
    #[AsTwigFunction('teintes_peau')]
    public function teintesPeau(): array
    {
        return CatalogueCreation::TEINTES_PEAU;
    }
}
