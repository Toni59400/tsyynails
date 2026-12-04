<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Evenement;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Encart « Prochain événement » de l'accueil, géré dans l'admin comme les congés.
 */
final class EvenementsTest extends WebTestCase
{
    use CreationUtilisateurTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        (new CommandTester((new Application(self::$kernel))->find('app:demo:charger')))->execute(['--purger' => true]);
    }

    public function testSansEvenementLEncartNApparaitPas(): void
    {
        $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.evenement');
    }

    public function testLeProchainEvenementEstAnnonceEtDeclareAGoogle(): void
    {
        $demain = new \DateTimeImmutable('tomorrow');
        $this->ajouter((new Evenement('Marché de Noël', 'Place des Héros', 'Arras', $demain->setTime(10, 0), $demain->setTime(18, 0)))->setDescription('Cartes cadeaux et nail art.'));
        $this->ajouter(new Evenement('Salon beauté', 'Salle des fêtes', 'Lens', $demain->modify('+10 days')->setTime(9, 0), $demain->modify('+11 days')->setTime(18, 0)));
        $this->ajouter(new Evenement('Marché passé', 'Place', 'Arras', $demain->modify('-10 days'), $demain->modify('-9 days')));
        $this->ajouter((new Evenement('Masqué', 'Place', 'Arras', $demain, $demain->modify('+1 hour')))->setPublie(false));

        $crawler = $this->client->request('GET', '/');

        self::assertSelectorTextContains('.evenement__nom', 'Marché de Noël');
        self::assertSelectorTextContains('.evenement__infos', '10h – 18h');
        self::assertSelectorTextContains('.evenement__infos', 'Place des Héros, Arras');
        self::assertSelectorTextContains('.evenement__suivants', 'Salon beauté (Lens)');
        self::assertSelectorTextNotContains('.evenement', 'Marché passé');
        self::assertSelectorTextNotContains('.evenement', 'Masqué');

        $ld = json_decode((string) $crawler->filter('script[type="application/ld+json"]')->last()->text(), true);
        self::assertIsArray($ld);
        self::assertCount(2, $ld['@graph']);
        self::assertSame('Event', $ld['@graph'][0]['@type']);
        self::assertSame('Arras', $ld['@graph'][0]['location']['address']['addressLocality']);
        self::assertStringStartsWith($demain->format('Y-m-d').'T10:00:00', $ld['@graph'][0]['startDate']);

        $this->client->request('GET', '/llms.txt');
        self::assertStringContainsString('Marché de Noël, Place des Héros, Arras', (string) $this->client->getResponse()->getContent());
    }

    public function testLAdminCreeUnEvenement(): void
    {
        $this->client->loginUser($this->creerUtilisateur('admin@example.com', [User::ROLE_ADMIN], totpActive: true));

        $crawler = $this->client->request('GET', '/admin/evenement/new');
        self::assertResponseIsSuccessful();
        $formulaire = $crawler->filter('form[name="Evenement"]')->form();
        $formulaire['Evenement[nom]'] = 'Marché de Noël';
        $formulaire['Evenement[lieu]'] = 'Place du marché';
        $formulaire['Evenement[ville]'] = 'Châtellerault';
        $this->client->submit($formulaire);

        self::assertResponseRedirects();
        $evenement = static::getContainer()->get(EntityManagerInterface::class)->getRepository(Evenement::class)->findOneBy(['nom' => 'Marché de Noël']);
        self::assertInstanceOf(Evenement::class, $evenement);
        self::assertTrue($evenement->isPublie());
    }

    private function ajouter(Evenement $evenement): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist($evenement);
        $em->flush();
    }
}
