<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Cli\Support\ExitCode;
use SmileCore\Theme\ThemeManager;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'theme:current', description: 'Tampilkan tema aktif')]
final class ThemeCurrentCommand extends ProjectCommand
{
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $basePath = $this->projectBasePath($output);

        if ($basePath === null) {
            return ExitCode::CONFIG;
        }

        $current = (new ThemeManager($basePath))->current();

        if ($current === null) {
            $output->writeln('Belum ada tema aktif.');

            return ExitCode::SUCCESS;
        }

        $output->writeln($current);

        return ExitCode::SUCCESS;
    }
}
