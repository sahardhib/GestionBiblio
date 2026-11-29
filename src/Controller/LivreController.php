<?php

namespace App\Controller;

use App\Entity\Livre;
use App\Entity\User;
use App\Form\LivreType;
use App\Repository\AuteurRepository;
use App\Repository\CategorieRepository;
use App\Repository\EditeurRepository;
use App\Repository\EmpruntRepository;
use App\Repository\LivreRepository;
use App\Repository\ReservationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/livre')]
final class LivreController extends AbstractController
{
    #[Route(name: 'app_livre_index', methods: ['GET'])]
    public function index(
        Request $request,
        LivreRepository $livreRepository,
        EmpruntRepository $empruntRepository,
        ReservationRepository $reservationRepository,
        CategorieRepository $categorieRepository,
        AuteurRepository $auteurRepository,
        EditeurRepository $editeurRepository,
    ): Response {
        $titre = trim((string) $request->query->get('titre', ''));
        $categorieId = $request->query->getInt('categorie');
        $auteurId = $request->query->getInt('auteur');
        $editeurId = $request->query->getInt('editeur');

        $categorie = $categorieId > 0 ? $categorieRepository->find($categorieId) : null;
        $auteur = $auteurId > 0 ? $auteurRepository->find($auteurId) : null;
        $editeur = $editeurId > 0 ? $editeurRepository->find($editeurId) : null;

        $livres = $livreRepository->findAvecFiltres(
            '' !== $titre ? $titre : null,
            $categorie,
            $auteur,
            $editeur,
        );

        $compteurs = $empruntRepository->countEnCoursParLivre();
        foreach ($livres as $livre) {
            $livre->setNbEmpruntsEnCours($compteurs[$livre->getId()] ?? 0);
        }

        $reservationsActives = [];
        $utilisateur = $this->getUser();
        if ($utilisateur instanceof User && $utilisateur->estEtudiant()) {
            foreach ($reservationRepository->findActivesPourEtudiant($utilisateur) as $reservation) {
                $livreId = $reservation->getLivre()?->getId();
                if (null !== $livreId) {
                    $reservationsActives[$livreId] = true;
                }
            }
        }

        return $this->render('livre/index.html.twig', [
            'livres' => $livres,
            'categories' => $categorieRepository->findBy([], ['designation' => 'ASC']),
            'auteurs' => $auteurRepository->findBy([], ['nom' => 'ASC', 'prenom' => 'ASC']),
            'editeurs' => $editeurRepository->findBy([], ['nom' => 'ASC']),
            'reservationsActives' => $reservationsActives,
            'filtres' => [
                'titre' => $titre,
                'categorie' => $categorieId,
                'auteur' => $auteurId,
                'editeur' => $editeurId,
            ],
        ]);
    }

    #[Route('/new', name: 'app_livre_new', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_AGENT')]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $livre = new Livre();
        $form = $this->createForm(LivreType::class, $livre);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($livre);
            $entityManager->flush();

            return $this->redirectToRoute('app_livre_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('livre/new.html.twig', [
            'livre' => $livre,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_livre_show', methods: ['GET'])]
    public function show(
        Livre $livre,
        EmpruntRepository $empruntRepository,
        ReservationRepository $reservationRepository,
    ): Response {
        $compteurs = $empruntRepository->countEnCoursParLivre();
        $livre->setNbEmpruntsEnCours($compteurs[$livre->getId()] ?? 0);

        $reservationActive = false;
        $utilisateur = $this->getUser();
        if ($utilisateur instanceof User && $utilisateur->estEtudiant()) {
            $reservationActive = null !== $reservationRepository->findActivePourLivreEtEtudiant($livre, $utilisateur);
        }

        return $this->render('livre/show.html.twig', [
            'livre' => $livre,
            'reservationActive' => $reservationActive,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_livre_edit', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_AGENT')]
    public function edit(Request $request, Livre $livre, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(LivreType::class, $livre);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            return $this->redirectToRoute('app_livre_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('livre/edit.html.twig', [
            'livre' => $livre,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_livre_delete', methods: ['POST'])]
    #[IsGranted('ROLE_AGENT')]
    public function delete(Request $request, Livre $livre, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete'.$livre->getId(), $request->getPayload()->getString('_token'))) {
            $entityManager->remove($livre);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_livre_index', [], Response::HTTP_SEE_OTHER);
    }
}
