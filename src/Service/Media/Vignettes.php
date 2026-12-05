<?php

declare(strict_types=1);

namespace App\Service\Media;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Versions WebP légères des photos de la galerie, pour l'affichage :
 * - « petite » : carré de 320 px (mur de réalisations de l'accueil, ~7 Ko) ;
 * - « moyenne » : 1 000 px de côté au maximum (galerie, photo de l'accueil).
 * L'original reste servi tant qu'une version n'existe pas (extension d'image absente, fichier illisible).
 */
final class Vignettes
{
    /** @var array<string, array{0: int, 1: bool}> côté en pixels, recadrage carré */
    public const FORMATS = [
        'petite' => [320, true],
        'moyenne' => [1000, false],
    ];
    public const QUALITE = 72;

    public function __construct(
        #[Autowire('%app.dossier_galerie%')]
        private readonly string $dossier,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function disponible(): bool
    {
        return \function_exists('imagewebp') && \function_exists('imagecreatefromstring');
    }

    /** Chemin public (pour asset()) de la version demandée, ou null si elle n'a pas encore été produite. */
    public function url(string $fichier, string $format): ?string
    {
        return is_file($this->chemin($fichier, $format)) ? 'uploads/galerie/vignettes/'.$format.'/'.self::nom($fichier) : null;
    }

    public function existent(string $fichier): bool
    {
        foreach (array_keys(self::FORMATS) as $format) {
            if (!is_file($this->chemin($fichier, $format))) {
                return false;
            }
        }

        return true;
    }

    /**
     * Produit toutes les versions d'une photo de la galerie. Ne lève jamais d'exception :
     * une photo sans version légère reste affichée avec son original.
     */
    public function generer(string $fichier): bool
    {
        $source = $this->dossier.'/'.basename($fichier);
        if (!self::disponible() || !is_file($source)) {
            return false;
        }

        $image = false;
        try {
            $image = @imagecreatefromstring((string) file_get_contents($source));
            if (false === $image) {
                throw new \RuntimeException('format non reconnu');
            }
            foreach (self::FORMATS as $format => [$cote, $carre]) {
                $destination = $this->chemin($fichier, $format);
                if (!is_dir(\dirname($destination)) && !@mkdir(\dirname($destination), 0755, true) && !is_dir(\dirname($destination))) {
                    throw new \RuntimeException('dossier des vignettes impossible à créer');
                }
                $version = self::redimensionner($image, $cote, $carre);
                $ok = imagewebp($version, $destination, self::QUALITE);
                if ($version !== $image) {
                    imagedestroy($version);
                }
                if (!$ok) {
                    throw new \RuntimeException('écriture WebP impossible');
                }
            }

            return true;
        } catch (\Throwable $erreur) {
            $this->logger->warning('Vignette de photo impossible à produire, l\'original sera affiché.', ['fichier' => basename($fichier), 'erreur' => $erreur->getMessage()]);
            $this->supprimer($fichier);

            return false;
        } finally {
            if (false !== $image) {
                imagedestroy($image);
            }
        }
    }

    public function supprimer(string $fichier): void
    {
        foreach (array_keys(self::FORMATS) as $format) {
            @unlink($this->chemin($fichier, $format));
        }
    }

    private function chemin(string $fichier, string $format): string
    {
        return $this->dossier.'/vignettes/'.$format.'/'.self::nom($fichier);
    }

    private static function nom(string $fichier): string
    {
        return pathinfo(basename($fichier), \PATHINFO_FILENAME).'.webp';
    }

    private static function redimensionner(\GdImage $image, int $cote, bool $carre): \GdImage
    {
        $largeur = imagesx($image);
        $hauteur = imagesy($image);

        if ($carre) {
            // Recadrage au centre, comme object-fit: cover.
            $taille = min($largeur, $hauteur);
            [$x, $y, $l, $h] = [intdiv($largeur - $taille, 2), intdiv($hauteur - $taille, 2), $taille, $taille];
            [$finale, $finaleH] = [min($cote, $taille), min($cote, $taille)];
        } else {
            $echelle = min(1, $cote / max($largeur, $hauteur));
            [$x, $y, $l, $h] = [0, 0, $largeur, $hauteur];
            [$finale, $finaleH] = [max(1, (int) round($largeur * $echelle)), max(1, (int) round($hauteur * $echelle))];
        }

        $version = imagecreatetruecolor($finale, $finaleH);
        if (false === $version) {
            throw new \RuntimeException('mémoire insuffisante');
        }
        imagealphablending($version, false);
        imagesavealpha($version, true);
        imagecopyresampled($version, $image, 0, 0, $x, $y, $finale, $finaleH, $l, $h);

        return $version;
    }
}
