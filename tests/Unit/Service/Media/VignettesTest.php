<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Media;

use App\Service\Media\Vignettes;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Filesystem\Filesystem;

final class VignettesTest extends TestCase
{
    private string $dossier;

    protected function setUp(): void
    {
        $this->dossier = sys_get_temp_dir().'/vignettes-'.bin2hex(random_bytes(4));
        mkdir($this->dossier);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dossier);
    }

    public function testProduitUneMiniatureCarreeEtUneVersionMoyenneEnWebp(): void
    {
        if (!Vignettes::disponible()) {
            self::markTestSkipped('Extension GD avec WebP absente.');
        }
        $image = imagecreatetruecolor(1600, 1200);
        self::assertNotFalse($image);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, 120, 140));
        imagepng($image, $this->dossier.'/photo.png');

        $vignettes = new Vignettes($this->dossier, new NullLogger());
        self::assertNull($vignettes->url('photo.png', 'petite'));

        self::assertTrue($vignettes->generer('photo.png'));

        self::assertTrue($vignettes->existent('photo.png'));
        self::assertSame('uploads/galerie/vignettes/petite/photo.webp', $vignettes->url('photo.png', 'petite'));
        $petite = getimagesize($this->dossier.'/vignettes/petite/photo.webp');
        $moyenne = getimagesize($this->dossier.'/vignettes/moyenne/photo.webp');
        self::assertIsArray($petite);
        self::assertIsArray($moyenne);
        self::assertSame([320, 320, 'image/webp'], [$petite[0], $petite[1], $petite['mime']]);
        self::assertSame([1000, 750], [$moyenne[0], $moyenne[1]]);
    }

    public function testUnFichierIllisibleNeProduitRienEtNeLevePasDErreur(): void
    {
        if (!Vignettes::disponible()) {
            self::markTestSkipped('Extension GD avec WebP absente.');
        }
        file_put_contents($this->dossier.'/abimee.jpg', 'pas une image');
        $vignettes = new Vignettes($this->dossier, new NullLogger());

        self::assertFalse($vignettes->generer('abimee.jpg'));
        self::assertFalse($vignettes->existent('abimee.jpg'));
        self::assertNull($vignettes->url('abimee.jpg', 'moyenne'));
    }

    public function testUnePhotoAbsenteEstIgnoree(): void
    {
        self::assertFalse((new Vignettes($this->dossier, new NullLogger()))->generer('absente.jpg'));
    }
}
