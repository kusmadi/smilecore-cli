<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Cli\Project\Bootstrapper;
use SmileCore\Cli\Support\ExitCode;
use SmileCore\Database\Migration\Migrator;
use SmileCore\Exception\SmileException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

#[AsCommand(name: 'migrate:status', description: 'Tampilkan status setiap file migration')]
final class MigrateStatusCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this->addOption('json', null, InputOption::VALUE_NONE, 'Keluarkan status sebagai JSON');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $basePath = $this->projectBasePath($output);

        if ($basePath === null) {
            return ExitCode::CONFIG;
        }

        try {
            $application = (new Bootstrapper())->boot($basePath);
            $status = $application->container()->get(Migrator::class)->status();
        } catch (SmileException $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::CONFIG;
        } catch (Throwable $exception) {
            $this->error($output, 'Status gagal dibaca: ' . $exception->getMessage());

            return ExitCode::DATABASE;
        }

        if ($input->getOption('json') === true) {
            $output->writeln((string) json_encode($status, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return ExitCode::SUCCESS;
        }

        if ($status === []) {
            $output->writeln('Belum ada file migration di database/migrations.');

            return ExitCode::SUCCESS;
        }

        $table = new Table($output);
        $table->setHeaders(['Migration', 'Batch', 'Status']);

        foreach ($status as $row) {
            $table->addRow([
                $row['migration'],
                $row['batch'] ?? '-',
                $row['batch'] === null ? 'pending' : 'ran',
            ]);
        }

        $table->render();

        return ExitCode::SUCCESS;
    }
}
