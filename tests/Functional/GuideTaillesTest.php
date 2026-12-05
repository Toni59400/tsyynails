<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Parametre;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Guide des tailles d'ongles : page publique même boutique fermée, outil de mesure du tunnel (tailles mémorisées),
 * données structurées (Article, HowTo, FAQ, fil d'Ariane), boutons de commande seulement boutique ouverte, sitemap.
 */
final class GuideTaillesTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testLaPageEstPubliqueMemeBoutiqueFermee(): void
    {
        $this->reglage(Parametre::BOUTIQUE_ACTIVE, 0);

        $crawler = $this->client->request('GET', '/guide-des-tailles-ongles');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Mesurer ses ongles');
        self::assertSelectorNotExists('meta[name="robots"][content="noindex"]');
        self::assertSelectorExists('[data-controller="taille-ongles"][data-taille-ongles-memoriser-value="true"]');
        self::assertCount(10, $crawler->filter('.taille-ligne select'), 'Cinq doigts par main.');
        self::assertSelectorExists('[data-taille-ongles-target="resume"] [data-liste]');
        self::assertSelectorNotExists('form', 'Rien à envoyer : l\'outil ne sert qu\'à mesurer.');
        self::assertStringNotContainsString('bancaire', (string) $this->client->getResponse()->getContent());
        self::assertGreaterThan(5, $crawler->filter('.guide-page__tableau tbody tr')->count(), 'Tableau des tailles du catalogue.');

        self::assertSelectorNotExists('a[href="/press-on/sur-mesure/commencer"]', 'Pas de commande tant que la boutique est fermée.');
        self::assertSelectorNotExists('.guide-cta a[href^="/press-on"]');
        self::assertSelectorExists('.guide-cta a[href="/reservation"]');

        $graphe = $this->jsonLd($crawler);
        $types = array_column($graphe, '@type');
        self::assertSame(['Article', 'HowTo', 'FAQPage', 'BreadcrumbList'], $types);
        self::assertCount($crawler->filter('.faq-press-on__question')->count(), $graphe[2]['mainEntity'], 'Mêmes questions visibles et dans les données structurées.');
        self::assertCount($crawler->filter('#titre-etapes + ol li')->count(), $graphe[1]['step']);
        self::assertStringEndsWith('/guide-des-tailles-ongles', $graphe[3]['itemListElement'][1]['item']);
    }

    public function testBoutiqueOuverteLesBoutonsMenentALaCommande(): void
    {
        $this->reglage(Parametre::BOUTIQUE_ACTIVE, 1);

        $this->client->request('GET', '/guide-des-tailles-ongles');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.guide-cta a[href="/press-on#collection"]');
        self::assertSelectorExists('.guide-cta a[href="/press-on/devis"]');
    }

    public function testLaPageEstDansLeSitemapEtLePiedDePage(): void
    {
        $this->client->request('GET', '/sitemap.xml');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('/guide-des-tailles-ongles</loc>', (string) $this->client->getResponse()->getContent());

        $this->client->request('GET', '/llms.txt');
        self::assertStringContainsString('/guide-des-tailles-ongles', (string) $this->client->getResponse()->getContent());

        $this->client->request('GET', '/');
        self::assertSelectorExists('footer a[href="/guide-des-tailles-ongles"]');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function jsonLd(Crawler $crawler): array
    {
        $blocs = $crawler->filter('script[type="application/ld+json"]')->each(static fn (Crawler $n): mixed => json_decode($n->text(), true, 512, \JSON_THROW_ON_ERROR));
        foreach ($blocs as $bloc) {
            if (\is_array($bloc) && isset($bloc['@graph'])) {
                return $bloc['@graph'];
            }
        }
        self::fail('Aucune donnée structurée @graph.');
    }

    private function reglage(string $cle, int $valeur): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist(($em->find(Parametre::class, $cle) ?? new Parametre($cle, '0'))->setValeur((string) $valeur));
        $em->flush();
    }
}
