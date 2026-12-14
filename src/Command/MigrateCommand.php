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

#[AsCommand(name: 'migrate', description: 'Jalankan migration yang belum dijalankan')]
final class MigrateCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this->addOption('force', null, InputOption::VALUE_NONE, 'Izinkan dijalankan saat APP_ENV=production');
        $this->setHelp(<<<'HELP'
Menjalankan semua file di database/migrations yang belum tercatat di tabel `migrations`.

Contoh:
  php smile migrate
  php smile migrate --force   # wajib bila APP_ENV=production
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

        if ($application->isProduction() && $input->getOption('force') !== true) {
            $this->error($output, 'APP_ENV=production: jalankan ulang dengan --force.');

            return ExitCode::CONFIG;
        }

        try {
            $applied = $application->container()->get(Migrator::class)->run();
        } catch (Throwable $exception) {
            $this->error($output, 'Migration gagal: ' . $exception->getMessage());

            return ExitCode::DATABASE;
        }

        if ($applied === []) {
            $output->writeln('Tidak ada migration baru.');

            return ExitCode::SUCCESS;
        }

        foreach ($applied as $name) {
            $output->writeln('Dijalankan: ' . $name);
        }

        $output->writeln(sprintf('%d migration dijalankan.', count($applied)));

        return ExitCode::SUCCESS;
    }
}
