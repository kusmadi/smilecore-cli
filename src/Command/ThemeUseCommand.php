<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Cli\Support\ExitCode;
use SmileCore\Exception\SmileException;
use SmileCore\Theme\ThemeManager;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'theme:use', description: 'Aktifkan tema yang sudah terpasang')]
final class ThemeUseCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this->addArgument('name', InputArgument::REQUIRED, 'Nama tema terpasang');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $basePath = $this->projectBasePath($output);

        if ($basePath === null) {
            return ExitCode::CONFIG;
        }

        $name = (string) $input->getArgument('name');

        try {
            (new ThemeManager($basePath))->activate($name);
        } catch (SmileException $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::NOT_FOUND;
        }

        $output->writeln('Tema aktif: ' . $name);

        return ExitCode::SUCCESS;
    }
}
