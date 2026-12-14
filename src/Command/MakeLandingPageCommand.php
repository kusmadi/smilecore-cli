<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Cli\Support\ExitCode;
use SmileCore\Exception\SmileException;
use SmileCore\LandingStudio\LandingProject;
use SmileCore\LandingStudio\SectionLibrary;
use SmileCore\LandingStudio\SiteDocument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'make:page', description: 'Tambah halaman baru ke situs Landing Studio')]
final class MakeLandingPageCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this
            ->addArgument('title', InputArgument::REQUIRED, 'Judul halaman')
            ->addOption('slug', null, InputOption::VALUE_REQUIRED, 'Slug URL (default dari judul)', '')
            ->addOption('section', null, InputOption::VALUE_REQUIRED, 'Section awal', 'hero')
            ->addOption('nav', null, InputOption::VALUE_NEGATABLE, 'Tampilkan di navigasi', true)
            ->setHelp(<<<'HELP'
Contoh:
  php smile make:page "Layanan"
  php smile make:page "FAQ" --slug=faq --section=faq

Slug kosong menghasilkan berkas index.html, jadi hanya halaman beranda yang boleh
memakainya. Slug yang sudah dipakai ditolak.

Exit code: 0 sukses, 2 pemakaian salah, 3 bukan proyek SmileCore, 5 data tidak valid,
6 situs belum ada, 7 slug sudah dipakai.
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

        $title = trim((string) $input->getArgument('title'));

        if ($title === '') {
            $this->error($output, 'Judul halaman wajib diisi.');

            return ExitCode::USAGE;
        }

        $slugOption = trim((string) $input->getOption('slug'));
        $slug = $slugOption !== '' ? strtolower($slugOption) : SiteDocument::slugify($title);

        if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) !== 1) {
            $this->error($output, sprintf('Slug "%s" tidak valid (huruf kecil, angka, tanda hubung).', $slug));

            return ExitCode::USAGE;
        }

        try {
            $site = $project->site();
            $type = (string) $input->getOption('section');

            if (!in_array($type, SectionLibrary::types(), true)) {
                throw new SmileException(sprintf(
                    'Section "%s" tidak dikenal. Pilihan: %s.',
                    $type,
                    implode(', ', SectionLibrary::types()),
                ));
            }

            if ($site->hasPage($slug)) {
                $this->error($output, sprintf('Slug "%s" sudah dipakai halaman lain.', $slug));

                return ExitCode::CONFLICT;
            }

            $page = [
                'title' => $title,
                'slug' => $slug,
                'nav' => (bool) $input->getOption('nav'),
                'seo' => [
                    'title' => $title,
                    'description' => '',
                    'image' => '',
                    'noindex' => false,
                ],
                'sections' => [SectionLibrary::make($type, null, ['title' => $title])],
            ];

            $site->withPage($page)->save();
        } catch (SmileException $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::VALIDATION;
        }

        $output->writeln('Ditambahkan: ' . SiteDocument::pageFileName($slug));
        $output->writeln('  Judul   : ' . $title);
        $output->writeln('  Section : ' . (string) $input->getOption('section'));
        $output->writeln('');
        $output->writeln('Bangun ulang: php smile landing:build');

        return ExitCode::SUCCESS;
    }
}
