<?php

namespace App\Controller;

use App\Entity\Emprunt;
use App\Entity\Reservation;
use App\Entity\User;
use App\Form\EmpruntType;
use App\Repository\EmpruntRepository;
use App\Repository\ReservationRepository;
use App\Service\ReservationExpirationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/emprunt')]
#[IsGranted('ROLE_AGENT')]
final class EmpruntController extends AbstractController
{
    #[Route(name: 'app_emprunt_index', methods: ['GET'])]
    public function index(EmpruntRepository $empruntRepository): Response
    {
        return $this->render('emprunt/index.html.twig', [
            'emprunts' => $empruntRepository->findAllAvecRelations(),
        ]);
    }

    #[Route('/en-cours', name: 'app_emprunt_en_cours', methods: ['GET'])]
    public function enCours(EmpruntRepository $empruntRepository): Response
    {
        return $this->render('emprunt/en_cours.html.twig', [
            'emprunts' => $empruntRepository->findEnCoursAvecRelations(),
        ]);
    }

    #[Route('/new', name: 'app_emprunt_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        EntityManagerInterface $entityManager,
        EmpruntRepository $empruntRepository,
        ReservationRepository $reservationRepository,
        ReservationExpirationService $expirationService,
    ): Response {
        $expirationService->expirerReservationsExpirees();

        $reservations = $reservationRepository->findAvecRelations(null, Reservation::STATUT_ACTIVE);
        $form = $this->createForm(EmpruntType::class, null, ['reservations' => $reservations]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $expirationService->expirerReservationsExpirees();

            /** @var Reservation|null $reservation */
            $reservation = $form->get('reservation')->getData();
            $dureeJours = max(1, (int) $form->get('dureeJours')->getData());

            if (null === $reservation || !$reservation->estActive() || $reservation->estExpiree()) {
                $this->addFlash('error', 'Cette réservation n’est plus active. Choisissez-en une autre.');

                return $this->redirectToRoute('app_emprunt_new');
            }

            $livre = $reservation->getLivre();
            $etudiant = $reservation->getEtudiant();

            if (null === $livre || null === $etudiant) {
                $this->addFlash('error', 'La réservation est incomplète et ne peut pas être honorée.');

                return $this->redirectToRoute('app_emprunt_new');
            }

            if (null !== $empruntRepository->findDernierEmpruntPourLivreEtEmprunteur($livre, $etudiant)) {
                $this->addFlash('warning', 'Cet étudiant a déjà un emprunt en cours pour ce livre.');

                return $this->redirectToRoute('app_emprunt_new');
            }

            $compteurs = $empruntRepository->countEnCoursParLivre();
            $empruntsEnCours = $compteurs[$livre->getId()] ?? 0;

            if ($empruntsEnCours >= (int) $livre->getNbExemplaires()) {
                $this->addFlash('error', 'Aucun exemplaire de ce livre n’est disponible actuellement.');

                return $this->redirectToRoute('app_emprunt_new');
            }

            $agent = $this->getUser();
            if (!$agent instanceof User) {
                throw $this->createAccessDeniedException('Seul un agent peut enregistrer un emprunt.');
            }

            $maintenant = new \DateTimeImmutable();

            $emprunt = (new Emprunt())
                ->setLivre($livre)
                ->setEmprunteur($etudiant)
                ->setAgent($agent)
                ->setDateEmprunt($maintenant)
                ->setDateRetourPrevue($maintenant->modify(sprintf('+%d days', $dureeJours)));

            $reservation->honorer();

            $entityManager->persist($emprunt);
            $entityManager->flush();

            $this->addFlash('success', sprintf(
                'Emprunt de « %s » enregistré pour %s. Retour prévu le %s.',
                $livre->getTitre(),
                $etudiant->getNomComplet(),
                $emprunt->getDateRetourPrevue()->format('d/m/Y'),
            ));

            return $this->redirectToRoute('app_emprunt_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('emprunt/new.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/{id}/retour', name: 'app_emprunt_retour', methods: ['POST'])]
    public function retour(Request $request, Emprunt $emprunt, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isCsrfTokenValid('retour'.$emprunt->getId(), $request->getPayload()->getString('_token'))) {
            $this->addFlash('error', 'Jeton de sécurité invalide, veuillez réessayer.');

            return $this->redirectToRoute('app_emprunt_en_cours');
        }

        if (!$emprunt->estEnCours()) {
            $this->addFlash('warning', 'Cet emprunt a déjà été retourné.');

            return $this->redirectToRoute('app_emprunt_en_cours');
        }

        $emprunt->enregistrerRetour();
        $entityManager->flush();

        $this->addFlash('success', sprintf(
            'Le retour de « %s » par %s a été enregistré.',
            $emprunt->getLivre()?->getTitre() ?? 'ce livre',
            $emprunt->getEmprunteur()?->getNomComplet() ?? 'cet étudiant',
        ));

        return $this->redirectToRoute('app_emprunt_en_cours');
    }
}
