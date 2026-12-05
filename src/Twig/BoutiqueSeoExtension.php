<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\ModelePressOn;
use App\Entity\Parametre;
use App\Enum\ModeLivraison;
use App\Repository\ParametreRepository;
use App\Service\Boutique\TarificationBoutique;
use Symfony\Component\Asset\Packages;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * Données structurées de la boutique de press-on : Product + Offer complets (prix, livraison, retours)
 * pour les fiches produits de Google (résultats enrichis, onglet Shopping, carrousels de produits),
 * ItemList et FAQPage sur la page de la boutique, BreadcrumbList partout.
 */
final class BoutiqueSeoExtension
{
    /**
     * @param array<string, string|null> $salon
     */
    public function __construct(
        #[Autowire('%app.salon%')] private readonly array $salon,
        private readonly TarificationBoutique $tarification,
        private readonly ParametreRepository $parametres,
        private readonly UrlGeneratorInterface $urls,
        private readonly Packages $assets,
        private readonly RequestStack $requestStack,
    ) {
    }

    /**
     * Page de la boutique : liste des produits (carrousel), questions fréquentes, fil d'Ariane.
     *
     * @param list<ModelePressOn>                            $modeles
     * @param list<array{question: string, reponse: string}> $faq
     */
    #[AsTwigFunction('donnees_structurees_boutique', isSafe: ['html'])]
    public function boutique(array $modeles, array $faq, bool $avecCreateur): string
    {
        $urls = array_map(fn (ModelePressOn $m): string => $this->url('app_boutique_modele', ['slug' => $m->getSlug()]), $modeles);
        if ($avecCreateur) {
            $urls[] = $this->url('app_boutique_sur_mesure');
        }
        $elements = [];
        foreach ($urls as $position => $url) {
            $elements[] = ['@type' => 'ListItem', 'position' => $position + 1, 'url' => $url];
        }

        return self::json([
            '@context' => 'https://schema.org',
            '@graph' => array_values(array_filter([
                [] === $elements ? null : ['@type' => 'ItemList', 'name' => 'Press-on faits main '.$this->salon['nom'], 'itemListElement' => $elements],
                [] === $faq ? null : [
                    '@type' => 'FAQPage',
                    'mainEntity' => array_map(static fn (array $q): array => [
                        '@type' => 'Question',
                        'name' => $q['question'],
                        'acceptedAnswer' => ['@type' => 'Answer', 'text' => $q['reponse']],
                    ], $faq),
                ],
                $this->filAriane(['Accueil' => $this->url('app_accueil'), 'Press-on' => $this->url('app_boutique')]),
            ])),
        ]);
    }

    /** Fiche d'un modèle de la collection. */
    #[AsTwigFunction('donnees_structurees_modele', isSafe: ['html'])]
    public function modele(ModelePressOn $modele): string
    {
        $url = $this->url('app_boutique_modele', ['slug' => $modele->getSlug()]);
        $proprietes = array_values(array_filter([
            null === $modele->getForme() ? null : ['@type' => 'PropertyValue', 'name' => 'Forme', 'value' => $modele->getForme()],
            null === $modele->getLongueur() ? null : ['@type' => 'PropertyValue', 'name' => 'Longueur', 'value' => $modele->getLongueur()],
            null === $modele->getStyle() ? null : ['@type' => 'PropertyValue', 'name' => 'Style', 'value' => $modele->getStyle()],
        ]));

        return self::json([
            '@context' => 'https://schema.org',
            '@graph' => [
                $this->produit(
                    $url,
                    'Press-on '.$modele->getNom(),
                    $modele->getDescription() ?? $modele->getAccroche(),
                    array_map(fn (string $photo): string => $this->absolu($this->assets->getUrl(ModelePressOn::DOSSIER_PHOTOS.'/'.$photo)), $modele->getPhotos()),
                    $modele->getSku(),
                    $modele->getPrixCentimes(),
                    ['color' => $modele->getCouleurs(), 'additionalProperty' => $proprietes ?: null],
                ),
                $this->filAriane([
                    'Accueil' => $this->url('app_accueil'),
                    'Press-on' => $this->url('app_boutique'),
                    $modele->getNom() => $url,
                ]),
            ],
        ]);
    }

    /** Kit créé au créateur en ligne (prix de départ : le pack sans supplément). */
    #[AsTwigFunction('donnees_structurees_sur_mesure', isSafe: ['html'])]
    public function surMesure(string $image): string
    {
        $url = $this->url('app_boutique_sur_mesure');

        return self::json([
            '@context' => 'https://schema.org',
            '@graph' => [
                $this->produit(
                    $url,
                    'Kit press-on sur mesure à créer en ligne',
                    \sprintf('Dix press-on faits main à vos tailles, dont vous choisissez forme, longueur, couleur et nail art ongle par ongle. Pastilles adhésives, mini kit de pose et boîte de rangement inclus. Fabriqués par %s à %s.', $this->salon['nom'], $this->salon['ville']),
                    [$this->absolu($image)],
                    'PO-SUR-MESURE',
                    $this->tarification->prixDepartCentimes(),
                    [],
                ),
                $this->filAriane([
                    'Accueil' => $this->url('app_accueil'),
                    'Press-on' => $this->url('app_boutique'),
                    'Sur mesure' => $url,
                ]),
            ],
        ]);
    }

    /**
     * Livraisons proposées avec prix et délais (fiches, flux Google Merchant).
     *
     * @return list<array{mode: ModeLivraison, prix: int, transit: array{0: int, 1: int}}>
     */
    #[AsTwigFunction('livraisons_press_on')]
    public function livraisons(): array
    {
        return array_map(fn (ModeLivraison $mode): array => [
            'mode' => $mode,
            'prix' => $this->tarification->article($mode->codeArticle())->getPrixCentimes(),
            'transit' => $mode->delaiTransitJours(),
        ], $this->tarification->modesLivraison());
    }

    /**
     * Délai de fabrication annoncé (jours) : minimum et maximum.
     *
     * @return array{0: int, 1: int}
     */
    #[AsTwigFunction('delai_fabrication_press_on')]
    public function delaiFabrication(): array
    {
        $delai = max(1, $this->parametres->valeur(Parametre::BOUTIQUE_DELAI_FABRICATION_JOURS));

        return [max(1, $delai - 2), $delai + 2];
    }

    /**
     * @param list<string>         $images
     * @param array<string, mixed> $extra
     *
     * @return array<string, mixed>
     */
    private function produit(string $url, string $nom, string $description, array $images, string $sku, int $prix, array $extra): array
    {
        [$fabricationMin, $fabricationMax] = $this->delaiFabrication();
        $livraisons = [];
        foreach ($this->livraisons() as $livraison) {
            if (!$livraison['mode']->estExpedie()) {
                continue;
            }
            $livraisons[] = [
                '@type' => 'OfferShippingDetails',
                'shippingLabel' => $livraison['mode']->libelle(),
                'shippingRate' => ['@type' => 'MonetaryAmount', 'value' => self::montant($livraison['prix']), 'currency' => 'EUR'],
                'shippingDestination' => ['@type' => 'DefinedRegion', 'addressCountry' => 'FR'],
                'deliveryTime' => [
                    '@type' => 'ShippingDeliveryTime',
                    'handlingTime' => ['@type' => 'QuantitativeValue', 'minValue' => $fabricationMin, 'maxValue' => $fabricationMax, 'unitCode' => 'DAY'],
                    'transitTime' => ['@type' => 'QuantitativeValue', 'minValue' => $livraison['transit'][0], 'maxValue' => $livraison['transit'][1], 'unitCode' => 'DAY'],
                ],
            ];
        }

        return array_filter([
            '@type' => 'Product',
            '@id' => $url.'#produit',
            'name' => $nom,
            'description' => $description,
            'url' => $url,
            'image' => $images ?: null,
            'sku' => $sku,
            'mpn' => $sku,
            'category' => 'Faux ongles > Press-on',
            'brand' => ['@type' => 'Brand', 'name' => $this->salon['nom']],
            'manufacturer' => ['@id' => $this->url('app_accueil').'#salon'],
            'countryOfOrigin' => 'FR',
            'offers' => array_filter([
                '@type' => 'Offer',
                'url' => $url,
                'price' => self::montant($prix),
                'priceCurrency' => 'EUR',
                'availability' => 'https://schema.org/InStock',
                'itemCondition' => 'https://schema.org/NewCondition',
                'seller' => ['@id' => $this->url('app_accueil').'#salon'],
                'shippingDetails' => $livraisons ?: null,
                'hasMerchantReturnPolicy' => [
                    '@type' => 'MerchantReturnPolicy',
                    'applicableCountry' => 'FR',
                    'returnPolicyCategory' => 'https://schema.org/MerchantReturnNotPermitted',
                ],
            ]),
        ] + array_filter($extra));
    }

    /**
     * @param array<string, string> $etapes libellé => URL absolue
     *
     * @return array<string, mixed>
     */
    private function filAriane(array $etapes): array
    {
        $elements = [];
        $position = 1;
        foreach ($etapes as $nom => $url) {
            $elements[] = ['@type' => 'ListItem', 'position' => $position++, 'name' => $nom, 'item' => $url];
        }

        return ['@type' => 'BreadcrumbList', 'itemListElement' => $elements];
    }

    /**
     * @param array<string, mixed> $parametres
     */
    private function url(string $route, array $parametres = []): string
    {
        return $this->urls->generate($route, $parametres, UrlGeneratorInterface::ABSOLUTE_URL);
    }

    private function absolu(string $chemin): string
    {
        if (str_starts_with($chemin, 'http')) {
            return $chemin;
        }
        $requete = $this->requestStack->getMainRequest();
        $base = null !== $requete ? $requete->getSchemeAndHttpHost() : rtrim($this->url('app_accueil'), '/');

        return $base.'/'.ltrim($chemin, '/');
    }

    private static function montant(int $centimes): string
    {
        return number_format($centimes / 100, 2, '.', '');
    }

    /**
     * @param array<string, mixed> $donnees
     */
    private static function json(array $donnees): string
    {
        return json_encode($donnees, \JSON_HEX_TAG | \JSON_HEX_AMP | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR);
    }
}
