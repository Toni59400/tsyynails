<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\ArticleBoutique;
use App\Entity\Commande;
use App\Entity\DemandeDevis;
use App\Entity\ModelePressOn;
use App\Entity\Parametre;
use App\Entity\User;
use App\Enum\StatutCommande;
use App\Enum\StatutDevis;
use App\Enum\TypeProduitPressOn;
use App\Repository\CommandeRepository;
use App\Repository\DemandeDevisRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Field\FileFormField;
use Symfony\Component\DomCrawler\Form;

/**
 * Boutique de press-on, modèles de la collection et demandes de devis :
 * pages produits et données structurées (Google), parcours tailles → récapitulatif sans étape « Création »,
 * boutons retour, réponse de la prothésiste, commande au prix du devis, expiration et purge RGPD.
 */
final class BoutiqueModelesEtDevisTest extends WebTestCase
{
    use CreationUtilisateurTrait;

    /** PNG de 1 × 1 pixel. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->reglage(Parametre::BOUTIQUE_ACTIVE, 1);
    }

    public function testUnModeleEstUneFicheProduitPourGoogle(): void
    {
        $modele = $this->modele('French rose poudré', 4500);
        $this->modele('Brouillon', 4000, actif: false);

        $crawler = $this->client->request('GET', '/press-on');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.grille-modeles', 'French rose poudré');
        self::assertSelectorTextNotContains('.grille-modeles', 'Brouillon', 'Un modèle hors vente n\'est pas affiché.');
        $graphe = $this->jsonLd($crawler);
        self::assertSame('ItemList', $graphe[0]['@type']);
        self::assertStringEndsWith('/press-on/modeles/french-rose-poudre', $graphe[0]['itemListElement'][0]['url']);
        self::assertSame('FAQPage', $graphe[1]['@type']);
        self::assertCount($crawler->filter('.faq-press-on__question')->count(), $graphe[1]['mainEntity'], 'Mêmes questions visibles et dans les données structurées.');

        $crawler = $this->client->request('GET', '/press-on/modeles/french-rose-poudre');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'French rose poudré');
        self::assertSelectorExists('meta[property="og:type"][content="product"]');
        $produit = $this->jsonLd($crawler)[0];
        self::assertSame('Product', $produit['@type']);
        self::assertSame('PO-M'.$modele->getId(), $produit['sku']);
        self::assertSame('45.00', $produit['offers']['price']);
        self::assertSame('EUR', $produit['offers']['priceCurrency']);
        self::assertSame('https://schema.org/InStock', $produit['offers']['availability']);
        self::assertSame('https://schema.org/MerchantReturnNotPermitted', $produit['offers']['hasMerchantReturnPolicy']['returnPolicyCategory']);
        self::assertStringContainsString('/uploads/modeles/french.jpg', $produit['image'][0]);

        $this->client->request('GET', '/press-on/modeles/brouillon');
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/press-on/produits.xml');
        self::assertResponseIsSuccessful();
        $flux = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('<g:id>PO-M'.$modele->getId().'</g:id>', $flux);
        self::assertStringContainsString('<g:price>45.00 EUR</g:price>', $flux);
        self::assertStringNotContainsString('Brouillon', $flux);
        self::assertNotFalse(simplexml_load_string($flux), 'Flux XML valide.');

        $this->client->request('GET', '/sitemap.xml');
        self::assertStringContainsString('/press-on/modeles/french-rose-poudre', (string) $this->client->getResponse()->getContent());
        $this->client->request('GET', '/llms.txt');
        self::assertStringContainsString('French rose poudré', (string) $this->client->getResponse()->getContent());
    }

    public function testCommanderUnModeleSansEtapeDeCreationAvecBoutonsRetour(): void
    {
        $this->modele('French rose poudré', 4500);

        $this->client->request('GET', '/press-on/modeles/french-rose-poudre/commander');
        self::assertResponseRedirects('/press-on/tailles');
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('.produit-commande', 'French rose poudré');
        self::assertSelectorTextNotContains('.tunnel-etapes', 'Création');
        self::assertSame('/press-on/modeles/french-rose-poudre', $crawler->filter('.lien-retour')->attr('href'));

        $formulaire = $crawler->selectButton('Continuer vers le récapitulatif')->form();
        foreach ([1 => '3', 2 => '6', 3 => '5', 4 => '6', 5 => '8'] as $doigt => $taille) {
            $formulaire['tailles[g'.$doigt.']'] = $taille;
        }
        $this->client->submit($formulaire);
        self::assertResponseRedirects('/press-on/recapitulatif');

        $this->client->request('GET', '/press-on/creation');
        self::assertResponseRedirects('/press-on/recapitulatif', message: 'Pas d\'étape de création pour un modèle.');

        $crawler = $this->client->request('GET', '/press-on/recapitulatif');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[data-controller="apercu-press-on"]');
        self::assertSelectorTextContains('.recap', 'Press-on « French rose poudré »');
        self::assertSame('/press-on/tailles', $crawler->filter('.lien-retour')->attr('href'));

        $formulaire = $crawler->selectButton('Continuer vers le paiement')->form();
        $this->remplirCoordonnees($formulaire);
        $formulaire['commande_press_on[modeLivraison]'] = 'retrait_salon';
        $this->client->submit($formulaire);
        $commande = $this->derniereCommande();
        self::assertInstanceOf(Commande::class, $commande);
        self::assertSame(4500, $commande->getTotalCentimes(), 'Prix du modèle, pas celui du pack du créateur.');
        self::assertSame(TypeProduitPressOn::MODELE, $commande->getTypeProduit());
        self::assertSame('French rose poudré', $commande->getProduit()['nom'] ?? null);
        self::assertSame(3, $commande->getConfiguration()['doigts']['g1']['taille']);

        $crawler = $this->client->followRedirect();
        self::assertSame('/press-on/recapitulatif', $crawler->filter('.lien-retour')->attr('href'));
        self::assertSelectorTextNotContains('.tunnel-etapes', 'Création');
        $this->client->submit($crawler->selectButton('Simuler le paiement')->form());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.produit-commande', 'French rose poudré');

        $this->connecterAdmin();
        $this->client->request('GET', $this->url('admin_commande_detail', ['entityId' => $commande->getId()]));
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.commande-admin__colonnes', 'Modèle « French rose poudré »');
    }

    public function testUneDemandeDeDevisDevientUneCommandeAuPrixPropose(): void
    {
        $crawler = $this->client->request('GET', '/press-on/devis');
        self::assertResponseIsSuccessful();
        $formulaire = $crawler->selectButton('Envoyer ma demande')->form();
        $this->client->submit($formulaire);
        self::assertResponseStatusCodeSame(422, 'Photo et coordonnées obligatoires.');

        $demande = $this->envoyerDemande();
        self::assertSame(StatutDevis::NOUVELLE, $demande->getStatut());
        self::assertCount(1, $demande->getPhotos());
        $this->client->request('GET', '/press-on/devis/'.$demande->getJeton().'/photo/1');
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('X-Robots-Tag', 'noindex, nofollow');
        $this->client->request('GET', '/press-on/devis/'.$demande->getJeton().'/commander');
        self::assertResponseRedirects('/press-on/devis/'.$demande->getJeton(), message: 'Pas de commande avant la réponse.');

        // La prothésiste propose un prix depuis l'admin.
        $this->connecterAdmin();
        $crawler = $this->client->request('GET', $this->url('admin_demande_devis_detail', ['entityId' => $demande->getId()]));
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('img[src="/press-on/devis/'.$demande->getJeton().'/photo/1"]');
        $formulaire = $crawler->selectButton('Proposer ce prix')->form();
        $formulaire['prix'] = '52,50';
        $formulaire['message'] = 'Possible en amande moyenne, avec la french dorée.';
        $this->client->submit($formulaire);
        self::assertEmailCount(1);
        self::assertEmailHtmlBodyContains(self::getMailerMessage(), '52,50');
        $demande = $this->rechargerDemande($demande);
        self::assertSame(StatutDevis::PROPOSEE, $demande->getStatut());
        self::assertSame(5250, $demande->getPrixCentimes());

        // La cliente commande depuis le lien de l'email.
        $this->client->request('GET', '/logout');
        $crawler = $this->client->request('GET', '/press-on/devis/'.$demande->getJeton());
        self::assertSelectorTextContains('.devis-prix', '52,50');
        $this->client->click($crawler->selectLink('Commander : mes tailles')->link());
        $crawler = $this->client->followRedirect();
        self::assertSame('/press-on/devis/'.$demande->getJeton(), $crawler->filter('.lien-retour')->attr('href'));
        $formulaire = $crawler->selectButton('Continuer vers le récapitulatif')->form();
        foreach ([1 => '2', 2 => '5', 3 => '4', 4 => '5', 5 => '7'] as $doigt => $taille) {
            $formulaire['tailles[g'.$doigt.']'] = $taille;
        }
        $this->client->submit($formulaire);
        $crawler = $this->client->followRedirect();
        $formulaire = $crawler->selectButton('Continuer vers le paiement')->form();
        $this->remplirCoordonnees($formulaire);
        $formulaire['commande_press_on[modeLivraison]'] = 'retrait_salon';
        $formulaire['commande_press_on[padsSupplementaires]'] = '1';
        $this->client->submit($formulaire);
        $commande = $this->derniereCommande();
        self::assertInstanceOf(Commande::class, $commande);
        self::assertSame(5250 + $this->article(ArticleBoutique::PADS)->getPrixCentimes(), $commande->getTotalCentimes());
        self::assertSame(TypeProduitPressOn::DEVIS, $commande->getTypeProduit());

        $crawler = $this->client->followRedirect();
        $this->client->submit($crawler->selectButton('Simuler le paiement')->form());
        self::assertSame(StatutCommande::PAYEE, $this->derniereCommande()?->getStatut());
        self::assertSame(StatutDevis::COMMANDEE, $this->rechargerDemande($demande)->getStatut());
    }

    public function testRefusPuisExpirationEtPurgeDesDemandes(): void
    {
        $refusee = $this->envoyerDemande();
        $this->connecterAdmin();
        $crawler = $this->client->request('GET', $this->url('admin_demande_devis_detail', ['entityId' => $refusee->getId()]));
        $formulaire = $crawler->selectButton('Refuser (le message ci-dessus est envoyé)')->form();
        $formulaire['message'] = 'Ce motif 3D ne tient pas sur un press-on, désolée !';
        $this->client->submit($formulaire);
        self::assertEmailCount(1);
        self::assertSame(StatutDevis::REFUSEE, $this->rechargerDemande($refusee)->getStatut());

        // Proposition de plus de 30 jours : expirée par la tâche horaire, plus commandable.
        $ancienne = new DemandeDevis(null, 'Inès', 'Durand', 'ines@example.com', null, 'Comme sur la photo', new \DateTimeImmutable('-40 days'));
        $ancienne->proposer(4000, null, new \DateTimeImmutable('-31 days'));
        // Demande de plus de 6 mois jamais commandée : supprimée avec ses photos.
        $oubliee = new DemandeDevis(null, 'Zoé', 'Petit', 'zoe@example.com', null, 'Des ongles chromés', new \DateTimeImmutable('-7 months'));
        $oubliee->ajouterPhoto('1-test.png');
        $this->em()->persist($ancienne);
        $this->em()->persist($oubliee);
        $this->em()->flush();
        $dossier = static::getContainer()->getParameter('kernel.project_dir').'/var/devis/test/'.$oubliee->getJeton();
        mkdir($dossier, 0o777, true);
        file_put_contents($dossier.'/1-test.png', (string) base64_decode(self::PNG, true));

        $console = new Application(self::$kernel);
        (new CommandTester($console->find('app:commandes:actualiser')))->execute([]);
        self::assertSame(StatutDevis::EXPIREE, $this->rechargerDemande($ancienne)->getStatut());
        $this->client->request('GET', '/press-on/devis/'.$ancienne->getJeton().'/commander');
        self::assertResponseRedirects('/press-on/devis/'.$ancienne->getJeton());

        (new CommandTester($console->find('app:rgpd:purger')))->execute([]);
        $this->em()->clear();
        self::assertNull(static::getContainer()->get(DemandeDevisRepository::class)->find($oubliee->getId()));
        self::assertDirectoryDoesNotExist($dossier);
        self::assertNotNull(static::getContainer()->get(DemandeDevisRepository::class)->find($refusee->getId()), 'Demande récente gardée.');
    }

    public function testEcransAdminDesModelesEtDesDevis(): void
    {
        $this->modele('Chrome doré', 4900);
        $this->connecterAdmin();
        foreach (['admin_modele_press_on_index', 'admin_modele_press_on_new', 'admin_demande_devis_index'] as $route) {
            $this->client->request('GET', $this->url($route, []));
            self::assertResponseIsSuccessful($route);
        }
        self::assertSelectorTextContains('.main-sidebar, nav, body', 'Demandes de devis');
    }

    private function envoyerDemande(): DemandeDevis
    {
        $crawler = $this->client->request('GET', '/press-on/devis');
        $formulaire = $crawler->selectButton('Envoyer ma demande')->form();
        $image = sys_get_temp_dir().'/inspiration-'.bin2hex(random_bytes(4)).'.png';
        file_put_contents($image, (string) base64_decode(self::PNG, true));
        $photos = $formulaire['demande_devis[photos]'];
        self::assertIsArray($photos);
        self::assertInstanceOf(FileFormField::class, $photos[0]);
        $photos[0]->upload($image);
        $formulaire['demande_devis[description]'] = 'Une french dorée comme sur la photo, en amande.';
        $formulaire['demande_devis[prenom]'] = 'Léa';
        $formulaire['demande_devis[nom]'] = 'Martin';
        $formulaire['demande_devis[email]'] = 'lea.martin@example.com';
        $this->client->submit($formulaire);

        $demande = static::getContainer()->get(DemandeDevisRepository::class)->findOneBy([], ['id' => 'DESC']);
        self::assertInstanceOf(DemandeDevis::class, $demande);
        self::assertResponseRedirects('/press-on/devis/'.$demande->getJeton());
        self::assertEmailCount(2, message: 'Accusé de réception à la cliente et alerte à la prothésiste.');
        $this->client->followRedirect();
        self::assertSelectorTextContains('h1', 'Demande bien reçue');

        return $demande;
    }

    private function modele(string $nom, int $prix, bool $actif = true): ModelePressOn
    {
        $modele = (new ModelePressOn())
            ->setNom($nom)
            ->setSlug(strtolower(str_replace([' ', 'é'], ['-', 'e'], $nom)))
            ->setAccroche('Une french délicate pour tous les jours.')
            ->setPrixCentimes($prix)
            ->setForme('Amande')
            ->setCouleurs('Rose poudré, Blanc')
            ->setPhoto('french.jpg')
            ->setActif($actif);
        $this->em()->persist($modele);
        $this->em()->flush();

        return $modele;
    }

    /**
     * Données structurées de la page : le @graph du premier bloc JSON-LD propre à la page.
     *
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

    private function reglage(string $cle, int $valeur): void
    {
        $this->em()->persist(($this->em()->find(Parametre::class, $cle) ?? new Parametre($cle, '0'))->setValeur((string) $valeur));
        $this->em()->flush();
    }

    private function connecterAdmin(): void
    {
        $this->client->loginUser($this->creerUtilisateur('admin-devis-'.bin2hex(random_bytes(3)).'@example.com', [User::ROLE_ADMIN], totpActive: true));
    }

    /**
     * @param array<string, mixed> $parametres
     */
    private function url(string $route, array $parametres): string
    {
        return static::getContainer()->get('router')->generate($route, $parametres);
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

    private function rechargerDemande(DemandeDevis $demande): DemandeDevis
    {
        $this->em()->clear();
        $rechargee = $this->em()->find(DemandeDevis::class, $demande->getId());
        self::assertNotNull($rechargee);

        return $rechargee;
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }
}
