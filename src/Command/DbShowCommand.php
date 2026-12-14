<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Cli\Project\Bootstrapper;
use SmileCore\Cli\Support\ExitCode;
use SmileCore\Database\Connection\Connection;
use SmileCore\Database\Schema\Schema;
use SmileCore\Exception\SmileException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

#[AsCommand(name: 'db:show', description: 'Tampilkan tabel database beserta jumlah baris')]
final class DbShowCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this->addOption('json', null, InputOption::VALUE_NONE, 'Keluarkan hasil sebagai JSON');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $basePath = $this->projectBasePath($output);

        if ($basePath === null) {
            return ExitCode::CONFIG;
        }

        try {
            $application = (new Bootstrapper())->boot($basePath);
            $connection = $application->container()->get(Connection::class);
            $schema = $application->container()->get(Schema::class);

            $rows = [];

            foreach ($schema->tables() as $tableName) {
                $rows[] = ['table' => $tableName, 'rows' => $schema->rowCount($tableName)];
            }
        } catch (SmileException $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::DATABASE;
        } catch (Throwable $exception) {
            $this->error($output, 'Gagal membaca skema: ' . $exception->getMessage());

            return ExitCode::DATABASE;
        }

        if ($input->getOption('json') === true) {
            $output->writeln((string) json_encode(
                ['database' => $connection->database(), 'tables' => $rows],
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES,
            ));

            return ExitCode::SUCCESS;
        }

        $output->writeln('Database: ' . $connection->database());
        $output->writeln('');

        if ($rows === []) {
            $output->writeln('Belum ada tabel. Jalankan: php smile migrate');

            return ExitCode::SUCCESS;
        }

        $table = new Table($output);
        $table->setHeaders(['Tabel', 'Baris']);

        foreach ($rows as $row) {
            $table->addRow([$row['table'], $row['rows']]);
        }

        $table->render();

        return ExitCode::SUCCESS;
    }
}
