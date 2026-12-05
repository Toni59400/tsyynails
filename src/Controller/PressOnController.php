<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\ArticleBoutique;
use App\Entity\Parametre;
use App\Entity\User;
use App\Enum\ModeLivraison;
use App\Repository\ModelePressOnRepository;
use App\Repository\ParametreRepository;
use App\Service\Boutique\CatalogueCreation;
use App\Service\Boutique\FaqPressOn;
use App\Service\Boutique\TarificationBoutique;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Vitrine de la boutique de press-on : page d'accueil (collection, créateur, devis), page de chaque modèle,
 * page du créateur et flux produits pour Google Merchant Center. Le parcours de commande est dans BoutiqueController.
 */
#[Route('/press-on')]
final class PressOnController extends AbstractController
{
    public function __construct(
        private readonly TarificationBoutique $tarification,
        private readonly CatalogueCreation $catalogue,
        private readonly ModelePressOnRepository $modeles,
        private readonly ParametreRepository $parametres,
        private readonly FaqPressOn $faq,
    ) {
    }

    #[Route('', name: 'app_boutique', methods: ['GET'])]
    public function accueil(): Response
    {
        $this->exigerOuverte();
        $modeles = $this->modeles->findPublies();
        $createur = $this->catalogue->estComplet();

        return $this->render('boutique/accueil.html.twig', [
            'modeles' => $modeles,
            'createur' => $createur,
            'faq' => $this->faq->questions($modeles, $createur),
            'pack' => $this->tarification->article(ArticleBoutique::PACK),
        ] + $this->infosLivraison());
    }

    #[Route('/sur-mesure', name: 'app_boutique_sur_mesure', methods: ['GET'])]
    public function surMesure(): Response
    {
        $this->exigerOuverte();
        if (!$this->catalogue->estComplet()) {
            throw new NotFoundHttpException('Créateur incomplet : au moins une taille et un choix par famille sont nécessaires.');
        }

        return $this->render('boutique/sur_mesure.html.twig', [
            'pack' => $this->tarification->article(ArticleBoutique::PACK),
            'pads' => $this->tarification->article(ArticleBoutique::PADS),
            'kit_pose' => $this->tarification->article(ArticleBoutique::KIT_POSE),
        ] + $this->infosLivraison());
    }

    #[Route('/modeles/{slug<[a-z0-9-]+>}', name: 'app_boutique_modele', methods: ['GET'])]
    public function modele(string $slug): Response
    {
        $this->exigerOuverte();
        $modele = $this->modeles->findPublieParSlug($slug) ?? throw $this->createNotFoundException('Modèle introuvable.');
        $autres = array_values(array_filter($this->modeles->findPublies(), static fn ($m): bool => $m->getId() !== $modele->getId()));

        return $this->render('boutique/modele.html.twig', [
            'modele' => $modele,
            'autres' => \array_slice($autres, 0, 3),
            'pads' => $this->tarification->article(ArticleBoutique::PADS),
            'kit_pose' => $this->tarification->article(ArticleBoutique::KIT_POSE),
        ] + $this->infosLivraison());
    }

    /**
     * Flux produits Google Merchant Center (fiches gratuites, onglet Shopping) : à déclarer dans Merchant Center
     * comme source de données planifiée (récupération quotidienne de cette adresse).
     */
    #[Route('/produits.xml', name: 'app_boutique_flux', methods: ['GET'], format: 'xml')]
    public function flux(): Response
    {
        if (!$this->tarification->boutiqueOuverte()) {
            throw $this->createNotFoundException();
        }

        $reponse = $this->render('boutique/flux_produits.xml.twig', [
            'modeles' => $this->modeles->findPublies(),
            'createur' => $this->catalogue->estComplet(),
            'pack' => $this->tarification->article(ArticleBoutique::PACK),
        ]);
        $reponse->headers->set('Content-Type', 'application/xml; charset=UTF-8');

        return $reponse;
    }

    /**
     * @return array{modes: list<array{mode: ModeLivraison, prix: int}>, franco: int, delai_jours: int, ouverte: bool}
     */
    private function infosLivraison(): array
    {
        return [
            'modes' => array_map(fn (ModeLivraison $mode): array => ['mode' => $mode, 'prix' => $this->tarification->article($mode->codeArticle())->getPrixCentimes()], $this->tarification->modesLivraison()),
            'franco' => $this->tarification->francoCentimes(),
            'delai_jours' => $this->parametres->valeur(Parametre::BOUTIQUE_DELAI_FABRICATION_JOURS),
            'ouverte' => $this->tarification->boutiqueOuverte(),
        ];
    }

    /** Boutique fermée : invisible, sauf pour la prothésiste connectée (essais avant l'ouverture). */
    private function exigerOuverte(): void
    {
        if (!$this->tarification->boutiqueOuverte() && !$this->isGranted(User::ROLE_ADMIN)) {
            throw new NotFoundHttpException('Boutique fermée.');
        }
    }
}
