<?php

namespace App\Command;

use App\Service\ReservationExpirationService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:reservations:expirer',
    description: 'Expire les réservations qui n ont pas été honorées dans les 24 h.',
)]
final class ExpirerReservationsCommand extends Command
{
    public function __construct(
        private readonly ReservationExpirationService $expirationService,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $nombre = $this->expirationService->expirerReservationsExpirees();

        $io->success(sprintf('%d réservation(s) expirée(s).', $nombre));

        return Command::SUCCESS;
    }
}
