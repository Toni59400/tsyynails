<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Controller\ConseilsController;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Page Nail art et articles de conseils (stratégie SEO/GEO) : contenu, données structurées, maillage et sitemap.
 */
final class ConseilsTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        (new CommandTester((new Application(self::$kernel))->find('app:demo:charger')))->execute(['--purger' => true]);
    }

    public function testChaqueArticleEstUnePageCompleteEtStructuree(): void
    {
        foreach (ConseilsController::ARTICLES as $slug => [$titre]) {
            $crawler = $this->client->request('GET', '/conseils/'.$slug);

            self::assertResponseIsSuccessful($slug);
            self::assertSelectorTextSame('h1', $titre);
            self::assertStringContainsString($titre, (string) $crawler->filter('title')->text());
            $ld = json_decode((string) $crawler->filter('script[type="application/ld+json"]')->last()->text(), true);
            self::assertIsArray($ld);
            self::assertSame('Article', $ld['@graph'][0]['@type']);
            self::assertSame('BreadcrumbList', $ld['@graph'][1]['@type']);
            self::assertSelectorExists('a[href="/reservation"]');
            self::assertSelectorCount(\count(ConseilsController::ARTICLES) + 1, '.liste-liens li', 'Les autres articles, le nail art et le guide des tailles.');
            self::assertSelectorExists('.liste-liens a[href="/guide-des-tailles-ongles"]');
        }
    }

    public function testLesTarifsCitesViennentDesPrestations(): void
    {
        $this->client->request('GET', '/conseils/gel-gel-x-ou-gainage');
        self::assertSelectorTextContains('table', 'Rallonge l\'ongle');
        // Prestations de démonstration absentes : les prix manquants s'affichent « — », sans erreur.
        self::assertSelectorExists('table td');

        $this->client->request('GET', '/conseils/sante-des-ongles');
        self::assertSelectorTextContains('.article__texte', 'sans HEMA');
        self::assertSelectorTextContains('.article__texte', 'Diabète');
    }

    public function testLaPageNailArtPresenteLesOptionsEtLeursTarifs(): void
    {
        $crawler = $this->client->request('GET', '/nail-art');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Nail art à Arras');
        self::assertSelectorTextContains('.options-nail-art', 'Nail art niveau 1');
        $ld = json_decode((string) $crawler->filter('script[type="application/ld+json"]')->last()->text(), true);
        self::assertIsArray($ld);
        self::assertSame('Service', $ld['@graph'][0]['@type']);
        self::assertNotEmpty($ld['@graph'][0]['hasOfferCatalog']['itemListElement']);
    }

    public function testLesPagesSontReliéesAuSiteEtAuPlanDuSite(): void
    {
        $crawler = $this->client->request('GET', '/conseils');
        self::assertResponseIsSuccessful();
        self::assertCount(\count(ConseilsController::ARTICLES) + 2, $crawler->filter('.carte-conseil'), 'Articles, nail art et guide des tailles.');
        self::assertSelectorExists('.navigation a[href="/nail-art"]');
        self::assertSelectorExists('.navigation a[href="/conseils"][aria-current="page"]');

        $this->client->request('GET', '/sitemap.xml');
        $sitemap = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('/nail-art</loc>', $sitemap);
        foreach (array_keys(ConseilsController::ARTICLES) as $slug) {
            self::assertStringContainsString('/conseils/'.$slug.'</loc>', $sitemap);
        }

        $this->client->request('GET', '/llms.txt');
        self::assertStringContainsString('/conseils/sante-des-ongles', (string) $this->client->getResponse()->getContent());
    }

    public function testUnArticleInconnuNExistePas(): void
    {
        $this->client->request('GET', '/conseils/inconnu');
        self::assertResponseStatusCodeSame(404);
    }
}
