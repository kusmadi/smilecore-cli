<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Cli\Support\ExitCode;
use SmileCore\Exception\SmileException;
use SmileCore\LandingStudio\ConflictException;
use SmileCore\LandingStudio\LandingProject;
use SmileCore\LandingStudio\Publisher;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'landing:publish', description: 'Terbitkan situs Landing Studio dan simpan versi untuk rollback')]
final class LandingPublishCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this
            ->addOption('output', null, InputOption::VALUE_REQUIRED, 'Direktori publikasi', 'public/site')
            ->addOption('message', null, InputOption::VALUE_REQUIRED, 'Catatan versi', '')
            ->addOption('base-url', null, InputOption::VALUE_REQUIRED, 'Timpa baseUrl situs untuk publikasi ini', '')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Tulis ke direktori yang sudah berisi berkas lain')
            ->setHelp(<<<'HELP'
Contoh:
  php smile landing:publish
  php smile landing:publish --message="Rilis beranda baru"
  php smile landing:publish --output=public --force

Setiap publikasi disalin ke landing/releases/<id>/ dan dicatat di
landing/current.json sehingga `landing:rollback` bisa mengembalikannya.

Exit code: 0 sukses, 3 bukan proyek SmileCore, 5 situs/URL tidak valid, 6 situs
belum ada, 7 folder tujuan berisi berkas lain tanpa --force.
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
            $release = (new Publisher($project))->publish(
                $project->site(),
                (string) $input->getOption('output'),
                (string) $input->getOption('message'),
                $baseUrl,
                $input->getOption('force') === true,
            );
        } catch (ConflictException $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::CONFLICT;
        } catch (SmileException $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::VALIDATION;
        }

        $output->writeln('Dipublikasikan.');
        $output->writeln(sprintf('  Versi   : %s', $release['id']));
        $output->writeln(sprintf('  Pesan   : %s', $release['message']));
        $output->writeln(sprintf('  Folder  : %s', $release['output']));
        $output->writeln(sprintf('  Berkas  : %d', $release['files']));

        if ($release['baseUrl'] === '') {
            $output->writeln('Catatan: baseUrl kosong, canonical/sitemap/robots tidak ditulis.');
        }

        return ExitCode::SUCCESS;
    }
}
