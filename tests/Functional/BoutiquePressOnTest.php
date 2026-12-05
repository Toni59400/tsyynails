<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\ArticleBoutique;
use App\Entity\Client;
use App\Entity\Commande;
use App\Entity\OptionPressOn;
use App\Entity\Parametre;
use App\Entity\User;
use App\Enum\MotifMouvementPoints;
use App\Enum\StatutCommande;
use App\Enum\TypeOptionPressOn;
use App\Repository\CommandeRepository;
use App\Repository\MouvementPointsRepository;
use App\Repository\OptionPressOnRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Form;

/**
 * Boutique de press-on : tunnel complet (tailles → création → récapitulatif → paiement simulé),
 * prix recalculé par le serveur, point relais, traitement de la commande dans l'admin, webhook Sendcloud.
 * Catalogue de départ : données insérées par la migration ; transporteur et paiement simulés (aucune clé en test).
 */
final class BoutiquePressOnTest extends WebTestCase
{
    use CreationUtilisateurTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testLaBoutiqueFermeeEstInvisible(): void
    {
        $this->reglage(Parametre::BOUTIQUE_ACTIVE, 0);

        $this->client->request('GET', '/press-on');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/conditions-de-vente');
        self::assertResponseStatusCodeSame(404);

        $crawler = $this->client->request('GET', '/');
        self::assertCount(0, $crawler->filter('nav a[href="/press-on"]'), 'Pas de lien dans le menu.');
        $this->client->request('GET', '/confidentialite');
        self::assertSelectorTextNotContains('main', 'Sendcloud', 'La politique de confidentialité n\'annonce pas la boutique avant son ouverture.');
    }

    public function testUneClienteCommandeAvecRetraitAuSalon(): void
    {
        $this->ouvrir();
        $crawler = $this->client->request('GET', '/');
        self::assertCount(1, $crawler->filter('nav a[href="/press-on"]'));

        $this->client->request('GET', '/press-on');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Press-on');
        $crawler = $this->client->clickLink('Sur mesure');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'sur mesure');
        $this->client->click($crawler->selectLink('Créer mes press-on')->link());
        self::assertResponseRedirects('/press-on/tailles');

        $this->choisirTailles();
        $this->creer();

        $crawler = $this->client->getCrawler();
        self::assertSelectorExists('[data-controller="apercu-press-on"]');
        $formulaire = $crawler->selectButton('Continuer vers le paiement')->form();
        $this->remplirCoordonnees($formulaire);
        $formulaire['commande_press_on[modeLivraison]'] = 'retrait_salon';
        $formulaire['commande_press_on[padsSupplementaires]'] = '2';
        $this->client->submit($formulaire);

        $commande = $this->derniereCommande();
        self::assertResponseRedirects('/press-on/commande/'.$commande->getJetonSuivi().'/paiement');
        self::assertSame(StatutCommande::PAIEMENT_EN_COURS, $commande->getStatut());
        $pack = $this->article(ArticleBoutique::PACK)->getPrixCentimes();
        $pads = $this->article(ArticleBoutique::PADS)->getPrixCentimes();
        self::assertSame($pack + 2 * $pads, $commande->getTotalCentimes(), 'Prix recalculé par le serveur ; retrait au salon gratuit.');
        self::assertSame('+33639981111', $commande->getTelephone());
        self::assertCount(10, $commande->getConfiguration()['doigts']);
        self::assertSame($commande->getConfiguration()['doigts']['g2']['taille'], $commande->getConfiguration()['doigts']['d2']['taille'], 'Mêmes mains : la droite reprend les tailles de la gauche.');

        $crawler = $this->client->followRedirect();
        $this->client->submit($crawler->selectButton('Simuler le paiement')->form());
        self::assertResponseRedirects('/press-on/commande/'.$commande->getJetonSuivi().'?redirect_status=succeeded');
        self::assertEmailCount(2, message: 'Confirmation à la cliente et alerte à la prothésiste.');
        $this->client->followRedirect();
        self::assertSelectorTextContains('h1', 'Commande confirmée');
        self::assertSame(StatutCommande::PAYEE, $this->recharger($commande)->getStatut());

        // La prothésiste prépare le kit, puis le remet à la cliente.
        $this->connecterAdmin();
        $crawler = $this->client->request('GET', $this->detailAdmin($commande));
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.commande-admin__ongles', 'Annulaire');
        $this->client->submit($crawler->selectButton('Prête à retirer au salon')->form());
        self::assertEmailCount(1);
        self::assertSame(StatutCommande::PRETE, $this->recharger($commande)->getStatut());

        $crawler = $this->client->request('GET', $this->detailAdmin($commande));
        $this->client->submit($crawler->selectButton('Remise à la cliente')->form());
        self::assertSame(StatutCommande::LIVREE, $this->recharger($commande)->getStatut());
    }

    public function testLivraisonEnPointRelaisEtExpeditionDepuisLAdmin(): void
    {
        $this->ouvrir();
        $this->article(ArticleBoutique::LIVRAISON_RELAIS)->setCodeTransport('mondial_relay:standard/simulation');
        $this->em()->flush();

        $this->choisirTailles();
        $this->creer();
        $crawler = $this->client->getCrawler();

        // Recherche faite par le serveur ; le point choisi doit venir de cette recherche.
        $this->client->request('GET', '/press-on/points-relais?code_postal=62000&ville=Arras');
        self::assertResponseIsSuccessful();
        $points = json_decode((string) $this->client->getResponse()->getContent(), true)['points'];
        self::assertCount(2, $points);

        $formulaire = $crawler->selectButton('Continuer vers le paiement')->form();
        $this->remplirCoordonnees($formulaire);
        $formulaire['commande_press_on[modeLivraison]'] = 'point_relais';
        $formulaire['commande_press_on[pointRelaisId]'] = '9999';
        $this->client->submit($formulaire);
        self::assertResponseRedirects('/press-on/recapitulatif');
        $refusee = $this->derniereCommande();
        self::assertNull($refusee, 'Point relais inventé : refusé.');

        $formulaire['commande_press_on[pointRelaisId]'] = (string) $points[0]['id'];
        $this->client->submit($formulaire);
        $commande = $this->derniereCommande();
        self::assertInstanceOf(Commande::class, $commande);
        self::assertSame($points[0]['id'], $commande->getPointRelaisId());
        self::assertStringContainsString('Relais simulé', $commande->getAdresseLivraison());
        self::assertNull($commande->getAdresseLigne1(), 'Aucune adresse personnelle pour une livraison en relais.');
        self::assertSame(
            $this->article(ArticleBoutique::PACK)->getPrixCentimes() + $this->article(ArticleBoutique::LIVRAISON_RELAIS)->getPrixCentimes(),
            $commande->getTotalCentimes(),
        );

        $crawler = $this->client->followRedirect();
        $this->client->submit($crawler->selectButton('Simuler le paiement')->form());

        // Expédition : étiquette créée, cliente prévenue avec le lien de suivi.
        $this->connecterAdmin();
        $crawler = $this->client->request('GET', $this->detailAdmin($commande));
        $this->client->submit($crawler->selectButton('Créer l\'étiquette et expédier')->form());
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertNotNull($email);
        self::assertEmailHtmlBodyContains($email, 'Suivre mon colis');
        $commande = $this->recharger($commande);
        self::assertSame(StatutCommande::EXPEDIEE, $commande->getStatut());
        self::assertStringStartsWith('SIM', (string) $commande->getNumeroSuivi());

        $this->client->request('GET', $this->urlAdmin('admin_commande_etiquette', ['entityId' => $commande->getId(), 'format' => 'A6']));
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');

        // Page de suivi de la cliente : lien vers le transporteur.
        $this->client->request('GET', '/press-on/commande/'.$commande->getJetonSuivi());
        self::assertSelectorTextContains('h1', 'en route');
        self::assertSelectorExists('a[href="'.$commande->getUrlSuivi().'"]');
    }

    public function testUneClienteConnecteeGagneDesPointsEtRetrouveSaCommande(): void
    {
        $this->ouvrir();
        $cliente = (new Client('Léa', 'Martin', '+33639981111'))->setEmail('lea.martin@example.com');
        $user = $this->creerUtilisateur('lea.martin@example.com', [User::ROLE_CLIENT]);
        $user->verifierEmail(new \DateTimeImmutable());
        $cliente->setUser($user);
        $this->em()->persist($cliente);
        $this->em()->flush();
        $this->client->loginUser($user);

        $commande = $this->commandePayee();
        self::assertSame($cliente->getId(), $commande->getClient()?->getId());

        $this->client->request('GET', '/compte/commandes');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', $commande->getReference());

        // Points crédités quand le kit est prêt (ou expédié), une seule fois.
        $this->connecterAdmin();
        $crawler = $this->client->request('GET', $this->detailAdmin($commande));
        $this->client->submit($crawler->selectButton('Prête à retirer au salon')->form());

        $mouvements = static::getContainer()->get(MouvementPointsRepository::class)->findBy(['motif' => MotifMouvementPoints::ACHAT]);
        self::assertCount(1, $mouvements);
        self::assertSame($commande->getId(), $mouvements[0]->getCommande()?->getId());
        self::assertGreaterThan(0, $mouvements[0]->getDelta());
    }

    public function testUneCommandePayeeAnnuleeEstRemboursee(): void
    {
        $this->ouvrir();
        $commande = $this->commandePayee();

        $this->connecterAdmin();
        $crawler = $this->client->request('GET', $this->detailAdmin($commande));
        $this->client->submit($crawler->selectButton('Annuler et rembourser')->form());

        self::assertSame(StatutCommande::REMBOURSEE, $this->recharger($commande)->getStatut());
        self::assertEmailCount(1);
    }

    public function testLaCreationEstRevalideeParLeServeur(): void
    {
        $this->ouvrir();
        $this->choisirTailles();

        $crawler = $this->client->getCrawler();
        $formulaire = $crawler->selectButton('Voir le récapitulatif')->form();
        $ongles = $this->configuration();
        $ongles['g1']['couleur'] = $this->option(TypeOptionPressOn::FORME)->getId();
        $formulaire['configuration'] = (string) json_encode(['ongles' => $ongles, 'peau' => '2']);
        $this->client->submit($formulaire);

        self::assertResponseStatusCodeSame(422, 'Une forme envoyée à la place d\'une couleur est refusée.');
        self::assertSelectorExists('.alerte--erreur');
    }

    public function testLesEcransDeLaBoutiqueSOuvrentDansLAdmin(): void
    {
        $this->connecterAdmin();
        foreach (['admin_option_press_on_index', 'admin_option_press_on_new', 'admin_taille_press_on_index', 'admin_article_boutique_index', 'admin_commande_index', 'admin_reglages_sendcloud'] as $route) {
            $this->client->request('GET', $this->urlAdmin($route, []));
            self::assertResponseIsSuccessful($route);
        }
        $option = $this->option(TypeOptionPressOn::MOTIF);
        $this->client->request('GET', $this->urlAdmin('admin_option_press_on_edit', ['entityId' => $option->getId()]));
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('input[type="file"]');
    }

    public function testLeWebhookSendcloudExigeUneSignatureValide(): void
    {
        $corps = (string) json_encode(['action' => 'parcel_status_changed', 'parcel' => ['id' => 123456789]]);

        $this->client->request('POST', '/sendcloud/webhook', server: ['HTTP_SENDCLOUD_SIGNATURE' => 'fausse'], content: $corps);
        self::assertResponseStatusCodeSame(400);

        $this->client->request('POST', '/sendcloud/webhook', server: ['HTTP_SENDCLOUD_SIGNATURE' => hash_hmac('sha256', $corps, 'cle-webhook-de-test')], content: $corps);
        self::assertResponseIsSuccessful();
        self::assertSame('Ignoré.', $this->client->getResponse()->getContent(), 'Colis inconnu : accepté sans effet.');
    }

    public function testLaPurgeAnonymiseLesCommandesLivreesDepuisTroisAns(): void
    {
        $this->ouvrir();
        $commande = $this->commandePayee();
        $commande->marquerLivree(new \DateTimeImmutable('-3 years -1 day'));
        $this->em()->flush();

        $testeur = new CommandTester((new Application(self::$kernel))->find('app:rgpd:purger'));
        $testeur->execute([]);

        $commande = $this->recharger($commande);
        self::assertNotNull($commande->getAnonymiseeLe());
        self::assertNull($commande->getEmail());
        self::assertNull($commande->getTelephone());
        self::assertGreaterThan(0, $commande->getTotalCentimes(), 'Les montants restent pour la comptabilité.');
    }

    // --- Outils ---------------------------------------------------------------------------------

    private function ouvrir(): void
    {
        $this->reglage(Parametre::BOUTIQUE_ACTIVE, 1);
    }

    private function reglage(string $cle, int $valeur): void
    {
        $this->em()->persist(($this->em()->find(Parametre::class, $cle) ?? new Parametre($cle, '0'))->setValeur((string) $valeur));
        $this->em()->flush();
    }

    private function choisirTailles(): void
    {
        $crawler = $this->client->request('GET', '/press-on/tailles');
        self::assertResponseIsSuccessful();
        $formulaire = $crawler->selectButton('Continuer vers la création')->form();
        foreach ([1 => '3', 2 => '6', 3 => '5', 4 => '6', 5 => '8'] as $doigt => $taille) {
            $formulaire['tailles[g'.$doigt.']'] = $taille;
        }
        $this->client->submit($formulaire);
        self::assertResponseRedirects('/press-on/creation');
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
    }

    private function creer(): void
    {
        $formulaire = $this->client->getCrawler()->selectButton('Voir le récapitulatif')->form();
        $formulaire['configuration'] = (string) json_encode(['ongles' => $this->configuration(), 'peau' => '3']);
        $this->client->submit($formulaire);
        self::assertResponseRedirects('/press-on/recapitulatif');
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
    }

    /**
     * Même création sur les 10 ongles, avec un nail art sur l'annulaire.
     *
     * @return array<string, array<string, int|null>>
     */
    private function configuration(): array
    {
        $ongle = [
            'forme' => $this->option(TypeOptionPressOn::FORME)->getId(),
            'longueur' => $this->option(TypeOptionPressOn::LONGUEUR)->getId(),
            'couleur' => $this->option(TypeOptionPressOn::COULEUR)->getId(),
            'nailArt' => $this->option(TypeOptionPressOn::NAIL_ART)->getId(),
            'couleur2' => null,
            'motif' => null,
            'finition' => $this->option(TypeOptionPressOn::FINITION)->getId(),
        ];
        $ongles = [];
        foreach (['g1', 'g2', 'g3', 'g4', 'g5', 'd1', 'd2', 'd3', 'd4', 'd5'] as $doigt) {
            $ongles[$doigt] = $ongle;
        }
        $ongles['g4']['nailArt'] = $this->option(TypeOptionPressOn::NAIL_ART, 'french')->getId();
        $ongles['g4']['couleur2'] = $ongle['couleur'];

        return $ongles;
    }

    private function remplirCoordonnees(Form $formulaire): void
    {
        $formulaire['commande_press_on[prenom]'] = 'Léa';
        $formulaire['commande_press_on[nom]'] = 'Martin';
        $formulaire['commande_press_on[telephone]'] = '06 39 98 11 11';
        $formulaire['commande_press_on[email]'] = 'lea.martin@example.com';
        foreach (['accepteSurMesure', 'accepteConditions'] as $case) {
            $champ = $formulaire['commande_press_on['.$case.']'];
            self::assertInstanceOf(ChoiceFormField::class, $champ);
            $champ->tick();
        }
    }

    private function commandePayee(): Commande
    {
        $this->choisirTailles();
        $this->creer();
        $formulaire = $this->client->getCrawler()->selectButton('Continuer vers le paiement')->form();
        $this->remplirCoordonnees($formulaire);
        $formulaire['commande_press_on[modeLivraison]'] = 'retrait_salon';
        $this->client->submit($formulaire);
        $crawler = $this->client->followRedirect();
        $this->client->submit($crawler->selectButton('Simuler le paiement')->form());
        $commande = $this->derniereCommande();
        self::assertNotNull($commande);
        self::assertSame(StatutCommande::PAYEE, $commande->getStatut());

        return $commande;
    }

    private function connecterAdmin(): void
    {
        $this->client->loginUser($this->creerUtilisateur('admin-boutique@example.com', [User::ROLE_ADMIN], totpActive: true));
    }

    private function detailAdmin(Commande $commande): string
    {
        return $this->urlAdmin('admin_commande_detail', ['entityId' => $commande->getId()]);
    }

    /**
     * @param array<string, mixed> $parametres
     */
    private function urlAdmin(string $route, array $parametres): string
    {
        return static::getContainer()->get('router')->generate($route, $parametres);
    }

    private function option(TypeOptionPressOn $type, ?string $code = null): OptionPressOn
    {
        $options = array_values(array_filter(
            static::getContainer()->get(OptionPressOnRepository::class)->findActives(),
            static fn (OptionPressOn $o): bool => $o->getType() === $type && (null === $code || $o->getCode() === $code),
        ));
        self::assertNotEmpty($options, 'Catalogue de départ (migration) manquant pour : '.$type->value);

        return $options[0];
    }

    private function article(string $code): ArticleBoutique
    {
        $article = $this->em()->getRepository(ArticleBoutique::class)->findOneBy(['code' => $code]);
        self::assertNotNull($article);

        return $article;
    }

    private function derniereCommande(): ?Commande
    {
        $this->em()->clear();

        return static::getContainer()->get(CommandeRepository::class)->findOneBy([], ['id' => 'DESC']);
    }

    private function recharger(Commande $commande): Commande
    {
        $this->em()->clear();
        $rechargee = $this->em()->find(Commande::class, $commande->getId());
        self::assertNotNull($rechargee);

        return $rechargee;
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }
}
