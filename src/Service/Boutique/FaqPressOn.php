<?php

declare(strict_types=1);

namespace App\Service\Boutique;

use App\Entity\ArticleBoutique;
use App\Entity\DemandeDevis;
use App\Entity\ModelePressOn;
use App\Entity\Parametre;
use App\Enum\ModeLivraison;
use App\Repository\ParametreRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Questions fréquentes sur les press-on : affichées sur la page de la boutique et reprises telles quelles
 * dans les données structurées FAQPage (Google, moteurs de réponse). Les prix et délais viennent des réglages.
 */
final class FaqPressOn
{
    /**
     * @param array<string, string|null> $salon
     */
    public function __construct(
        private readonly TarificationBoutique $tarification,
        private readonly ParametreRepository $parametres,
        #[Autowire('%app.salon%')] private readonly array $salon,
    ) {
    }

    /**
     * @param list<ModelePressOn> $modeles modèles publiés (prix de départ)
     *
     * @return list<array{question: string, reponse: string}>
     */
    public function questions(array $modeles, bool $avecCreateur): array
    {
        $delai = $this->parametres->valeur(Parametre::BOUTIQUE_DELAI_FABRICATION_JOURS);
        $modes = $this->tarification->modesLivraison();
        $pack = $this->tarification->article(ArticleBoutique::PACK);

        $prix = [];
        if ([] !== $modeles) {
            $prix[] = \sprintf('les modèles de la collection à partir de %s', self::euros(min(array_map(static fn (ModelePressOn $m): int => $m->getPrixCentimes(), $modeles))));
        }
        if ($avecCreateur) {
            $prix[] = \sprintf('un kit créé ongle par ongle à partir de %s', self::euros($pack->getPrixCentimes()));
        }

        $livraisons = [];
        foreach ($modes as $mode) {
            $montant = $this->tarification->article($mode->codeArticle())->getPrixCentimes();
            [$min, $max] = $mode->delaiTransitJours();
            $livraisons[] = ModeLivraison::RETRAIT_SALON === $mode
                ? \sprintf('retrait au salon à %s (%s)', $this->salon['ville'], 0 === $montant ? 'gratuit' : self::euros($montant))
                : \sprintf('%s en %d à %d jours ouvrés (%s)', mb_strtolower($mode->libelle()), $min, $max, self::euros($montant));
        }
        $franco = $this->tarification->francoCentimes();

        $questions = [
            [
                'question' => 'Que contient un kit de press-on ?',
                'reponse' => 'Dix press-on fabriqués à la main à vos tailles, des pastilles adhésives (gel pads) pour les poser sans colle, un mini kit de pose (lingette désinfectante, lime, bâtonnet) et une boîte de rangement pour les transporter et les reposer.',
            ],
            [
                'question' => 'Comment connaître la taille de mes ongles ?',
                'reponse' => 'Directement à l\'écran : vous réglez d\'abord l\'affichage à la taille réelle avec une carte au format carte bancaire, puis vous posez chaque doigt sur le dessin des capsules. Vous pouvez aussi saisir des largeurs mesurées au mètre ruban. Les deux mains peuvent avoir des tailles différentes.',
            ],
            [
                'question' => 'Combien coûtent les press-on ?',
                'reponse' => ([] === $prix ? 'Les prix sont affichés sur chaque modèle.' : ucfirst(implode(', ', $prix)).', kit complet compris.')
                    .([] === $livraisons ? '' : ' Livraison : '.implode(' ; ', $livraisons).'.')
                    .($franco > 0 ? \sprintf(' Livraison offerte dès %s d\'achat.', self::euros($franco)) : ''),
            ],
            [
                'question' => 'Quel est le délai pour recevoir mes press-on ?',
                'reponse' => \sprintf('Chaque kit est fabriqué à la main à vos tailles : comptez environ %d jours de fabrication après la commande, puis le temps de livraison. Vous recevez un email avec le lien de suivi du colis, ou un email quand votre kit est prêt au salon.', $delai),
            ],
            [
                'question' => 'Puis-je faire reproduire une photo d\'inspiration ?',
                'reponse' => \sprintf('Oui : envoyez jusqu\'à %d photos et quelques mots depuis le formulaire de demande de devis. Je vous réponds par email pour vous dire si c\'est réalisable et à quel prix. Vous avez ensuite %d jours pour commander en indiquant vos tailles.', DemandeDevis::PHOTOS_MAX, DemandeDevis::VALIDITE_JOURS),
            ],
            [
                'question' => 'Les press-on abîment-ils les ongles et se réutilisent-ils ?',
                'reponse' => 'Posés avec les pastilles adhésives fournies, ils se retirent sans arracher l\'ongle naturel : décollez-les doucement après les avoir trempés dans l\'eau tiède. Rangés dans leur boîte, ils se reposent plusieurs fois avec de nouvelles pastilles.',
            ],
            [
                'question' => 'Puis-je retourner ou échanger mes press-on ?',
                'reponse' => 'Fabriqués à vos tailles, les press-on ne sont ni repris ni échangés : le droit de rétractation ne s\'applique pas à un article confectionné selon les mesures de la cliente. En cas d\'erreur de ma part, je refais le kit.',
            ],
            [
                'question' => 'Faut-il créer un compte pour commander ?',
                'reponse' => 'Non. Le paiement se fait par carte, de façon sécurisée, au moment de la commande. Avec un compte client, chaque commande vous rapporte aussi des points de fidélité utilisables au salon.',
            ],
        ];

        if (!$avecCreateur) {
            return $questions;
        }

        array_splice($questions, 2, 0, [[
            'question' => 'Puis-je créer mes propres press-on ?',
            'reponse' => 'Oui, avec le créateur en ligne : choisissez la forme, la longueur, la couleur, le nail art et la finition de chacun de vos dix ongles en les faisant glisser sur des mains virtuelles. Le prix s\'affiche en direct.',
        ]]);

        return $questions;
    }

    private static function euros(int $centimes): string
    {
        return (0 === $centimes % 100 ? (string) intdiv($centimes, 100) : number_format($centimes / 100, 2, ',', ' ')).' €';
    }
}
