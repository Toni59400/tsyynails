<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\DemandeDevis;
use App\Entity\User;
use App\Form\DemandeDevisType;
use App\Repository\DemandeDevisRepository;
use App\Service\Boutique\DemandesDevis;
use App\Service\Boutique\SaisieDemandeDevis;
use App\Service\Boutique\TarificationBoutique;
use App\Service\Compte\ComptesClientes;
use App\Service\Reservation\CoordonneesCliente;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Demande de devis d'après une photo d'inspiration : formulaire, page de la demande (réponse, prix, commande)
 * et photos, servies seulement à qui a le jeton de la demande (la cliente, par le lien de ses emails, et l'admin).
 */
#[Route('/press-on/devis')]
final class DevisPressOnController extends AbstractController
{
    public function __construct(
        private readonly DemandesDevis $service,
        private readonly DemandeDevisRepository $demandes,
        private readonly TarificationBoutique $tarification,
        private readonly ComptesClientes $comptes,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {
    }

    #[Route('', name: 'app_boutique_devis', methods: ['GET', 'POST'])]
    public function demande(Request $request, #[Autowire(service: 'limiter.demande_devis')] RateLimiterFactory $limiteur): Response
    {
        if (!$this->tarification->boutiqueOuverte() && !$this->isGranted(User::ROLE_ADMIN)) {
            throw new NotFoundHttpException('Boutique fermée.');
        }

        $saisie = new SaisieDemandeDevis();
        $user = $this->getUser();
        $cliente = $user instanceof User ? $this->comptes->ficheDe($user) : null;
        if (null !== $cliente) {
            $saisie->prenom = $cliente->getPrenom();
            $saisie->nom = $cliente->getNom();
            $saisie->telephone = (string) $cliente->getTelephone();
        }
        if ($user instanceof User) {
            $saisie->email = $user->getEmail();
        }

        $formulaire = $this->createForm(DemandeDevisType::class, $saisie);
        $formulaire->handleRequest($request);
        if ($formulaire->isSubmitted() && $formulaire->isValid()) {
            if (!$limiteur->create($request->getClientIp())->consume()->isAccepted()) {
                $this->addFlash('erreur', 'Trop de demandes depuis votre connexion. Réessayez dans une heure ou écrivez-moi.');

                return $this->redirectToRoute('app_boutique_devis');
            }

            try {
                $demande = $this->service->creer(
                    $cliente,
                    $saisie->prenom,
                    $saisie->nom,
                    $saisie->email,
                    CoordonneesCliente::normaliserTelephone($saisie->telephone),
                    $saisie->description,
                    $saisie->photos,
                );
            } catch (\Throwable $erreur) {
                $this->logger->error('Demande de devis impossible.', ['erreur' => $erreur->getMessage()]);
                $this->addFlash('erreur', 'Votre demande n\'a pas pu être enregistrée. Réessayez avec d\'autres photos, ou écrivez-moi.');

                return $this->redirectToRoute('app_boutique_devis');
            }

            return $this->redirectToRoute('app_boutique_devis_suivi', ['jeton' => $demande->getJeton()]);
        }

        return $this->render('boutique/devis.html.twig', [
            'formulaire' => $formulaire,
            'ouverte' => $this->tarification->boutiqueOuverte(),
        ], new Response(status: $formulaire->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    /** Page de la demande (lien des emails) : en attente, prix proposé avec le bouton « Commander », ou refus. */
    #[Route('/{jeton<[A-Za-z0-9_-]{22}>}', name: 'app_boutique_devis_suivi', methods: ['GET'])]
    public function suivi(string $jeton): Response
    {
        $demande = $this->demandeParJeton($jeton);

        return $this->render('boutique/devis_suivi.html.twig', [
            'demande' => $demande,
            'commandable' => $demande->estCommandable($this->clock->now()) && $this->tarification->boutiqueOuverte(),
        ]);
    }

    #[Route('/{jeton<[A-Za-z0-9_-]{22}>}/photo/{numero<[1-3]>}', name: 'app_boutique_devis_photo', methods: ['GET'])]
    public function photo(string $jeton, int $numero): Response
    {
        $chemin = $this->service->cheminPhoto($this->demandeParJeton($jeton), $numero) ?? throw $this->createNotFoundException();

        $reponse = new BinaryFileResponse($chemin, headers: ['X-Robots-Tag' => 'noindex, nofollow']);
        $reponse->setPrivate();
        $reponse->setMaxAge(3600);
        $reponse->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE, 'inspiration-'.$numero.'.'.pathinfo($chemin, \PATHINFO_EXTENSION));

        return $reponse;
    }

    private function demandeParJeton(string $jeton): DemandeDevis
    {
        $demande = $this->demandes->findOneBy(['jeton' => $jeton]);
        if (null === $demande || null !== $demande->getAnonymiseeLe()) {
            throw $this->createNotFoundException('Demande introuvable.');
        }

        return $demande;
    }
}
