<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Cli\Support\ExitCode;
use SmileCore\LandingStudio\LandingProject;
use SmileCore\LandingStudio\Publisher;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'landing:versions', description: 'Daftar versi situs Landing Studio yang pernah dipublikasikan')]
final class LandingVersionsCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Jumlah versi terbaru', '20')
            ->setHelp(<<<'HELP'
Contoh:
  php smile landing:versions
  php smile landing:versions --limit=5

Versi terbaru ditampilkan pertama. Gunakan ID-nya dengan `landing:rollback`.

Exit code: 0 sukses, 2 limit bukan angka, 3 bukan proyek SmileCore.
HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $basePath = $this->projectBasePath($output);

        if ($basePath === null) {
            return ExitCode::CONFIG;
        }

        $limit = (string) $input->getOption('limit');

        if (preg_match('/^\d{1,4}$/', $limit) !== 1 || (int) $limit < 1) {
            $this->error($output, '--limit harus angka 1–9999.');

            return ExitCode::USAGE;
        }

        $project = new LandingProject($basePath);
        $publisher = new Publisher($project);
        $current = $publisher->current();
        $versions = $publisher->versions((int) $limit);

        if ($versions === []) {
            $output->writeln('Belum ada versi. Jalankan: php smile landing:publish');

            return ExitCode::SUCCESS;
        }

        if ($current !== null) {
            $output->writeln(sprintf('Aktif: %s (%s)', $current['id'], $current['output']));
            $output->writeln('');
        }

        foreach ($versions as $version) {
            $marker = $current !== null && $current['id'] === $version['id'] ? ' *' : '  ';
            $output->writeln(sprintf('%s%s  %s', $marker, $version['id'], $version['createdAt']));
            $output->writeln(sprintf('    %s', $version['message']));
        }

        return ExitCode::SUCCESS;
    }
}
