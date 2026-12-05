<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\Photo;
use App\Service\Media\Vignettes;
use Twig\Attribute\AsTwigFunction;

/**
 * Photos de la galerie dans les gabarits : version WebP légère si elle existe, original sinon.
 */
final class MediaExtension
{
    public function __construct(private readonly Vignettes $vignettes)
    {
    }

    /** Chemin pour asset() de la version légère, ou null si elle n'existe pas (encore). */
    #[AsTwigFunction('vignette')]
    public function vignette(Photo $photo, string $format = 'moyenne'): ?string
    {
        return $this->vignettes->url($photo->getFichier(), $format);
    }

    /** Chemin pour asset() de la photo à afficher : version légère si possible, original sinon. */
    #[AsTwigFunction('photo_web')]
    public function photoWeb(Photo $photo, string $format = 'moyenne'): string
    {
        return $this->vignettes->url($photo->getFichier(), $format) ?? 'uploads/galerie/'.$photo->getFichier();
    }
}
