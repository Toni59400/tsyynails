<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\Evenement;
use App\Entity\HoraireOuverture;
use App\Entity\Indisponibilite;
use App\Repository\EvenementRepository;
use App\Repository\HoraireOuvertureRepository;
use App\Repository\IndisponibiliteRepository;
use App\Repository\PrestationRepository;
use App\Service\Fidelite\ProgrammeFidelite;
use App\Service\Planning\CalculateurCreneaux;
use Psr\Clock\ClockInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * Horaires, fermetures et événements affichés sur le site (pied de page, infos pratiques, accueil).
 */
final class PlanningExtension
{
    public function __construct(
        private readonly HoraireOuvertureRepository $horaires,
        private readonly IndisponibiliteRepository $indisponibilites,
        private readonly EvenementRepository $evenements,
        private readonly PrestationRepository $prestations,
        private readonly CalculateurCreneaux $calculateur,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * Premier créneau libre pour la prestation la plus courte (pastille « Prochain créneau libre » de l'accueil) :
     * mêmes règles que la réservation en ligne (horaires, congés, délai minimal, horizon standard). Null si complet.
     */
    #[AsTwigFunction('prochain_creneau')]
    public function prochainCreneau(): ?\DateTimeImmutable
    {
        $plusCourte = null;
        foreach ($this->prestations->findActives() as $prestation) {
            if (null === $plusCourte || $prestation->getDureeMinutes() < $plusCourte->getDureeMinutes()) {
                $plusCourte = $prestation;
            }
        }
        if (null === $plusCourte) {
            return null;
        }

        $creneaux = $this->calculateur->creneauxParJour($plusCourte, $this->clock->now(), ProgrammeFidelite::HORIZON_STANDARD_JOURS);
        foreach ($creneaux as $duJour) {
            if ([] !== $duJour) {
                return $duJour[0];
            }
        }

        return null;
    }

    /**
     * Les 7 jours de la semaine, du lundi au dimanche ; une liste de plages vide = fermé.
     *
     * @return list<array{jour: string, plages: list<HoraireOuverture>}>
     */
    #[AsTwigFunction('horaires_semaine')]
    public function horairesSemaine(): array
    {
        $parJour = [];
        foreach ($this->horaires->findToutesOrdonnees() as $horaire) {
            $parJour[$horaire->getJourSemaine()][] = $horaire;
        }

        $semaine = [];
        foreach (HoraireOuverture::JOURS as $numero => $jour) {
            $semaine[] = ['jour' => $jour, 'plages' => $parJour[$numero] ?? []];
        }

        return $semaine;
    }

    /**
     * Événements publiés pas encore terminés (encart « Prochain événement » de l'accueil, llms.txt).
     *
     * @return list<Evenement>
     */
    #[AsTwigFunction('evenements_a_venir')]
    public function evenementsAVenir(int $limite = 3): array
    {
        return $this->evenements->findAVenir($this->clock->now(), $limite);
    }

    /**
     * Congés et fermetures des prochaines semaines, pour prévenir la clientèle.
     *
     * @return list<Indisponibilite>
     */
    #[AsTwigFunction('fermetures_a_venir')]
    public function fermeturesAVenir(int $semaines = 8): array
    {
        $maintenant = $this->clock->now();

        return array_values(array_filter(
            $this->indisponibilites->findChevauchant($maintenant, $maintenant->modify(\sprintf('+%d weeks', $semaines))),
            // Seules les fermetures d'au moins une demi-journée intéressent la clientèle.
            static fn (Indisponibilite $i): bool => $i->getFin()->getTimestamp() - $i->getDebut()->getTimestamp() >= 4 * 3600,
        ));
    }
}
