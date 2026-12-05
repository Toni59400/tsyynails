<?php

declare(strict_types=1);

namespace App\Service\Boutique;

use App\Entity\ArticleBoutique;
use App\Entity\Parametre;
use App\Enum\ModeLivraison;
use App\Repository\ArticleBoutiqueRepository;
use App\Repository\ParametreRepository;
use App\Service\Boutique\Expedition\Expedition;

/**
 * Prix de la boutique : kit (pack + suppléments du créateur, ou prix du modèle / du devis) + compléments + livraison.
 * Tous les prix se règlent dans l'admin (Boutique → Articles et tarifs, Options du créateur, Réglages).
 */
final class TarificationBoutique
{
    /** @var array<string, ArticleBoutique>|null */
    private ?array $articles = null;

    public function __construct(
        private readonly ArticleBoutiqueRepository $articlesRepository,
        private readonly ParametreRepository $parametres,
        private readonly Expedition $expedition,
    ) {
    }

    public function boutiqueOuverte(): bool
    {
        return 1 === $this->parametres->valeur(Parametre::BOUTIQUE_ACTIVE)
            && ($this->articles()[ArticleBoutique::PACK] ?? null)?->isActif() === true
            && [] !== $this->modesLivraison();
    }

    public function article(string $code): ArticleBoutique
    {
        return $this->articles()[$code] ?? throw new \LogicException(\sprintf('Article de boutique manquant : %s (migrations à lancer).', $code));
    }

    /**
     * Modes proposés à la cliente : article actif ; le point relais exige aussi Sendcloud (recherche des relais)
     * et une option de transport renseignée.
     *
     * @return list<ModeLivraison>
     */
    public function modesLivraison(): array
    {
        $articles = $this->articles();

        return array_values(array_filter(ModeLivraison::cases(), fn (ModeLivraison $mode): bool => ($articles[$mode->codeArticle()] ?? null)?->isActif() === true
            && (ModeLivraison::POINT_RELAIS !== $mode || ($this->expedition->estConfiguree() && null !== $articles[$mode->codeArticle()]->getCodeTransport()))));
    }

    /** Montant d'articles à partir duquel la livraison est offerte, en centimes (0 = jamais). */
    public function francoCentimes(): int
    {
        return $this->parametres->valeur(Parametre::BOUTIQUE_FRANCO_EUROS) * 100;
    }

    /**
     * @throws \InvalidArgumentException quantité refusée, mode de livraison non proposé
     */
    public function devis(KitPressOn $kit, int $pads, int $kits, ModeLivraison $mode): DevisCommande
    {
        $lignes = $this->lignesKit($kit);

        foreach ([ArticleBoutique::PADS => $pads, ArticleBoutique::KIT_POSE => $kits] as $code => $quantite) {
            $article = $this->article($code);
            if ($quantite < 0 || $quantite > ($article->isActif() ? $article->getQuantiteMax() : 0)) {
                throw new \InvalidArgumentException(\sprintf('Quantité refusée pour « %s ».', $article->getNom()));
            }
            if ($quantite > 0) {
                $lignes[] = self::ligne($article->getNom(), $quantite, $article->getPrixCentimes());
            }
        }

        if (!\in_array($mode, $this->modesLivraison(), true)) {
            throw new \InvalidArgumentException('Ce mode de livraison n\'est pas proposé pour le moment.');
        }
        $sousTotal = array_sum(array_column($lignes, 'montant'));
        $livraison = $this->article($mode->codeArticle());
        $offerte = $mode->estExpedie() && $this->francoCentimes() > 0 && $sousTotal >= $this->francoCentimes() && $livraison->getPrixCentimes() > 0;

        return new DevisCommande($lignes, $sousTotal, $mode, $livraison->getNom(), $offerte ? 0 : $livraison->getPrixCentimes(), $offerte);
    }

    /**
     * Lignes du kit lui-même (hors compléments et livraison) :
     * pack et suppléments pour une création au créateur, prix du modèle ou du devis sinon.
     *
     * @return list<array{libelle: string, quantite: int, unitaire: int, montant: int}>
     */
    public function lignesKit(KitPressOn $kit): array
    {
        if (null !== $kit->produit) {
            return [self::ligne((string) $kit->produit['libelle'], 1, (int) $kit->produit['prix'])];
        }

        $pack = $this->article(ArticleBoutique::PACK);
        $lignes = [self::ligne($pack->getNom(), 1, $pack->getPrixCentimes())];
        if ($kit->supplementsCentimes() > 0) {
            $lignes[] = self::ligne('Options de création (détail ongle par ongle)', 1, $kit->supplementsCentimes());
        }

        return $lignes;
    }

    /**
     * Prix de départ affiché sur la page de la boutique (pack sans supplément).
     */
    public function prixDepartCentimes(): int
    {
        return $this->article(ArticleBoutique::PACK)->getPrixCentimes();
    }

    /**
     * @return array{libelle: string, quantite: int, unitaire: int, montant: int}
     */
    private static function ligne(string $libelle, int $quantite, int $unitaire): array
    {
        return ['libelle' => $libelle, 'quantite' => $quantite, 'unitaire' => $unitaire, 'montant' => $quantite * $unitaire];
    }

    /**
     * @return array<string, ArticleBoutique>
     */
    private function articles(): array
    {
        return $this->articles ??= $this->articlesRepository->parCode();
    }
}
