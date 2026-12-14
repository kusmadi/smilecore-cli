<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Cli\Project\Bootstrapper;
use SmileCore\Cli\Support\ExitCode;
use SmileCore\Database\Seeder\SeederRunner;
use SmileCore\Exception\SmileException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

#[AsCommand(name: 'db:seed', description: 'Jalankan seeder')]
final class DbSeedCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this->addOption(
            'class',
            null,
            InputOption::VALUE_REQUIRED,
            'Kelas seeder yang dijalankan',
            'Database\\Seeders\\DatabaseSeeder',
        );
        $this->setHelp(<<<'HELP'
Contoh:
  php smile db:seed
  php smile db:seed --class=Database\Seeders\GuestbookEntrySeeder
HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $basePath = $this->projectBasePath($output);

        if ($basePath === null) {
            return ExitCode::CONFIG;
        }

        $class = (string) $input->getOption('class');

        try {
            $application = (new Bootstrapper())->boot($basePath);
            $application->container()->get(SeederRunner::class)->run($class);
        } catch (SmileException $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::DATABASE;
        } catch (Throwable $exception) {
            $this->error($output, 'Seeder gagal: ' . $exception->getMessage());

            return ExitCode::DATABASE;
        }

        $output->writeln('Seeder dijalankan: ' . $class);

        return ExitCode::SUCCESS;
    }
}
