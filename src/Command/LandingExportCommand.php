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

#[AsCommand(name: 'landing:export', description: 'Ekspor situs Landing Studio ke folder untuk diunggah ke shared hosting')]
final class LandingExportCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this
            ->addOption('output', null, InputOption::VALUE_REQUIRED, 'Direktori tujuan ekspor', 'landing/export')
            ->addOption('base-url', null, InputOption::VALUE_REQUIRED, 'Timpa baseUrl situs untuk ekspor ini', '')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Tulis ke direktori yang sudah berisi berkas lain')
            ->setHelp(<<<'HELP'
Contoh:
  php smile landing:export
  php smile landing:export --output=dist --base-url=https://contoh.test --force

Hanya berkas yang tercatat di .landing-manifest.json yang diganti atau dihapus;
berkas asing di folder tujuan tidak disentuh.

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

        $target = (string) $input->getOption('output');
        $force = $input->getOption('force') === true;

        try {
            $files = (new Publisher($project))->export($project->site(), $target, $baseUrl, $force);
        } catch (ConflictException $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::CONFLICT;
        } catch (SmileException $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::VALIDATION;
        }

        $output->writeln(sprintf('Ekspor selesai: %s', $project->absolute($target)));
        $output->writeln(sprintf('  Berkas : %d', $files));
        $output->writeln('Unggah isi folder tersebut ke public_html tanpa Node.js/PHP.');

        return ExitCode::SUCCESS;
    }
}
