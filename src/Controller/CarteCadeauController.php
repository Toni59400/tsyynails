<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\CarteCadeau;
use App\Entity\User;
use App\Repository\CarteCadeauRepository;
use App\Service\CarteCadeau\CartesCadeaux;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Page ouverte par le QR code d'une carte cadeau : montant, solde et validité pour la cliente ;
 * activation à la vente (ou annulation) pour la prothésiste connectée à l'admin.
 */
final class CarteCadeauController extends AbstractController
{
    public function __construct(
        private readonly CarteCadeauRepository $cartes,
        private readonly CartesCadeaux $cartesCadeaux,
        private readonly ClockInterface $clock,
        #[Autowire(service: 'limiter.carte_cadeau')] private readonly RateLimiterFactory $limiteur,
    ) {
    }

    #[Route('/carte-cadeau/{code<[A-Za-z0-9]{12}>}', name: 'app_carte_cadeau', methods: ['GET', 'POST'])]
    public function voir(string $code, Request $request): Response
    {
        $admin = $this->isGranted(User::ROLE_ADMIN);
        // Contre l'essai de codes au hasard (déjà quasi impossible : 31^12 combinaisons).
        if (!$admin && !$this->limiteur->create($request->getClientIp())->consume()->isAccepted()) {
            return new Response('Trop de consultations : réessayez dans une heure.', Response::HTTP_TOO_MANY_REQUESTS);
        }

        $carte = $this->cartes->findParCode($code);
        if (!$carte instanceof CarteCadeau) {
            throw $this->createNotFoundException();
        }

        if ($request->isMethod('POST')) {
            return $this->agir($carte, $request);
        }

        $reponse = $this->render('site/carte_cadeau.html.twig', [
            'carte' => $carte,
            'statut' => $carte->statut($this->clock->now()),
            'solde' => $this->cartes->solde($carte),
            'admin' => $admin,
        ]);
        $reponse->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $reponse;
    }

    private function agir(CarteCadeau $carte, Request $request): Response
    {
        $this->denyAccessUnlessGranted(User::ROLE_ADMIN);
        if (!$this->isCsrfTokenValid('carte_cadeau_'.$carte->getCode(), $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        /** @var User $user */
        $user = $this->getUser();
        try {
            if ('annuler' === $request->request->getString('action')) {
                $this->cartesCadeaux->annuler($carte, $user->getUserIdentifier());
                $this->addFlash('succes', 'Carte annulée : elle n\'est plus utilisable.');
            } else {
                $this->cartesCadeaux->activer($carte, $user->getUserIdentifier());
                $this->addFlash('succes', 'Carte activée : valable jusqu\'au '.$carte->getExpireLe()?->format('d/m/Y').'.');
            }
        } catch (\LogicException $erreur) {
            $this->addFlash('erreur', $erreur->getMessage());
        }

        return $this->redirectToRoute('app_carte_cadeau', ['code' => $carte->getCode()]);
    }
}
