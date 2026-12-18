<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Cli\Support\ExitCode;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Menghapus cache route.
 */
#[AsCommand(name: 'route:clear', description: 'Hapus cache route')]
final class RouteClearCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this->setHelp(<<<'HELP'
Menghapus bootstrap/cache/routes.php sehingga route files dibaca lagi.

Contoh:
  php smile route:clear
HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $basePath = $this->projectBasePath($output);

        if ($basePath === null) {
            return ExitCode::CONFIG;
        }

        $target = $basePath . '/bootstrap/cache/routes.php';

        if (!is_file($target)) {
            $output->writeln('Tidak ada route cache.');

            return ExitCode::SUCCESS;
        }

        if (!@unlink($target)) {
            $this->error($output, 'Route cache tidak dapat dihapus.');

            return ExitCode::FAILURE;
        }

        $output->writeln('Route cache dihapus.');

        return ExitCode::SUCCESS;
    }
}
