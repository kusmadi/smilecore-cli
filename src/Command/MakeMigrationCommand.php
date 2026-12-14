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
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'make:migration', description: 'Buat file migration baru di database/migrations')]
final class MakeMigrationCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this
            ->addArgument('name', InputArgument::REQUIRED, 'Nama migration, mis. create_guestbook_entries')
            ->addOption('create', null, InputOption::VALUE_REQUIRED, 'Isi dengan nama tabel untuk membuat stub create table')
            ->setHelp(<<<'HELP'
Contoh:
  php smile make:migration create_guestbook_entries
  php smile make:migration add_status_to_users --create=users
HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $basePath = $this->projectBasePath($output);

        if ($basePath === null) {
            return ExitCode::CONFIG;
        }

        $name = Str::snake(str_replace(['-', ' '], '_', trim((string) $input->getArgument('name'))));

        if (preg_match('/^[a-z][a-z0-9_]*$/', $name) !== 1) {
            $this->error($output, 'Nama migration tidak valid. Gunakan huruf kecil, angka, dan garis bawah.');

            return ExitCode::USAGE;
        }

        $create = $input->getOption('create');
        $table = is_string($create) && $create !== ''
            ? Str::snake($create)
            : Str::plural((string) preg_replace('/^create_/', '', $name));

        $path = sprintf('%s/database/migrations/%s_%s.php', $basePath, gmdate('Y_m_d_His'), $name);

        try {
            $this->generator()->write(
                $path,
                is_string($create) ? 'migration.create' : 'migration',
                ['{{TABLE}}' => $table],
            );
        } catch (FileExistsException $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::CONFLICT;
        } catch (SmileException $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::FAILURE;
        }

        $output->writeln(sprintf('Migration dibuat: %s', $this->relative($basePath, $path)));

        if (is_string($create)) {
            $output->writeln(sprintf('Tabel: %s', $table));
        }

        $output->writeln('Jalankan: php smile migrate');

        return ExitCode::SUCCESS;
    }

    private function relative(string $basePath, string $path): string
    {
        return ltrim(str_replace($basePath, '', $path), '/');
    }
}
