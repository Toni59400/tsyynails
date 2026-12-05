<?php

declare(strict_types=1);

namespace App\Service\Boutique;

use App\Entity\DemandeDevis;
use App\Service\Reservation\CoordonneesCliente;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Formulaire de demande de devis : coordonnées, description et 1 à 3 photos d'inspiration.
 * Minimisation : le téléphone est facultatif (réponse par email).
 */
final class SaisieDemandeDevis
{
    #[Assert\NotBlank(message: 'Indiquez votre prénom.')]
    #[Assert\Length(max: 100)]
    public string $prenom = '';

    #[Assert\NotBlank(message: 'Indiquez votre nom.')]
    #[Assert\Length(max: 100)]
    public string $nom = '';

    #[Assert\NotBlank(message: 'Indiquez votre adresse email : ma réponse vous y sera envoyée.')]
    #[Assert\Email(message: 'Adresse email invalide.')]
    #[Assert\Length(max: 180)]
    public string $email = '';

    #[Assert\Callback([CoordonneesCliente::class, 'validerTelephone'])]
    public string $telephone = '';

    #[Assert\NotBlank(message: 'Décrivez en quelques mots ce que vous aimeriez.')]
    #[Assert\Length(min: 10, max: 1500, minMessage: 'Quelques mots de plus, s\'il vous plaît ({{ limit }} caractères au moins).', maxMessage: '{{ limit }} caractères au maximum.')]
    public string $description = '';

    /** @var list<UploadedFile> */
    #[Assert\Count(min: 1, max: DemandeDevis::PHOTOS_MAX, minMessage: 'Ajoutez au moins une photo d\'inspiration.', maxMessage: '{{ limit }} photos au maximum.')]
    #[Assert\All([
        new Assert\Image(
            maxSize: '8M',
            mimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
            mimeTypesMessage: 'Formats acceptés : JPEG, PNG ou WebP (les captures d\'écran et photos de téléphone conviennent).',
            maxSizeMessage: 'Photo trop lourde ({{ limit }} {{ suffix }} au maximum).',
        ),
    ])]
    public array $photos = [];
}
