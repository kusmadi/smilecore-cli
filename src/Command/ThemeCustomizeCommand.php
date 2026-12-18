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

#[AsCommand(name: 'theme:customize', description: 'Tulis override CSS tema (accent, radius, font) tanpa mengubah file inti')]
final class ThemeCustomizeCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this
            ->addArgument('name', InputArgument::OPTIONAL, 'Nama tema (default: tema aktif)')
            ->addOption('accent', null, InputOption::VALUE_REQUIRED, 'Warna aksen hex, mis. #7C5CFF')
            ->addOption('radius', null, InputOption::VALUE_REQUIRED, 'Radius CSS, mis. 12px')
            ->addOption('font', null, InputOption::VALUE_REQUIRED, 'Font stack CSS')
            ->addOption('reset', null, InputOption::VALUE_NONE, 'Hapus custom.css');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $basePath = $this->projectBasePath($output);

        if ($basePath === null) {
            return ExitCode::CONFIG;
        }

        $manager = new ThemeManager($basePath);
        $name = $input->getArgument('name');
        $name = is_string($name) && $name !== '' ? $name : $manager->current();

        if ($name === null) {
            $this->error($output, 'Belum ada tema aktif. Sebutkan nama tema.');

            return ExitCode::NOT_FOUND;
        }

        try {
            if ($input->getOption('reset') === true) {
                $removed = $manager->resetCustomization($name);
                $output->writeln($removed ? 'Kustomisasi tema dihapus.' : 'Tidak ada custom.css.');

                return ExitCode::SUCCESS;
            }

            $overrides = [];
            $accent = $input->getOption('accent');
            $radius = $input->getOption('radius');
            $font = $input->getOption('font');

            if (is_string($accent) && $accent !== '') {
                $overrides['accent'] = $accent;
            }

            if (is_string($radius) && $radius !== '') {
                $overrides['radius'] = $radius;
            }

            if (is_string($font) && $font !== '') {
                $overrides['font'] = $font;
            }

            $css = $manager->customize($name, $overrides);
        } catch (SmileException $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::FAILURE;
        }

        if ($css === '') {
            $output->writeln('Belum ada kustomisasi. Contoh: --accent=#7C5CFF --radius=12px');

            return ExitCode::SUCCESS;
        }

        $output->writeln('Kustomisasi tema ditulis: themes/' . $name . '/custom.css');
        $output->writeln($css);

        return ExitCode::SUCCESS;
    }
}
