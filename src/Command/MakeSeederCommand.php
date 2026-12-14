<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Cli\Generator\FileExistsException;
use SmileCore\Cli\Support\ExitCode;
use SmileCore\Exception\SmileException;
use SmileCore\Support\Str;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'make:seeder', description: 'Buat kelas seeder di database/seeders')]
final class MakeSeederCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this->addArgument('name', InputArgument::REQUIRED, 'Nama seeder, mis. GuestbookEntry');
        $this->setHelp(<<<'HELP'
Contoh:
  php smile make:seeder GuestbookEntry
  php smile db:seed --class=Database\Seeders\GuestbookEntrySeeder
HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $basePath = $this->projectBasePath($output);

        if ($basePath === null) {
            return ExitCode::CONFIG;
        }

        $class = Str::studly((string) $input->getArgument('name'));

        if (!str_ends_with($class, 'Seeder')) {
            $class .= 'Seeder';
        }

        if (preg_match('/^[A-Z][A-Za-z0-9]*$/', $class) !== 1) {
            $this->error($output, 'Nama seeder tidak valid.');

            return ExitCode::USAGE;
        }

        $path = $basePath . '/database/seeders/' . $class . '.php';

        try {
            $this->generator()->write($path, 'seeder', ['{{CLASS}}' => $class]);
        } catch (FileExistsException $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::CONFLICT;
        } catch (SmileException $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::FAILURE;
        }

        $output->writeln(sprintf('Seeder dibuat: database/seeders/%s.php', $class));
        $output->writeln(sprintf('Jalankan: php smile db:seed --class=Database\\Seeders\\%s', $class));

        return ExitCode::SUCCESS;
    }
}
