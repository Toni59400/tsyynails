<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\InspirationRepository;
use App\Repository\ModelePressOnRepository;
use App\Repository\PhotoRepository;
use App\Repository\PrestationRepository;
use App\Repository\QuestionFrequenteRepository;
use App\Repository\RecompenseFideliteRepository;
use App\Repository\SupplementRepository;
use App\Service\Reservation\Tarification;
use App\Service\Seo\IndexNow;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class SeoController extends AbstractController
{
    /** Pages publiques fixes, dans l'ordre du sitemap. */
    public const PAGES = [
        'app_accueil',
        'app_prestations',
        'app_nail_art',
        'app_galerie',
        'app_conseils',
        'app_guide_tailles',
        'app_infos',
        'app_faq',
        'app_reservation',
        'app_inscription',
        'app_conditions',
        'app_confidentialite',
        'app_mentions_legales',
    ];

    #[Route('/robots.txt', name: 'app_robots', methods: ['GET'], format: 'txt')]
    public function robots(): Response
    {
        return $this->texte($this->renderView('seo/robots.txt.twig'), 'text/plain');
    }

    #[Route('/sitemap.xml', name: 'app_sitemap', methods: ['GET'], format: 'xml')]
    public function sitemap(PrestationRepository $prestations, InspirationRepository $inspirations, PhotoRepository $photos, ModelePressOnRepository $modeles): Response
    {
        return $this->texte($this->renderView('seo/sitemap.xml.twig', [
            'pages' => self::PAGES,
            'prestations' => $prestations->findActives(),
            'photos_par_prestation' => $photos->findPublieesParPrestation(),
            'inspirations' => $inspirations->findPublieesAvecPhotos(),
            'photos' => $photos->findPubliees(),
            'modeles' => $modeles->findPublies(),
        ]), 'application/xml');
    }

    /**
     * Présentation du salon pour les moteurs de réponse génératifs (format llms.txt, Markdown).
     */
    #[Route('/llms.txt', name: 'app_llms', methods: ['GET'], format: 'txt')]
    public function llms(
        PrestationRepository $prestations,
        QuestionFrequenteRepository $questions,
        RecompenseFideliteRepository $recompenses,
        SupplementRepository $supplements,
        Tarification $tarification,
        ModelePressOnRepository $modeles,
    ): Response {
        return $this->texte($this->renderView('seo/llms.txt.twig', [
            'prestations' => $prestations->findActives(),
            'supplements' => $supplements->findBy(['active' => true], ['ordre' => 'ASC']),
            'questions' => $questions->findPubliees(),
            'paliers' => $recompenses->findActives(),
            'acompte_pourcentage' => $tarification->acomptePourcentage(),
            'modeles' => $modeles->findPublies(),
        ]), 'text/plain');
    }

    /** Clé IndexNow, publiée pour prouver que les signalements viennent bien du site. */
    #[Route('/indexnow-cle.txt', name: 'app_indexnow_cle', methods: ['GET'], format: 'txt')]
    public function cleIndexNow(IndexNow $indexNow): Response
    {
        if (!$indexNow->estActive()) {
            throw $this->createNotFoundException();
        }

        return $this->texte($indexNow->cle(), 'text/plain');
    }

    private function texte(string $contenu, string $type): Response
    {
        return new Response($contenu, Response::HTTP_OK, [
            'Content-Type' => $type.'; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
