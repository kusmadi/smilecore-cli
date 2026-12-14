<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Cli\Project\Bootstrapper;
use SmileCore\Cli\Support\ExitCode;
use SmileCore\Queue\QueueManager;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

#[AsCommand(name: 'queue:failed', description: 'Tampilkan job queue yang gagal')]
final class QueueFailedCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this
            ->addOption('json', null, InputOption::VALUE_NONE, 'Keluarkan sebagai JSON')
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Jumlah baris maksimum', '50');
        $this->setHelp(<<<'HELP'
Daftar job gagal beserta pesan exception. Perbaiki penyebabnya lalu jalankan
`php smile queue:retry <id>` atau `php smile queue:retry --all`.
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
        } catch (Throwable $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::CONFIG;
        }

        if (!$manager instanceof QueueManager) {
            $this->error($output, 'Binding queue tidak valid.');

            return ExitCode::CONFIG;
        }

        $limit = $input->getOption('limit');

        if (!is_string($limit) || preg_match('/^\d{1,3}$/', $limit) !== 1) {
            $this->error($output, '--limit harus angka 1–999.');

            return ExitCode::USAGE;
        }

        try {
            $failed = $manager->failed(max(1, (int) $limit));
        } catch (Throwable $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::DATABASE;
        }

        if ($input->getOption('json') === true) {
            $output->writeln((string) json_encode($failed, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

            return ExitCode::SUCCESS;
        }

        if ($failed === []) {
            $output->writeln('Tidak ada job gagal.');

            return ExitCode::SUCCESS;
        }

        $table = new Table($output);
        $table->setHeaders(['ID', 'Queue', 'Gagal pada', 'Pesan']);

        foreach ($failed as $row) {
            $table->addRow([$row['id'], $row['queue'], $row['failed_at'], mb_strimwidth($row['exception'], 0, 100, '…')]);
        }

        $table->render();

        return ExitCode::SUCCESS;
    }
}
