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

#[AsCommand(name: 'theme:preview', description: 'Tampilkan ringkasan aset dan template tema terpasang')]
final class ThemePreviewCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this->addArgument('name', InputArgument::OPTIONAL, 'Nama tema (default: tema aktif)');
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
            $metadata = $manager->metadata($name);
            $templates = $manager->templates($name);
        } catch (SmileException $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::NOT_FOUND;
        }

        $output->writeln('Tema: ' . $name . ' (' . (is_scalar($metadata['version'] ?? null) ? (string) $metadata['version'] : '-') . ')');
        $output->writeln('Template: ' . ($templates === [] ? '-' : implode(', ', $templates)));
        $output->writeln('CSS: /themes/' . $name . '/assets/tokens.css (opsional /themes/' . $name . '/custom.css)');
        $output->writeln('Tampilan dirender oleh layout aplikasi; command ini tidak menjalankan server preview.');

        return ExitCode::SUCCESS;
    }
}
