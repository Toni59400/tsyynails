<?php

declare(strict_types=1);

namespace App\Service\Boutique;

use App\Entity\OptionPressOn;
use App\Entity\TaillePressOn;
use App\Enum\TypeOptionPressOn;
use App\Repository\OptionPressOnRepository;
use App\Repository\TaillePressOnRepository;
use Symfony\Component\Asset\Packages;

/**
 * Catalogue du créateur (options et tailles) et vérification de ce que la cliente envoie :
 * rien de ce qui vient du navigateur n'est cru sans être revérifié ici (identifiants, tailles, prix).
 */
final class CatalogueCreation
{
    /** Doigts : g = main gauche, d = main droite ; 1 = pouce … 5 = auriculaire. */
    public const DOIGTS = ['g1', 'g2', 'g3', 'g4', 'g5', 'd1', 'd2', 'd3', 'd4', 'd5'];

    public const NOMS_DOIGTS = [1 => 'Pouce', 2 => 'Index', 3 => 'Majeur', 4 => 'Annulaire', 5 => 'Auriculaire'];

    /** Teintes de peau des mains virtuelles (affichage seulement). */
    public const TEINTES_PEAU = ['1' => '#f6dcc8', '2' => '#e9bf9f', '3' => '#cf9b76', '4' => '#a8714f', '5' => '#7a4b33', '6' => '#4f3022'];

    public const DOSSIER_MOTIFS = 'uploads/motifs';

    /** @var array<int, OptionPressOn>|null */
    private ?array $options = null;

    public function __construct(
        private readonly OptionPressOnRepository $optionsRepository,
        private readonly TaillePressOnRepository $taillesRepository,
        private readonly Packages $assets,
    ) {
    }

    public static function nomDoigt(string $doigt): string
    {
        return self::NOMS_DOIGTS[(int) substr($doigt, 1)].' '.('g' === $doigt[0] ? 'gauche' : 'droit');
    }

    /**
     * Tailles proposées : numéro → largeur en mm.
     *
     * @return array<int, float>
     */
    public function tailles(): array
    {
        return array_map(static fn (TaillePressOn $t): float => $t->getLargeurMm(), $this->taillesRepository->findActivesParNumero());
    }

    /**
     * Options actives par type, au format lu par le créateur (assets/press_on).
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function optionsParType(): array
    {
        $parType = array_fill_keys(array_map(static fn (TypeOptionPressOn $t): string => $t->value, TypeOptionPressOn::cases()), []);
        foreach ($this->options() as $option) {
            $parType[$option->getType()->value][] = $this->copie($option);
        }

        return $parType;
    }

    /** Le créateur peut-il fonctionner (au moins un choix pour chaque famille obligatoire, et des tailles) ? */
    public function estComplet(): bool
    {
        if ([] === $this->tailles()) {
            return false;
        }
        foreach ($this->optionsParType() as $type => $options) {
            if ([] === $options && TypeOptionPressOn::from($type)->estObligatoire()) {
                return false;
            }
        }

        return true;
    }

    /**
     * Vérifie les tailles saisies (5 doigts, ou 10 si les mains sont différentes).
     *
     * @param array<string, mixed> $saisie numéro de taille par doigt (g1…g5, et d1…d5 si mains différentes)
     *
     * @return array<string, int> numéro de taille des 10 doigts
     *
     * @throws \InvalidArgumentException message affichable
     */
    public function validerTailles(array $saisie, bool $mainsDifferentes): array
    {
        $tailles = $this->tailles();
        $resultat = [];
        foreach (self::DOIGTS as $doigt) {
            // Mêmes mains : la main droite reprend les tailles de la gauche.
            $source = $mainsDifferentes || 'g' === $doigt[0] ? $doigt : 'g'.$doigt[1];
            $valeur = $saisie[$source] ?? null;
            if (!\is_scalar($valeur) || !ctype_digit((string) $valeur) || !\array_key_exists((int) $valeur, $tailles)) {
                throw new \InvalidArgumentException(\sprintf('Choisissez une taille pour : %s.', $mainsDifferentes ? self::nomDoigt($source) : self::NOMS_DOIGTS[(int) $source[1]]));
            }
            $resultat[$doigt] = (int) $valeur;
        }

        return $resultat;
    }

    /**
     * Compose le kit à partir des tailles (déjà vérifiées) et des choix de chaque ongle envoyés par le créateur.
     *
     * @param array<string, int> $tailles numéro de taille par doigt
     * @param array<mixed>       $ongles  identifiants des options choisies, par doigt
     *
     * @throws \InvalidArgumentException message affichable
     */
    public function composer(array $tailles, array $ongles, bool $mainsDifferentes, string $teintePeau): KitPressOn
    {
        $largeurs = $this->tailles();
        $doigts = [];
        foreach (self::DOIGTS as $doigt) {
            $numero = $tailles[$doigt] ?? null;
            if (null === $numero || !isset($largeurs[$numero])) {
                throw new \InvalidArgumentException('Une taille n\'est plus disponible : reprenez le choix des tailles.');
            }
            $choix = $ongles[$doigt] ?? null;
            if (!\is_array($choix)) {
                throw new \InvalidArgumentException(\sprintf('Créez l\'ongle : %s.', self::nomDoigt($doigt)));
            }

            $ongle = ['taille' => $numero, 'largeur' => $largeurs[$numero]];
            $supplement = 0;
            foreach (TypeOptionPressOn::cases() as $type) {
                $option = $this->optionChoisie($choix[$type->cle()] ?? null, $type);
                if (null === $option && $type->estObligatoire()) {
                    throw new \InvalidArgumentException(\sprintf('%s : choisissez %s. Un choix n\'est peut-être plus proposé.', self::nomDoigt($doigt), mb_strtolower($type->libelle())));
                }
                $ongle[$type->cle()] = null === $option ? null : $this->copie($option);
                $supplement += $option?->getSupplementCentimes() ?? 0;
            }
            // Seconde couleur (pointe de la french, fin du dégradé, couleur du motif) : facultative, sans supplément.
            $couleur2 = $this->optionChoisie($choix['couleur2'] ?? null, TypeOptionPressOn::COULEUR);
            $ongle['couleur2'] = null === $couleur2 ? null : ['id' => $couleur2->getId(), 'nom' => $couleur2->getNom(), 'hex' => $couleur2->getCouleurHex()];
            $ongle['supplement'] = $supplement;
            $doigts[$doigt] = $ongle;
        }

        return new KitPressOn($doigts, $mainsDifferentes, \array_key_exists($teintePeau, self::TEINTES_PEAU) ? $teintePeau : '2');
    }

    /**
     * Kit d'un modèle de la collection ou d'une création sur devis : seulement les tailles (le design est celui du produit).
     *
     * @param array<string, int>   $tailles numéro de taille par doigt
     * @param array<string, mixed> $produit copie du produit (ProduitsPressOn)
     *
     * @throws \InvalidArgumentException message affichable
     */
    public function kitAuxTailles(array $tailles, bool $mainsDifferentes, array $produit): KitPressOn
    {
        $largeurs = $this->tailles();
        $doigts = [];
        foreach (self::DOIGTS as $doigt) {
            $numero = $tailles[$doigt] ?? null;
            if (null === $numero || !isset($largeurs[$numero])) {
                throw new \InvalidArgumentException('Une taille n\'est plus disponible : reprenez le choix des tailles.');
            }
            $doigts[$doigt] = ['taille' => $numero, 'largeur' => $largeurs[$numero]];
        }

        return new KitPressOn($doigts, $mainsDifferentes, '2', $produit);
    }

    private function optionChoisie(mixed $identifiant, TypeOptionPressOn $type): ?OptionPressOn
    {
        if (!\is_int($identifiant) && !(\is_string($identifiant) && ctype_digit($identifiant))) {
            return null;
        }
        $option = $this->options()[(int) $identifiant] ?? null;

        return null !== $option && $option->getType() === $type ? $option : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function copie(OptionPressOn $option): array
    {
        return array_filter([
            'id' => $option->getId(),
            'code' => $option->getCode(),
            'nom' => $option->getNom(),
            'hex' => $option->getCouleurHex(),
            'mm' => $option->getLongueurMm(),
            'image' => null === $option->getImage() ? null : $this->assets->getUrl(self::DOSSIER_MOTIFS.'/'.$option->getImage()),
            'supplement' => $option->getSupplementCentimes(),
        ], static fn (mixed $valeur): bool => null !== $valeur);
    }

    /**
     * @return array<int, OptionPressOn> options actives, par identifiant
     */
    private function options(): array
    {
        if (null === $this->options) {
            $this->options = [];
            foreach ($this->optionsRepository->findActives() as $option) {
                $this->options[(int) $option->getId()] = $option;
            }
        }

        return $this->options;
    }
}
