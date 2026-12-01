<?php

namespace App\Service;

use App\Entity\Emprunt;
use Dompdf\Dompdf;
use Dompdf\Options;
use Twig\Environment;

final class EmpruntPdfGenerator
{
    public function __construct(private readonly Environment $twig)
    {
    }

    public function generate(Emprunt $emprunt): string
    {
        $dureeJours = null;
        if (null !== $emprunt->getDateEmprunt() && null !== $emprunt->getDateRetourPrevue()) {
            $dureeJours = $emprunt->getDateEmprunt()->diff($emprunt->getDateRetourPrevue())->days;
        }

        $html = $this->twig->render('emprunt/pdf.html.twig', [
            'emprunt' => $emprunt,
            'dureeJours' => $dureeJours,
            'genereLe' => new \DateTimeImmutable(),
        ]);

        $options = new Options();
        $options->setDefaultFont('DejaVu Sans');
        $options->setIsRemoteEnabled(false);
        $options->setIsHtml5ParserEnabled(true);
        $options->setChroot(\dirname(__DIR__, 2));

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return $dompdf->output();
    }
}
