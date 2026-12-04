<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\CarteCadeau;
use App\Entity\Prestation;
use App\Entity\Reservation;
use App\Entity\User;
use App\Enum\StatutReservation;
use App\Repository\CarteCadeauRepository;
use App\Repository\ClientRepository;
use App\Repository\PrestationRepository;
use App\Repository\ReservationRepository;
use App\Service\CarteCadeau\CartesCadeaux;
use App\Service\Reservation\ReservationWorkflow;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;

/**
 * Cartes cadeaux : génération, impression, activation à la vente, utilisation en ligne et au salon, solde.
 */
final class CartesCadeauxTest extends WebTestCase
{
    use CreationUtilisateurTrait;

    private const SEMI = 'Semi-permanent mains';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        (new CommandTester((new Application(self::$kernel))->find('app:demo:charger')))->execute(['--purger' => true]);
    }

    public function testLAdminGenereUnLotDeCodesUniquesEtLImprime(): void
    {
        $this->client->loginUser($this->creerUtilisateur('admin@example.com', [User::ROLE_ADMIN], totpActive: true));

        $crawler = $this->client->request('GET', '/admin/carte-cadeau/generer');
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->selectButton('Générer et imprimer')->form(), ['nombre' => 10, 'montant' => 30, 'lot' => 'Marché de Noël 2026']);
        self::assertResponseRedirects();
        $crawler = $this->client->followRedirect();

        $cartes = static::getContainer()->get(CarteCadeauRepository::class)->findParLot('Marché de Noël 2026');
        self::assertCount(10, $cartes);
        $codes = array_map(static fn (CarteCadeau $c): string => $c->getCode(), $cartes);
        self::assertCount(10, array_unique($codes));
        foreach ($codes as $code) {
            self::assertMatchesRegularExpression('/^['.CarteCadeau::ALPHABET.']{12}$/', $code);
        }
        self::assertSame('generee', $cartes[0]->statut(new \DateTimeImmutable()), 'Non activée : ne vaut rien avant la vente.');

        self::assertCount(10, $crawler->filter('.carte'));
        self::assertCount(2, $crawler->filter('.planche'), '8 cartes par feuille.');
        self::assertSelectorTextContains('.carte__montant', '30');
        self::assertSelectorExists('.carte__qr[src^="data:image/svg+xml"]');
        self::assertStringContainsString($cartes[0]->getCodeAffiche(), (string) $crawler->filter('.carte__code')->first()->text());
    }

    public function testUneCarteSActiveALaVenteDepuisSonQrCode(): void
    {
        $carte = $this->carte(3000, activer: false);

        $this->client->request('GET', '/carte-cadeau/'.$carte->getCode());
        self::assertSelectorTextContains('.carte-cadeau-etat', 'pas encore activée');
        self::assertSelectorNotExists('.carte-cadeau-admin');

        $this->client->loginUser($this->creerUtilisateur('admin@example.com', [User::ROLE_ADMIN], totpActive: true));
        $crawler = $this->client->request('GET', '/carte-cadeau/'.$carte->getCode());
        $this->client->submit($crawler->selectButton('Activer : carte vendue')->form());
        $this->client->followRedirect();

        self::assertSelectorTextContains('.carte-cadeau-etat', 'Solde disponible : 30');
        $carte = $this->recharger($carte);
        self::assertNotNull($carte->getVendueLe());
        self::assertEquals($carte->getVendueLe()->modify('+1 year'), $carte->getExpireLe());
    }

    public function testUneCarteNonActiveeEstRefuseeDansLeTunnel(): void
    {
        $carte = $this->carte(3000, activer: false);

        $crawler = $this->pageCoordonnees();
        $this->client->submit($this->formulaire($crawler, $carte->getCodeAffiche()));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.champ--erreur', 'pas encore activée');
        self::assertSame(0, static::getContainer()->get(ReservationRepository::class)->count(['carteCadeau' => $carte]));
    }

    public function testLaCarteRegleUnRendezVousSansAcompteEtGardeSonSolde(): void
    {
        $carte = $this->carte(5000);

        $crawler = $this->pageCoordonnees();
        // Saisie souple : minuscules et espaces acceptés.
        $this->client->submit($this->formulaire($crawler, strtolower(str_replace('-', ' ', $carte->getCodeAffiche()))));
        self::assertResponseRedirects();

        $reservation = $this->derniereReservation();
        self::assertSame(StatutReservation::EN_ATTENTE, $reservation->getStatut(), 'Pas d\'empreinte à attendre.');
        self::assertSame(0, $reservation->getAcompteCentimes());
        self::assertSame(3000, $reservation->getCarteCadeauCentimes(), 'Plafonné au prix du rendez-vous.');
        self::assertSame(0, $reservation->getResteAPayerCentimes());
        self::assertSame(2000, $this->solde($carte), 'Le solde reste sur la carte.');

        // Rendez-vous annulé : le montant revient sur la carte.
        $this->workflow()->annuler($reservation, 'test');
        self::assertSame(5000, $this->solde($carte));
    }

    public function testUneCarteEpuiseeOuExpireeEstRefusee(): void
    {
        $carte = $this->carte(2000);
        $this->client->submit($this->formulaire($this->pageCoordonnees(), $carte->getCode()));
        self::assertSame(0, $this->solde($carte));

        $this->client->submit($this->formulaire($this->pageCoordonnees(), $carte->getCode()));
        self::assertSelectorTextContains('.champ--erreur', 'entièrement utilisée');

        $ancienne = new CarteCadeau(CarteCadeau::genererCode(), 3000, 'Ancien lot', new \DateTimeImmutable('-2 years'));
        $ancienne->activer(new \DateTimeImmutable('-13 months'));
        $this->em()->persist($ancienne);
        $this->em()->flush();
        $this->client->submit($this->formulaire($this->pageCoordonnees(), $ancienne->getCode()));
        self::assertSelectorTextContains('.champ--erreur', 'a expiré');
    }

    public function testLaProthesisteDeduitUneCarteAuSalon(): void
    {
        $carte = $this->carte(1000);
        $cliente = static::getContainer()->get(ClientRepository::class)->findOneBy(['prenom' => 'Emma']);
        self::assertNotNull($cliente);
        $reservation = new Reservation($cliente, $this->prestation(), new \DateTimeImmutable('+3 days 10:00'), 0);
        $reservation->changerStatut(StatutReservation::EN_ATTENTE, new \DateTimeImmutable());
        $reservation->changerStatut(StatutReservation::CONFIRMEE, new \DateTimeImmutable());
        $this->em()->persist($reservation);
        $this->em()->flush();

        $this->client->loginUser($this->creerUtilisateur('admin@example.com', [User::ROLE_ADMIN], totpActive: true));
        $crawler = $this->client->request('GET', '/admin/reservation/'.$reservation->getId());
        $this->client->submit($crawler->selectButton('Déduire la carte cadeau')->form(), ['code' => $carte->getCodeAffiche()]);
        $this->client->followRedirect();

        self::assertSelectorTextContains('.alert-success', 'déduits du reste à payer');
        $reservation = static::getContainer()->get(ReservationRepository::class)->find($reservation->getId());
        self::assertInstanceOf(Reservation::class, $reservation);
        self::assertSame(1000, $reservation->getCarteCadeauCentimes());
        self::assertSame(2000, $reservation->getResteAPayerCentimes(), '30 € − 10 € de carte cadeau.');
    }

    private function carte(int $montant, bool $activer = true): CarteCadeau
    {
        $carte = static::getContainer()->get(CartesCadeaux::class)->generer(1, $montant, 'Test', 'test')[0];
        if ($activer) {
            static::getContainer()->get(CartesCadeaux::class)->activer($carte, 'test');
        }

        return $carte;
    }

    private function pageCoordonnees(): Crawler
    {
        $crawler = $this->client->request('GET', '/reservation/'.$this->prestation()->getId());

        return $this->client->click($crawler->filter('a.creneau')->first()->link());
    }

    private function formulaire(Crawler $crawler, string $code): \Symfony\Component\DomCrawler\Form
    {
        $formulaire = $crawler->filter('form[name="coordonnees"]')->form();
        $formulaire['coordonnees[prenom]'] = 'Zoé';
        $formulaire['coordonnees[nom]'] = 'Test';
        $formulaire['coordonnees[telephone]'] = '06 39 98 44 44';
        $formulaire['coordonnees[email]'] = 'zoe.cadeau@example.com';
        $formulaire['coordonnees[codeCarteCadeau]'] = $code;
        $conditions = $formulaire['coordonnees[accepteConditions]'];
        self::assertInstanceOf(ChoiceFormField::class, $conditions);
        $conditions->tick();

        return $formulaire;
    }

    private function solde(CarteCadeau $carte): int
    {
        return static::getContainer()->get(CarteCadeauRepository::class)->solde($this->recharger($carte));
    }

    private function recharger(CarteCadeau $carte): CarteCadeau
    {
        $recharge = static::getContainer()->get(CarteCadeauRepository::class)->find($carte->getId());
        self::assertInstanceOf(CarteCadeau::class, $recharge);

        return $recharge;
    }

    private function derniereReservation(): Reservation
    {
        $reservation = static::getContainer()->get(ReservationRepository::class)->findOneBy([], ['id' => 'DESC']);
        self::assertInstanceOf(Reservation::class, $reservation);

        return $reservation;
    }

    private function prestation(): Prestation
    {
        $prestation = static::getContainer()->get(PrestationRepository::class)->findOneBy(['nom' => self::SEMI]);
        self::assertInstanceOf(Prestation::class, $prestation);

        return $prestation;
    }

    private function workflow(): ReservationWorkflow
    {
        return static::getContainer()->get(ReservationWorkflow::class);
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }
}
