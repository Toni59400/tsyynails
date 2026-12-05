<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Service\Boutique\CatalogueCreation;
use App\Service\Boutique\TarificationBoutique;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Guide des tailles d'ongles (page publique, stratégie SEO/GEO) : le même outil de mesure à l'échelle réelle que
 * le tunnel de commande des press-on, utilisable sans commander. Les tailles prises sont gardées dans le navigateur
 * et reprises par le tunnel. Visible même boutique fermée ; les boutons de commande n'apparaissent qu'à l'ouverture.
 */
final class GuideTaillesController extends AbstractController
{
    public const PUBLIE_LE = '2026-12-05';
    public const TITRE = 'Guide des tailles d\'ongles : mesurer ses ongles pour des press-on';
    public const DESCRIPTION = 'Trouvez la taille de chacun de vos ongles en 2 minutes, à l\'écran et à la taille réelle : outil gratuit, méthodes de mesure et tableau des tailles de press-on et de capsules.';

    /** Étapes de la mesure à l'écran (affichées et reprises en HowTo). */
    public const ETAPES = [
        ['Réglez l\'écran à la taille réelle', 'Posez une carte au format standard (carte de fidélité, carte de transport…) contre l\'écran et ajustez le cadre jusqu\'à ce qu\'il ait exactement sa taille. Le réglage est gardé sur l\'appareil.'],
        ['Posez votre doigt sur la capsule dessinée', 'Pour chaque doigt, posez l\'ongle à plat sur le dessin : la capsule doit couvrir l\'ongle d\'un bord à l\'autre, à l\'endroit le plus large, sans dépasser sur la peau.'],
        ['Ajustez avec les boutons + et −', 'Passez à la taille voisine jusqu\'à ce que la capsule corresponde. Entre deux tailles, gardez la plus large : elle s\'affine à la lime.'],
        ['Notez ou copiez vos tailles', 'Le récapitulatif affiche la taille de chaque doigt, en numéro et en millimètres. Cochez « mains différentes » si vos deux mains ne font pas la même taille.'],
    ];

    /**
     * @param array<int, float> $tailles
     *
     * @return list<array{question: string, reponse: string}>
     */
    public static function questions(array $tailles): array
    {
        $largeurs = array_values($tailles);
        $plage = [] === $largeurs ? '' : \sprintf(' Ici, les tailles vont de %s mm (taille %d) à %s mm (taille %d).',
            self::mm(max($largeurs)), (int) array_search(max($largeurs), $tailles, true),
            self::mm(min($largeurs)), (int) array_search(min($largeurs), $tailles, true));

        return [
            [
                'question' => 'Comment connaître la taille de ses ongles ?',
                'reponse' => 'Mesurez chaque ongle à son endroit le plus large, d\'un bord à l\'autre, en suivant sa courbe. Le plus simple est l\'outil de cette page : l\'écran affiche les capsules à la taille réelle et vous posez votre doigt dessus. Vous pouvez aussi mesurer au mètre ruban souple, ou avec un ruban adhésif marqué puis posé sur une règle.',
            ],
            [
                'question' => 'À quoi correspondent les numéros de taille des press-on ?',
                'reponse' => 'Chaque numéro correspond à une largeur de capsule en millimètres : la taille 0 est la plus large (souvent le pouce), les numéros les plus grands sont les plus étroits (souvent l\'auriculaire).'.$plage.' La numérotation varie d\'une marque à l\'autre : fiez-vous toujours à la largeur en millimètres.',
            ],
            [
                'question' => 'Mon ongle est entre deux tailles : laquelle choisir ?',
                'reponse' => 'Prenez la plus large. Une capsule un peu large se lime facilement sur les côtés ; une capsule trop étroite laisse l\'ongle naturel dépasser et se décolle plus vite.',
            ],
            [
                'question' => 'Mes deux mains ont-elles la même taille d\'ongles ?',
                'reponse' => 'Souvent presque, mais pas toujours : il est courant d\'avoir une taille d\'écart sur un ou deux doigts. Mesurez les deux mains et cochez « mains différentes » dans l\'outil si c\'est votre cas.',
            ],
            [
                'question' => 'Faut-il mesurer ses ongles avec du vernis ou une pose ?',
                'reponse' => 'Mesurez de préférence l\'ongle naturel, propre et sans pose épaisse : le gel ou une capsule existante élargit l\'ongle et fausse la mesure. Un vernis classique ne change presque rien.',
            ],
            [
                'question' => 'La mesure à l\'écran est-elle fiable ?',
                'reponse' => 'Oui, une fois l\'écran réglé : sans réglage, un écran ne connaît pas sa taille physique, d\'où l\'étape de la carte au format standard. Gardez le même zoom pendant toute la mesure. Une petite règle de 2 cm permet de vérifier le réglage à l\'œil.',
            ],
        ];
    }

    public function __construct(
        private readonly CatalogueCreation $catalogue,
        private readonly TarificationBoutique $tarification,
    ) {
    }

    #[Route('/guide-des-tailles-ongles', name: 'app_guide_tailles', methods: ['GET'])]
    public function __invoke(): Response
    {
        $tailles = $this->catalogue->tailles();
        if ([] === $tailles) {
            throw $this->createNotFoundException('Aucune taille de capsule définie.');
        }

        return $this->render('site/guide_tailles.html.twig', [
            'titre' => self::TITRE,
            'description' => self::DESCRIPTION,
            'publie_le' => self::PUBLIE_LE,
            'tailles' => $tailles,
            'doigts' => CatalogueCreation::NOMS_DOIGTS,
            'etapes' => self::ETAPES,
            'questions' => self::questions($tailles),
            // Boutons de commande : boutique ouverte (ou aperçu de la prothésiste connectée).
            'boutique' => $this->tarification->boutiqueOuverte() || $this->isGranted(User::ROLE_ADMIN),
            'createur' => $this->catalogue->estComplet(),
        ]);
    }

    private static function mm(float $largeur): string
    {
        return rtrim(rtrim(number_format($largeur, 1, ',', ''), '0'), ',');
    }
}
