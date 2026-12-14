<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Cli\Support\ExitCode;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'config:clear', description: 'Hapus config cache agar config/*.php dibaca ulang')]
final class ConfigClearCommand extends ProjectCommand
{
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $basePath = $this->projectBasePath($output);

        if ($basePath === null) {
            return ExitCode::CONFIG;
        }

        $target = $basePath . '/bootstrap/cache/config.php';

        if (!is_file($target)) {
            $output->writeln('Tidak ada config cache.');

            return ExitCode::SUCCESS;
        }

        if (!@unlink($target)) {
            $this->error($output, sprintf('Config cache "%s" tidak dapat dihapus.', $target));

            return ExitCode::FAILURE;
        }

        $output->writeln('Config cache dihapus.');

        return ExitCode::SUCCESS;
    }
}
