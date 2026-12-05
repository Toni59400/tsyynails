<?php

declare(strict_types=1);

namespace App\Service\Boutique;

use App\Entity\DemandeDevis;
use App\Entity\ModelePressOn;
use App\Enum\TypeProduitPressOn;
use App\Repository\DemandeDevisRepository;
use App\Repository\ModelePressOnRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Asset\Packages;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Produit choisi par la cliente au début du parcours (gardé en session sous forme d'identifiant),
 * revérifié à chaque étape et copié dans la commande : modèle publié, ou devis proposé encore valable.
 */
final class ProduitsPressOn
{
    public function __construct(
        private readonly ModelePressOnRepository $modeles,
        private readonly DemandeDevisRepository $demandes,
        private readonly UrlGeneratorInterface $urls,
        private readonly Packages $assets,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @return array{type: string, id: int}
     */
    public static function choixModele(ModelePressOn $modele): array
    {
        return ['type' => TypeProduitPressOn::MODELE->value, 'id' => (int) $modele->getId()];
    }

    /**
     * @return array{type: string, jeton: string}
     */
    public static function choixDevis(DemandeDevis $demande): array
    {
        return ['type' => TypeProduitPressOn::DEVIS->value, 'jeton' => $demande->getJeton()];
    }

    /**
     * Copie du produit choisi, ou null pour une création au créateur.
     *
     * @param mixed $choix valeur gardée en session
     *
     * @return array<string, mixed>|null
     *
     * @throws \InvalidArgumentException le produit n'est plus proposé (message affichable)
     */
    public function resoudre(mixed $choix): ?array
    {
        $type = \is_array($choix) ? TypeProduitPressOn::tryFrom((string) ($choix['type'] ?? '')) : null;

        if (TypeProduitPressOn::MODELE === $type) {
            $modele = $this->modeles->find((int) ($choix['id'] ?? 0));
            if (null === $modele || !$modele->estPublie()) {
                throw new \InvalidArgumentException('Ce modèle n\'est plus proposé. Choisissez-en un autre dans la collection.');
            }

            return $this->copieModele($modele);
        }

        if (TypeProduitPressOn::DEVIS === $type) {
            $demande = $this->demandes->findOneBy(['jeton' => (string) ($choix['jeton'] ?? '')]);
            if (null === $demande || !$demande->estCommandable($this->clock->now())) {
                throw new \InvalidArgumentException('Cette proposition n\'est plus valable. Contactez-moi ou envoyez une nouvelle demande.');
            }

            return $this->copieDevis($demande);
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    public function copieModele(ModelePressOn $modele): array
    {
        return [
            'type' => TypeProduitPressOn::MODELE->value,
            'id' => $modele->getId(),
            'sku' => $modele->getSku(),
            'nom' => $modele->getNom(),
            'libelle' => \sprintf('Press-on « %s » (kit complet)', $modele->getNom()),
            'details' => implode(', ', array_filter([$modele->getForme(), $modele->getLongueur(), $modele->getCouleurs(), $modele->getStyle()])),
            'prix' => $modele->getPrixCentimes(),
            'image' => null === $modele->getPhoto() ? null : $this->assets->getUrl(ModelePressOn::DOSSIER_PHOTOS.'/'.$modele->getPhoto()),
            'texte_image' => $modele->getTextePhoto(),
            'url' => $this->urls->generate('app_boutique_modele', ['slug' => $modele->getSlug()]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function copieDevis(DemandeDevis $demande): array
    {
        return [
            'type' => TypeProduitPressOn::DEVIS->value,
            'reference' => $demande->getReference(),
            'jeton' => $demande->getJeton(),
            'nom' => 'Votre création d\'après votre inspiration',
            'libelle' => \sprintf('Press-on sur devis %s (kit complet)', $demande->getReference()),
            'details' => $demande->getReponse() ?? '',
            'prix' => (int) $demande->getPrixCentimes(),
            'image' => [] === $demande->getPhotos() ? null : $this->urls->generate('app_boutique_devis_photo', ['jeton' => $demande->getJeton(), 'numero' => 1]),
            'texte_image' => 'Votre photo d\'inspiration',
            'url' => $this->urls->generate('app_boutique_devis_suivi', ['jeton' => $demande->getJeton()]),
        ];
    }

    /**
     * Demande de devis d'une copie de produit (null pour un modèle ou une création au créateur).
     *
     * @param array<string, mixed>|null $produit
     */
    public function demandeDe(?array $produit): ?DemandeDevis
    {
        if (null === $produit || TypeProduitPressOn::DEVIS->value !== ($produit['type'] ?? null)) {
            return null;
        }

        return $this->demandes->findOneBy(['jeton' => (string) ($produit['jeton'] ?? '')]);
    }
}
