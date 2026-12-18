<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Cli\Support\ExitCode;
use SmileCore\Exception\SmileException;
use SmileCore\Theme\ThemeManager;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'theme:update', description: 'Perbarui tema tanpa menimpa file yang diubah developer')]
final class ThemeUpdateCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this
            ->addArgument('name', InputArgument::REQUIRED, 'Nama tema terpasang')
            ->addOption('path', null, InputOption::VALUE_REQUIRED, 'Direktori sumber tema lokal')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Timpa file yang diubah developer (buat .bak)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $basePath = $this->projectBasePath($output);

        if ($basePath === null) {
            return ExitCode::CONFIG;
        }

        $name = (string) $input->getArgument('name');
        $manager = new ThemeManager($basePath);

        if (!in_array($name, $manager->installed(), true)) {
            $this->error($output, sprintf('Tema "%s" belum terpasang.', $name));

            return ExitCode::NOT_FOUND;
        }

        $metadata = $manager->metadata($name);
        $explicit = $input->getOption('path');
        $source = is_string($explicit) && $explicit !== ''
            ? $explicit
            : (is_string($metadata['source'] ?? null) && is_dir($metadata['source']) ? $metadata['source'] : $manager->bundled($name));

        if (!is_string($source) || !is_dir($source)) {
            $this->error($output, sprintf('Sumber tema "%s" tidak ditemukan. Gunakan --path=<direktori>.', $name));

            return ExitCode::NOT_FOUND;
        }

        try {
            $result = $manager->install($name, $source, $input->getOption('force') === true);
        } catch (SmileException $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::FAILURE;
        }

        foreach ($result['written'] as $file) {
            $output->writeln('Diperbarui: themes/' . $name . '/' . $file);
        }

        foreach ($result['preserved'] as $file) {
            $output->writeln('Dipertahankan (diubah developer): ' . $file);
        }

        $output->writeln(sprintf('Tema "%s" diperbarui.', $name));

        return ExitCode::SUCCESS;
    }
}
