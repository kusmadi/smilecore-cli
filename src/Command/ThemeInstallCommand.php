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

#[AsCommand(name: 'theme:install', description: 'Pasang tema dari package bawaan atau direktori lokal')]
final class ThemeInstallCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this
            ->addArgument('name', InputArgument::REQUIRED, 'Nama tema (mis. aurora)')
            ->addOption('path', null, InputOption::VALUE_REQUIRED, 'Direktori sumber tema lokal')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Timpa file yang sudah diubah developer (buat .bak)')
            ->setHelp(<<<'HELP'
Menyalin tema ke `themes/<nama>/` dan aset `assets/` ke `public/themes/<nama>/`.
Tanpa --path, tema bawaan `aurora` diambil dari package smilecore/theme-aurora.
File yang sudah diubah developer tidak ditimpa kecuali --force (file lama disimpan .bak).

Contoh:
  php smile theme:install aurora
  php smile theme:install kustom --path=/path/ke/tema
HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $basePath = $this->projectBasePath($output);

        if ($basePath === null) {
            return ExitCode::CONFIG;
        }

        $name = (string) $input->getArgument('name');
        $manager = new ThemeManager($basePath);
        $explicit = $input->getOption('path');
        $source = is_string($explicit) && $explicit !== '' ? $explicit : $manager->bundled($name);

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
            $output->writeln('Dibuat: themes/' . $name . '/' . $file);
        }

        foreach ($result['preserved'] as $file) {
            $output->writeln('Dipertahankan (diubah developer): ' . $file);
        }

        $output->writeln(sprintf(
            'Tema "%s" siap (ditulis: %d, sudah sama: %d, dipertahankan: %d).',
            $name,
            count($result['written']),
            count($result['skipped']),
            count($result['preserved']),
        ));

        if ($manager->current() === $name) {
            $output->writeln('Tema aktif: ' . $name);
        }

        return ExitCode::SUCCESS;
    }
}
