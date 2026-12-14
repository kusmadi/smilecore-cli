<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Cli\Project\Bootstrapper;
use SmileCore\Cli\Support\ExitCode;
use SmileCore\Database\Migration\Migrator;
use SmileCore\Exception\SmileException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

#[AsCommand(name: 'migrate:rollback', description: 'Batalkan migration terakhir (destruktif)')]
final class MigrateRollbackCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this
            ->addOption('step', null, InputOption::VALUE_REQUIRED, 'Jumlah migration terakhir yang dibatalkan', '1')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Izinkan dijalankan saat APP_ENV bukan local')
            ->setHelp(<<<'HELP'
Membatalkan migration terbaru (memanggil down() dan menghapus catatannya).
Di luar APP_ENV=local, perintah ini menolak berjalan tanpa --force.

Contoh:
  php smile migrate:rollback
  php smile migrate:rollback --step=3
HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $basePath = $this->projectBasePath($output);

        if ($basePath === null) {
            return ExitCode::CONFIG;
        }

        try {
            $application = (new Bootstrapper())->boot($basePath);
        } catch (SmileException $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::CONFIG;
        }

        if ($application->environment() !== 'local' && $input->getOption('force') !== true) {
            $this->error($output, sprintf(
                'APP_ENV=%s: migrate:rollback destruktif. Jalankan ulang dengan --force.',
                $application->environment(),
            ));

            return ExitCode::CONFIG;
        }

        $steps = (int) $input->getOption('step');

        if ($steps < 1) {
            $this->error($output, '--step minimal 1.');

            return ExitCode::USAGE;
        }

        try {
            $rolledBack = $application->container()->get(Migrator::class)->rollback($steps);
        } catch (Throwable $exception) {
            $this->error($output, 'Rollback gagal: ' . $exception->getMessage());

            return ExitCode::DATABASE;
        }

        if ($rolledBack === []) {
            $output->writeln('Tidak ada migration untuk dibatalkan.');

            return ExitCode::SUCCESS;
        }

        foreach ($rolledBack as $name) {
            $output->writeln('Dibatalkan: ' . $name);
        }

        return ExitCode::SUCCESS;
    }
}
