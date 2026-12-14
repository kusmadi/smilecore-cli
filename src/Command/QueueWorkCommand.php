<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Cli\Project\Bootstrapper;
use SmileCore\Cli\Support\ExitCode;
use SmileCore\Queue\QueueManager;
use SmileCore\Queue\Worker;
use SmileCore\Queue\WorkSummary;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

#[AsCommand(name: 'queue:work', description: 'Proses job antrean (cron-friendly, berhenti sendiri)')]
final class QueueWorkCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this
            ->addOption('queue', null, InputOption::VALUE_REQUIRED, 'Nama queue', 'default')
            ->addOption('max-jobs', null, InputOption::VALUE_REQUIRED, 'Batas job diproses dalam satu run', '100')
            ->addOption('once', null, InputOption::VALUE_NONE, 'Proses paling banyak satu job');
        $this->setHelp(<<<'HELP'
Memproses queue tanpa daemon: satu run selalu selesai, cocok untuk cron.

Contoh:
  php smile queue:work
  php smile queue:work --queue=emails --max-jobs=50
  php smile queue:work --once

Tambahkan ke crontab (setiap menit):
  * * * * * cd /path/app && php smile queue:work --max-jobs=50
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
            $manager = $application->container()->get(QueueManager::class);
            $worker = $application->container()->get(Worker::class);
        } catch (Throwable $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::CONFIG;
        }

        if (!$manager instanceof QueueManager || !$worker instanceof Worker) {
            $this->error($output, 'Binding queue tidak valid.');

            return ExitCode::CONFIG;
        }

        $queue = $input->getOption('queue');
        $maxJobs = $input->getOption('max-jobs');

        if (!is_string($queue) || $queue === '') {
            $this->error($output, '--queue harus nama queue yang valid.');

            return ExitCode::USAGE;
        }

        if (!is_string($maxJobs) || preg_match('/^\d{1,4}$/', $maxJobs) !== 1) {
            $this->error($output, '--max-jobs harus angka 0–9999.');

            return ExitCode::USAGE;
        }

        $limit = $input->getOption('once') === true ? 1 : max(1, (int) $maxJobs);

        try {
            $summary = $worker->drain($queue, $limit, true);
        } catch (Throwable $exception) {
            $this->error($output, 'Queue gagal diproses: ' . $exception->getMessage());

            return ExitCode::DATABASE;
        }

        $output->writeln($this->line($queue, $summary));

        return $summary->failed > 0 ? ExitCode::FAILURE : ExitCode::SUCCESS;
    }

    private function line(string $queue, WorkSummary $summary): string
    {
        $line = sprintf(
            'Queue "%s": %d diproses, %d gagal, %d dilepas.',
            $queue,
            $summary->processed,
            $summary->failed,
            $summary->released,
        );

        if ($summary->emptiedQueue) {
            $line .= ' Antrean kosong.';
        }

        return $line;
    }
}
