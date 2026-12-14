<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Cli\Support\ExitCode;
use SmileCore\Exception\SmileException;
use SmileCore\LandingStudio\LandingProject;
use SmileCore\LandingStudio\SiteDocument;
use SmileCore\LandingStudio\Templates;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'make:landing', description: 'Buat situs Landing Studio baru di landing/site.json')]
final class MakeLandingCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this
            ->addArgument('name', InputArgument::REQUIRED, 'Nama situs')
            ->addOption('template', null, InputOption::VALUE_REQUIRED, 'Template: ' . implode(', ', Templates::names()), 'saas')
            ->addOption('base-url', null, InputOption::VALUE_REQUIRED, 'URL publik untuk canonical, sitemap, dan Open Graph', '')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Timpa landing/site.json yang sudah ada')
            ->setHelp(<<<'HELP'
Contoh:
  php smile make:landing "Nama Sekolah"
  php smile make:landing "Toko Kopi" --template=business --base-url=https://kopi.test

Menghasilkan landing/site.json berisi halaman dan section dari template terpilih.
Setelah itu sunting lewat `php smile landing:preview --edit`, lalu terbitkan dengan
`php smile landing:publish`.

Exit code: 0 sukses, 2 pemakaian salah, 3 bukan proyek SmileCore, 5 template/nama
tidak valid, 7 landing/site.json sudah ada.
HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $basePath = $this->projectBasePath($output);

        if ($basePath === null) {
            return ExitCode::CONFIG;
        }

        $project = new LandingProject($basePath);
        $name = trim((string) $input->getArgument('name'));

        if ($name === '') {
            $this->error($output, 'Nama situs wajib diisi.');

            return ExitCode::USAGE;
        }

        if ($project->exists() && $input->getOption('force') !== true) {
            $this->error($output, 'landing/site.json sudah ada. Gunakan --force untuk menimpanya.');

            return ExitCode::CONFLICT;
        }

        $baseUrl = (string) $input->getOption('base-url');

        try {
            $template = Templates::resolve((string) $input->getOption('template'));
            $document = SiteDocument::create($name, $template, $baseUrl);
            SiteDocument::fromArray($document->data, $project->sitePath())->save();
        } catch (SmileException $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::VALIDATION;
        }

        $output->writeln('Dibuat: landing/site.json');
        $output->writeln(sprintf('  Template   : %s', $template));
        $output->writeln(sprintf('  Halaman    : %d', count($document->pages())));

        if ($baseUrl !== '') {
            $output->writeln(sprintf('  Base URL   : %s', rtrim($baseUrl, '/')));
        }

        $output->writeln('');
        $output->writeln('Langkah berikutnya:');
        $output->writeln('  php smile landing:build');
        $output->writeln('  php smile landing:preview --edit');
        $output->writeln('  php smile landing:publish');

        return ExitCode::SUCCESS;
    }
}
