<?php

declare(strict_types=1);

namespace App\Service\Boutique;

use App\Entity\Client;
use App\Entity\DemandeDevis;
use App\Enum\StatutDevis;
use App\Repository\DemandeDevisRepository;
use App\Service\Media\OptimiseurPhoto;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Demandes de devis d'après une photo d'inspiration : enregistrement (photos ré-encodées, sans métadonnées,
 * hors du dossier public), réponse de la prothésiste, expiration et effacement (RGPD).
 */
final class DemandesDevis
{
    /** Extension enregistrée selon le type réel du fichier (jamais le nom envoyé par le navigateur). */
    private const EXTENSIONS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly DemandeDevisRepository $demandes,
        private readonly OptimiseurPhoto $optimiseur,
        private readonly NotificationsDevis $notifications,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
        /** Hors de public/ : une photo ne se lit qu'avec le jeton de la demande. Un dossier par environnement (les tests n'écrivent pas chez la prod). */
        #[Autowire('%kernel.project_dir%/var/devis/%kernel.environment%')] private readonly string $dossier,
    ) {
    }

    /**
     * @param list<UploadedFile> $photos déjà validées (type, taille, nombre) par le formulaire
     */
    public function creer(?Client $cliente, string $prenom, string $nom, string $email, ?string $telephone, string $description, array $photos): DemandeDevis
    {
        $demande = new DemandeDevis($cliente, $prenom, $nom, $email, $telephone, $description, $this->clock->now());
        $dossier = $this->dossierDe($demande);
        (new Filesystem())->mkdir($dossier, 0o750);

        try {
            foreach (array_slice($photos, 0, DemandeDevis::PHOTOS_MAX) as $numero => $photo) {
                $extension = self::EXTENSIONS[(string) $photo->getMimeType()] ?? throw new \InvalidArgumentException('Formats acceptés : JPEG, PNG ou WebP.');
                $nom = \sprintf('%d-%s.%s', $numero + 1, bin2hex(random_bytes(6)), $extension);
                $photo->move($dossier, $nom);
                $this->optimiseur->optimiser($dossier.'/'.$nom);
                $demande->ajouterPhoto($nom);
            }

            $this->entityManager->persist($demande);
            $this->entityManager->flush();
        } catch (\Throwable $erreur) {
            (new Filesystem())->remove($dossier);

            throw $erreur;
        }

        $this->logger->notice('Demande de devis press-on reçue.', ['demande' => $demande->getId()]);
        $this->notifications->recue($demande);

        return $demande;
    }

    public function proposer(DemandeDevis $demande, int $prixCentimes, ?string $reponse, string $auteur): void
    {
        $demande->proposer($prixCentimes, $reponse, $this->clock->now());
        $this->entityManager->flush();
        $this->logger->notice('Devis press-on proposé.', ['demande' => $demande->getId(), 'par' => $auteur]);
        $this->notifications->proposee($demande);
    }

    public function refuser(DemandeDevis $demande, ?string $reponse, string $auteur): void
    {
        $demande->refuser($reponse, $this->clock->now());
        $this->entityManager->flush();
        $this->logger->notice('Demande de devis press-on refusée.', ['demande' => $demande->getId(), 'par' => $auteur]);
        $this->notifications->refusee($demande);
    }

    /**
     * Chemin d'une photo de la demande (numéro à partir de 1), ou null si elle n'existe pas.
     */
    public function cheminPhoto(DemandeDevis $demande, int $numero): ?string
    {
        $fichier = $demande->getPhotos()[$numero - 1] ?? null;
        if (null === $fichier) {
            return null;
        }
        $chemin = $this->dossierDe($demande).'/'.basename($fichier);

        return is_file($chemin) ? $chemin : null;
    }

    /** Suppression définitive (demande non commandée) : la fiche et les photos. */
    public function supprimer(DemandeDevis $demande): void
    {
        (new Filesystem())->remove($this->dossierDe($demande));
        $this->entityManager->remove($demande);
    }

    /** Effacement de l'identité et des photos ; la demande reste liée à sa commande (comptabilité). */
    public function anonymiser(DemandeDevis $demande): void
    {
        (new Filesystem())->remove($this->dossierDe($demande));
        $demande->anonymiser($this->clock->now());
    }

    /**
     * Droit à l'effacement (compte ou fiche supprimés) : demandes non commandées supprimées avec leurs photos,
     * demandes commandées anonymisées (elles restent liées à la commande). Le flush revient à l'appelant.
     */
    public function effacerPourClient(Client $cliente): void
    {
        foreach ($this->demandes->findPourClient($cliente) as $demande) {
            StatutDevis::COMMANDEE === $demande->getStatut() ? $this->anonymiser($demande) : $this->supprimer($demande);
        }
    }

    /**
     * Droit d'accès (export JSON de l'espace cliente).
     *
     * @return list<array<string, mixed>>
     */
    public function exporter(Client $cliente): array
    {
        return array_map(static fn (DemandeDevis $d): array => [
            'reference' => $d->getReference(),
            'date' => $d->getCreeLe()->format(\DATE_ATOM),
            'statut' => $d->getStatut()->libelle(),
            'prenom' => $d->getPrenom(),
            'nom' => $d->getNom(),
            'email' => $d->getEmail(),
            'telephone' => $d->getTelephone(),
            'description' => $d->getDescription(),
            'nombre_de_photos' => \count($d->getPhotos()),
            'prix_propose_euros' => null === $d->getPrixCentimes() ? null : $d->getPrixCentimes() / 100,
            'reponse' => $d->getReponse(),
        ], $this->demandes->findPourClient($cliente));
    }

    private function dossierDe(DemandeDevis $demande): string
    {
        return $this->dossier.'/'.$demande->getJeton();
    }
}
