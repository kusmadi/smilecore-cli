<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Cli\Support\ExitCode;
use SmileCore\Exception\SmileException;
use SmileCore\LandingStudio\Builder;
use SmileCore\LandingStudio\LandingProject;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'landing:build', description: 'Bangun situs Landing Studio menjadi HTML/CSS statis')]
final class LandingBuildCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this
            ->addOption('output', null, InputOption::VALUE_REQUIRED, 'Direktori output', 'landing/build')
            ->addOption('base-url', null, InputOption::VALUE_REQUIRED, 'Timpa baseUrl situs untuk build ini', '')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Tulis ke direktori yang sudah berisi berkas asing')
            ->setHelp(<<<'HELP'
Contoh:
  php smile landing:build
  php smile landing:build --base-url=https://contoh.test

Menghasilkan HTML, assets/style.css, 404.html, sitemap.xml, dan robots.txt tanpa
runtime Node/PHP di server tujuan. Bila baseUrl kosong, canonical, sitemap, dan
robots tidak ditulis agar tidak menghasilkan URL yang salah.

Exit code: 0 sukses, 3 bukan proyek SmileCore, 5 situs/URL/output tidak valid, 6
situs belum ada.
HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $basePath = $this->projectBasePath($output);

        if ($basePath === null) {
            return ExitCode::CONFIG;
        }

        $project = new LandingProject($basePath);

        if (!$project->exists()) {
            $this->error($output, 'Situs belum ada. Jalankan: php smile make:landing <Nama>');

            return ExitCode::NOT_FOUND;
        }

        $baseUrl = (string) $input->getOption('base-url');

        if ($baseUrl !== '' && filter_var($baseUrl, FILTER_VALIDATE_URL) === false) {
            $this->error($output, '--base-url harus URL http(s) yang valid.');

            return ExitCode::USAGE;
        }

        try {
            $site = $project->site();
            $build = (new Builder($project))->build(
                $site,
                (string) $input->getOption('output'),
                $baseUrl,
                $input->getOption('force') === true,
            );
        } catch (SmileException $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::VALIDATION;
        }

        $output->writeln(sprintf('Build selesai: %s', $build->output));
        $output->writeln(sprintf('  Halaman : %d', $build->pages));
        $output->writeln(sprintf('  Berkas  : %d', count($build->files)));

        foreach ($build->notes as $note) {
            $output->writeln('Catatan: ' . $note);
        }

        return ExitCode::SUCCESS;
    }
}
