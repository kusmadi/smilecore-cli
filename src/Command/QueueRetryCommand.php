<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Cli\Project\Bootstrapper;
use SmileCore\Cli\Support\ExitCode;
use SmileCore\Queue\QueueManager;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

#[AsCommand(name: 'queue:retry', description: 'Masukkan kembali job queue yang gagal')]
final class QueueRetryCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this
            ->addArgument('id', InputArgument::OPTIONAL, 'ID job gagal')
            ->addOption('all', null, InputOption::VALUE_NONE, 'Masukkan kembali semua job gagal (maksimal 100)');
        $this->setHelp(<<<'HELP'
Contoh:
  php smile queue:failed
  php smile queue:retry 12
  php smile queue:retry --all
HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $basePath = $this->projectBasePath($output);

        if ($basePath === null) {
            return ExitCode::CONFIG;
        }

        $id = $input->getArgument('id');
        $all = $input->getOption('all') === true;

        if ($all === ($id !== null)) {
            $this->error($output, 'Gunakan salah satu: queue:retry <id> atau queue:retry --all.');

            return ExitCode::USAGE;
        }

        if (is_string($id) && preg_match('/^\d{1,10}$/', $id) !== 1) {
            $this->error($output, 'ID job harus angka.');

            return ExitCode::USAGE;
        }

        try {
            $application = (new Bootstrapper())->boot($basePath);
            $manager = $application->container()->get(QueueManager::class);
        } catch (Throwable $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::CONFIG;
        }

        if (!$manager instanceof QueueManager) {
            $this->error($output, 'Binding queue tidak valid.');

            return ExitCode::CONFIG;
        }

        try {
            $count = $manager->retryFailed($all ? null : (int) $id);
        } catch (Throwable $exception) {
            $this->error($output, 'Retry gagal: ' . $exception->getMessage());

            return ExitCode::DATABASE;
        }

        if ($count === 0) {
            $this->error($output, $all ? 'Tidak ada job gagal.' : sprintf('Job gagal dengan id %s tidak ditemukan.', (string) $id));

            return $all ? ExitCode::SUCCESS : ExitCode::NOT_FOUND;
        }

        $output->writeln(sprintf('%d job dimasukkan kembali ke antrean.', $count));

        return ExitCode::SUCCESS;
    }
}
