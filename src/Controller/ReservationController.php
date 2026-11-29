<?php

namespace App\Controller;

use App\Entity\Livre;
use App\Entity\Reservation;
use App\Entity\User;
use App\Repository\EmpruntRepository;
use App\Repository\ReservationRepository;
use App\Service\ReservationExpirationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class ReservationController extends AbstractController
{
    #[Route('/reservations', name: 'app_reservation_index', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function index(ReservationRepository $reservationRepository, ReservationExpirationService $expirationService): Response
    {
        $expirationService->expirerReservationsExpirees();

        $etudiant = $this->isGranted('ROLE_AGENT') ? null : $this->getUser();

        return $this->render('reservation/index.html.twig', [
            'reservations' => $reservationRepository->findAvecRelations($etudiant),
        ]);
    }

    #[Route('/livre/{id}/reserver', name: 'app_reservation_new', methods: ['POST'])]
    #[IsGranted('ROLE_ETUDIANT')]
    public function reserver(
        Request $request,
        Livre $livre,
        ReservationRepository $reservationRepository,
        EmpruntRepository $empruntRepository,
        EntityManagerInterface $entityManager,
        ReservationExpirationService $expirationService,
    ): Response {
        if (!$this->isCsrfTokenValid('reserver'.$livre->getId(), $request->getPayload()->getString('_token'))) {
            $this->addFlash('error', 'Jeton de sécurité invalide, veuillez réessayer.');

            return $this->redirectToRoute('app_livre_show', ['id' => $livre->getId()]);
        }

        $expirationService->expirerReservationsExpirees();

        $etudiant = $this->getUser();
        if (!$etudiant instanceof User) {
            throw $this->createAccessDeniedException('Seul un étudiant peut réserver un livre.');
        }

        if (null !== $reservationRepository->findActivePourLivreEtEtudiant($livre, $etudiant)) {
            $this->addFlash('warning', 'Vous avez déjà une réservation active pour ce livre.');

            return $this->redirectToRoute('app_livre_show', ['id' => $livre->getId()]);
        }

        if (null !== $empruntRepository->findDernierEmpruntPourLivreEtEmprunteur($livre, $etudiant)) {
            $this->addFlash('warning', 'Vous avez déjà emprunté ce livre et ne l’avez pas encore retourné.');

            return $this->redirectToRoute('app_livre_show', ['id' => $livre->getId()]);
        }

        $exemplaires = max(0, (int) $livre->getNbExemplaires());
        $empruntsEnCours = $empruntRepository->countEnCoursPourLivre($livre);
        $reservationsActives = $reservationRepository->countActivesPourLivre($livre);

        if ($empruntsEnCours + $reservationsActives >= $exemplaires) {
            $this->addFlash('error', 'Aucun exemplaire de ce livre n’est disponible pour une réservation.');

            return $this->redirectToRoute('app_livre_show', ['id' => $livre->getId()]);
        }

        $maintenant = new \DateTimeImmutable();

        $reservation = (new Reservation())
            ->setLivre($livre)
            ->setEtudiant($etudiant)
            ->setDateReservation($maintenant)
            ->setDateExpiration($maintenant->modify('+24 hours'));

        $entityManager->persist($reservation);
        $entityManager->flush();

        $this->addFlash('success', sprintf(
            'Le livre « %s » est réservé. La réservation expire le %s si l’emprunt n’est pas enregistré.',
            $livre->getTitre(),
            $reservation->getDateExpiration()->format('d/m/Y à H:i'),
        ));

        return $this->redirectToRoute('app_reservation_index');
    }

    #[Route('/reservation/{id}/annuler', name: 'app_reservation_annuler', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function annuler(Request $request, Reservation $reservation, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isGranted('ROLE_AGENT') && $reservation->getEtudiant() !== $this->getUser()) {
            throw $this->createAccessDeniedException('Vous ne pouvez pas annuler cette réservation.');
        }

        if (!$this->isCsrfTokenValid('annuler'.$reservation->getId(), $request->getPayload()->getString('_token'))) {
            $this->addFlash('error', 'Jeton de sécurité invalide, veuillez réessayer.');

            return $this->redirectToRoute('app_reservation_index');
        }

        if ($reservation->estActive()) {
            $reservation->annuler();
            $entityManager->flush();
            $this->addFlash('success', 'La réservation a été annulée.');
        }

        return $this->redirectToRoute('app_reservation_index');
    }
}
