<?php

declare(strict_types=1);

namespace App\Service\Boutique;

use App\Enum\ModeLivraison;
use App\Service\Reservation\CoordonneesCliente;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Saisie du récapitulatif de commande. Minimisation : l'adresse n'est demandée que pour la livraison à domicile.
 */
final class CoordonneesCommande
{
    #[Assert\NotBlank(message: 'Indiquez votre prénom.')]
    #[Assert\Length(max: 100)]
    public string $prenom = '';

    #[Assert\NotBlank(message: 'Indiquez votre nom.')]
    #[Assert\Length(max: 100)]
    public string $nom = '';

    /** Le transporteur prévient de l'arrivée du colis par SMS. */
    #[Assert\NotBlank(message: 'Indiquez votre numéro de téléphone.')]
    #[Assert\Callback([CoordonneesCliente::class, 'validerTelephone'])]
    public string $telephone = '';

    #[Assert\NotBlank(message: 'Indiquez votre adresse email pour recevoir la confirmation et le suivi.')]
    #[Assert\Email(message: 'Adresse email invalide.')]
    #[Assert\Length(max: 180)]
    public string $email = '';

    #[Assert\NotNull(message: 'Choisissez un mode de livraison.')]
    public ?ModeLivraison $modeLivraison = null;

    #[Assert\Length(max: 150)]
    public ?string $adresseLigne1 = null;

    #[Assert\Length(max: 150)]
    public ?string $adresseLigne2 = null;

    #[Assert\Length(max: 10)]
    public ?string $codePostal = null;

    #[Assert\Length(max: 100)]
    public ?string $ville = null;

    /** Point relais choisi dans la liste (vérifié contre la dernière recherche gardée en session). */
    #[Assert\Regex(pattern: '/^\d{1,12}$/', message: 'Choisissez votre point relais dans la liste.')]
    public ?string $pointRelaisId = null;

    #[Assert\Range(min: 0, max: 50)]
    public int $padsSupplementaires = 0;

    #[Assert\Range(min: 0, max: 50)]
    public int $kitsSupplementaires = 0;

    #[Assert\Length(max: 500, maxMessage: 'Message trop long ({{ limit }} caractères au maximum).')]
    public ?string $noteCliente = null;

    #[Assert\IsTrue(message: 'Vous devez accepter les conditions de vente.')]
    public bool $accepteConditions = false;

    /** Produit fabriqué sur mesure : pas de droit de rétractation (article L221-28 3° du Code de la consommation). */
    #[Assert\IsTrue(message: 'Cochez cette case : vos press-on sont fabriqués sur mesure, ils ne peuvent être ni repris ni échangés.')]
    public bool $accepteSurMesure = false;

    #[Assert\Callback]
    public function validerAdresse(ExecutionContextInterface $contexte): void
    {
        if (ModeLivraison::DOMICILE === $this->modeLivraison) {
            foreach (['adresseLigne1' => 'Indiquez votre adresse.', 'ville' => 'Indiquez votre ville.'] as $champ => $message) {
                if (null === $this->{$champ} || '' === trim($this->{$champ})) {
                    $contexte->buildViolation($message)->atPath($champ)->addViolation();
                }
            }
            if (!preg_match('/^\d{5}$/', trim((string) $this->codePostal))) {
                $contexte->buildViolation('Code postal à 5 chiffres (livraison en France métropolitaine).')->atPath('codePostal')->addViolation();
            }
        }
        if (ModeLivraison::POINT_RELAIS === $this->modeLivraison && null === $this->pointRelaisId) {
            $contexte->buildViolation('Choisissez votre point relais dans la liste.')->atPath('pointRelaisId')->addViolation();
        }
    }
}
