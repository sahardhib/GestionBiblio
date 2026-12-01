<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\EmpruntRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class MesEmpruntsController extends AbstractController
{
    #[Route('/mes-emprunts', name: 'app_emprunt_mes_emprunts', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function index(EmpruntRepository $empruntRepository): Response
    {
        $utilisateur = $this->getUser();

        if (!$utilisateur instanceof User) {
            throw $this->createAccessDeniedException('Vous devez être connecté pour consulter vos emprunts.');
        }

        return $this->render('emprunt/mes_emprunts.html.twig', [
            'emprunts' => $empruntRepository->findParEmprunteur($utilisateur),
        ]);
    }
}
