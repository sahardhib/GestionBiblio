<?php

namespace App\Controller;

use App\Entity\Emprunt;
use App\Entity\User;
use App\Service\EmpruntPdfGenerator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\String\Slugger\SluggerInterface;

final class EmpruntPdfController extends AbstractController
{
    #[Route('/emprunt/{id}/pdf', name: 'app_emprunt_pdf', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function download(
        Emprunt $emprunt,
        EmpruntPdfGenerator $pdfGenerator,
        SluggerInterface $slugger,
    ): Response {
        $utilisateur = $this->getUser();

        if (!$utilisateur instanceof User) {
            throw $this->createAccessDeniedException('Vous devez être connecté pour télécharger ce document.');
        }

        $estEmprunteur = $emprunt->getEmprunteur()?->getId() === $utilisateur->getId();

        if (!$this->isGranted('ROLE_AGENT') && !$estEmprunteur) {
            throw $this->createAccessDeniedException('Vous ne pouvez pas télécharger ce reçu d\'emprunt.');
        }

        $titre = $emprunt->getLivre()?->getTitre() ?? 'livre';
        $slug = strtolower($slugger->slug($titre)->toString());
        $nomFichier = sprintf('emprunt-%d-%s.pdf', $emprunt->getId(), $slug);

        $response = new Response($pdfGenerator->generate($emprunt));
        $response->headers->set('Content-Type', 'application/pdf');
        $response->headers->set(
            'Content-Disposition',
            $response->headers->makeDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $nomFichier),
        );

        return $response;
    }
}
