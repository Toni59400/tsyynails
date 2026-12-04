<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Parametre;
use App\Entity\Prestation;
use App\Repository\ParametreRepository;
use App\Repository\PhotoRepository;
use App\Repository\PrestationRepository;
use App\Repository\SupplementRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Page Nail art et articles de conseils (stratégie SEO/GEO) : contenus rédigés avec la prothésiste,
 * tarifs et photos lus en base pour rester à jour.
 */
final class ConseilsController extends AbstractController
{
    public const PUBLIE_LE = '2026-12-04';

    /**
     * Articles : slug => [titre (H1), description (meta et liste), photos choisies (identifiants, dans l'ordre)].
     * Une photo supprimée ou masquée dans l'admin disparaît simplement de la page.
     */
    public const ARTICLES = [
        'guide-semi-permanent' => [
            'Guide du semi-permanent',
            'Tenue, déroulé du rendez-vous, dépose et entretien du vernis semi-permanent, expliqués par votre prothésiste ongulaire à Arras.',
            [113, 114, 115],
        ],
        'gel-gel-x-ou-gainage' => [
            'Gel, Gel-X ou gainage : lequel choisir ?',
            'Rallongement ou ongle naturel, tenue, remplissage, prix : le comparatif pour choisir entre gel sur demi-capsules, Gel-X et gainage.',
            [75, 126, 143],
        ],
        'entretien-des-ongles' => [
            'Entretenir ses ongles entre deux rendez-vous',
            'Huile, gants, gestes à éviter, que faire si un ongle casse et quand revenir : mes conseils pour garder une pose impeccable.',
            [120, 128, 97],
        ],
        'sante-des-ongles' => [
            'La santé des ongles',
            'Hygiène au salon, produits sans HEMA, ongles abîmés, dépose en douceur et contre-indications : prendre soin de ses ongles naturels.',
            [107, 101, 99],
        ],
    ];

    /** Photos de la page Nail art : thème « Nail art » de la galerie et réalisations décorées. */
    public const PHOTOS_NAIL_ART = [136, 137, 138, 140, 94, 108];

    /** Prestations citées dans les articles (tarifs et durées lus en base ; absente ou désactivée = non citée). */
    private const PRESTATIONS = [
        'gel-demi-capsules', 'gel-x', 'gainage', 'remplissage', 'semi-permanents-mains', 'semi-permanent-pieds',
        'formules-mains-pieds', 'depose-complete', 'depose-pose-semi-permanent', 'depose-pose-gel-demi-capsules', 'depose-pose-gel-x',
    ];

    public function __construct(
        private readonly PhotoRepository $photos,
        private readonly PrestationRepository $prestations,
        private readonly SupplementRepository $supplements,
        private readonly ParametreRepository $parametres,
    ) {
    }

    #[Route('/nail-art', name: 'app_nail_art', methods: ['GET'])]
    public function nailArt(): Response
    {
        return $this->render('site/nail_art.html.twig', [
            'options' => $this->supplements->findActifs(),
            'photos' => $this->photos->findPublieesParIds(self::PHOTOS_NAIL_ART),
            'tarifs' => $this->tarifs(),
            'publie_le' => self::PUBLIE_LE,
        ]);
    }

    #[Route('/conseils', name: 'app_conseils', methods: ['GET'])]
    public function index(): Response
    {
        $articles = [];
        foreach (self::ARTICLES as $slug => [$titre, $description, $photos]) {
            $articles[$slug] = ['titre' => $titre, 'description' => $description, 'photo' => $this->photos->findPublieesParIds($photos)[0] ?? null];
        }

        return $this->render('site/conseils/index.html.twig', [
            'articles' => $articles,
            'photo_nail_art' => $this->photos->findPublieesParIds(self::PHOTOS_NAIL_ART)[0] ?? null,
        ]);
    }

    #[Route('/conseils/{slug<guide-semi-permanent|gel-gel-x-ou-gainage|entretien-des-ongles|sante-des-ongles>}', name: 'app_conseil', methods: ['GET'])]
    public function article(string $slug): Response
    {
        [$titre, $description, $photos] = self::ARTICLES[$slug];
        $autres = [];
        foreach (self::ARTICLES as $autre => [$titreAutre]) {
            if ($autre !== $slug) {
                $autres[$autre] = $titreAutre;
            }
        }

        return $this->render('site/conseils/'.$slug.'.html.twig', [
            'slug' => $slug,
            'titre' => $titre,
            'description' => $description,
            'photos' => $this->photos->findPublieesParIds($photos),
            'tarifs' => $this->tarifs(),
            'autres' => $autres,
            'publie_le' => self::PUBLIE_LE,
            'acompte_pourcentage' => $this->parametres->valeur(Parametre::ACOMPTE_POURCENTAGE),
        ]);
    }

    /**
     * @return array<string, Prestation|null>
     */
    private function tarifs(): array
    {
        $tarifs = [];
        foreach (self::PRESTATIONS as $slug) {
            $tarifs[$slug] = $this->prestations->findActiveParSlug($slug);
        }

        return $tarifs;
    }
}
