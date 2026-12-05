<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Controller\SiteController;
use App\Repository\PhotoRepository;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

/**
 * En-tête 3D de l'accueil : mur de réalisations en miniatures WebP, prochain créneau libre,
 * et repli sur l'en-tête classique tant que les miniatures n'existent pas.
 */
final class Accueil3dTest extends WebTestCase
{
    private KernelBrowser $client;
    private string $dossierVignettes;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $commande = (new Application(self::$kernel))->find('app:demo:charger');
        (new CommandTester($commande))->execute(['--purger' => true]);

        $dossierGalerie = static::getContainer()->getParameter('app.dossier_galerie');
        self::assertIsString($dossierGalerie);
        $this->dossierVignettes = $dossierGalerie.'/vignettes';
        (new Filesystem())->remove($this->dossierVignettes);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dossierVignettes);
        parent::tearDown();
    }

    public function testSansMiniaturesLAccueilGardeLEnteteClassique(): void
    {
        $crawler = $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.fond3d');
        self::assertSelectorNotExists('.accroche--3d');
        self::assertSelectorNotExists('picture source');
        self::assertStringStartsWith('/uploads/galerie/demo-', (string) $crawler->filter('.accroche__photo')->attr('src'));
    }

    public function testAvecMiniaturesLeMurEtLesPhotosLegeresSontServis(): void
    {
        $this->creerMiniatures();

        $crawler = $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.accroche--3d[data-controller="accueil-3d"]');
        self::assertSelectorExists('.fond3d[aria-hidden="true"]');
        // Mur rempli en boucle, puis doublé pour un défilement sans raccord.
        self::assertSelectorCount(2 * SiteController::MUR_TUILES, '.fond3d__vignette');
        foreach ($crawler->filter('.fond3d__vignette') as $tuile) {
            self::assertInstanceOf(\DOMElement::class, $tuile);
            self::assertMatchesRegularExpression('#^/uploads/galerie/vignettes/petite/demo-\d+\.webp$#', $tuile->getAttribute('src'));
            self::assertSame('', $tuile->getAttribute('alt'));
        }
        self::assertSelectorExists('.accroche__galerie[href="/galerie"]');

        // Ordinateur : version moyenne ; téléphone : seulement la miniature, déjà chargée par le mur.
        self::assertMatchesRegularExpression('#^/uploads/galerie/vignettes/moyenne/demo-\d+\.webp$#', (string) $crawler->filter('.accroche__photo')->attr('src'));
        self::assertMatchesRegularExpression('#^/uploads/galerie/vignettes/petite/demo-\d+\.webp$#', (string) $crawler->filter('.vitrine picture source[media="(max-width: 47.99rem)"]')->attr('srcset'));

        // Galerie : versions légères ; plan du site : originaux, pour Google Images.
        $crawler = $this->client->request('GET', '/galerie');
        self::assertStringContainsString('/uploads/galerie/vignettes/moyenne/', (string) $crawler->filter('.galerie img')->first()->attr('src'));
        $this->client->request('GET', '/sitemap.xml');
        $plan = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('/uploads/galerie/demo-', $plan);
        self::assertStringNotContainsString('/vignettes/', $plan);
    }

    public function testLeProchainCreneauLibreEtLaReassuranceSontAffiches(): void
    {
        $this->client->request('GET', '/');

        self::assertSelectorExists('.accroche__creneau[href="/reservation"]');
        self::assertSelectorTextContains('.accroche__creneau', 'Prochain créneau libre');
        self::assertMatchesRegularExpression('/\d{1,2}[\s\x{A0}\x{202F}]*h/u', $this->client->getCrawler()->filter('.accroche__creneau strong')->text());
        self::assertSelectorTextContains('.accroche__reassurance', 'annulation gratuite jusqu\'à 48 h avant');
    }

    public function testSansHorairesAucunCreneauNEstAnnonce(): void
    {
        $entityManager = static::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(\Doctrine\ORM\EntityManagerInterface::class, $entityManager);
        $entityManager->createQuery('DELETE FROM App\Entity\HoraireOuverture h')->execute();

        $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.accroche__creneau');
        self::assertSelectorNotExists('.vitrine__puce--creneau');
    }

    private function creerMiniatures(): void
    {
        $systemeFichiers = new Filesystem();
        foreach (static::getContainer()->get(PhotoRepository::class)->findAll() as $photo) {
            $nom = pathinfo($photo->getFichier(), \PATHINFO_FILENAME).'.webp';
            $systemeFichiers->dumpFile($this->dossierVignettes.'/petite/'.$nom, 'RIFF');
            $systemeFichiers->dumpFile($this->dossierVignettes.'/moyenne/'.$nom, 'RIFF');
        }
    }
}
