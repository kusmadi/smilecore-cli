<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Cli\Support\ExitCode;
use SmileCore\Exception\SmileException;
use SmileCore\LandingStudio\LandingProject;
use SmileCore\LandingStudio\Publisher;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'landing:rollback', description: 'Kembalikan situs Landing Studio ke versi yang pernah dipublikasikan')]
final class LandingRollbackCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this
            ->addArgument('id', InputArgument::REQUIRED, 'ID versi dari landing:versions')
            ->addOption('output', null, InputOption::VALUE_REQUIRED, 'Direktori tujuan (default mengikuti versi)', '')
            ->setHelp(<<<'HELP'
Contoh:
  php smile landing:versions
  php smile landing:rollback 20261201093000-a1b2c3

Rollback menyalin berkas versi ke folder publikasi asalnya, lalu memperbarui
landing/current.json. Berkas asing di folder tujuan tetap tidak disentuh.

Exit code: 0 sukses, 2 ID tidak valid, 3 bukan proyek SmileCore, 5 tujuan tidak aman,
6 versi tidak ditemukan.
HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $basePath = $this->projectBasePath($output);

        if ($basePath === null) {
            return ExitCode::CONFIG;
        }

        $id = trim((string) $input->getArgument('id'));

        if (preg_match('/^[0-9]{14}-[a-f0-9]{6}$/', $id) !== 1) {
            $this->error($output, 'ID versi tidak valid. Lihat: php smile landing:versions');

            return ExitCode::USAGE;
        }

        try {
            $result = (new Publisher(new LandingProject($basePath)))->rollback(
                $id,
                (string) $input->getOption('output'),
            );
        } catch (SmileException $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::NOT_FOUND;
        }

        $output->writeln(sprintf('Rollback selesai: %s', $result['id']));
        $output->writeln(sprintf('  Folder : %s', $result['output']));
        $output->writeln(sprintf('  Berkas : %d', $result['files']));

        return ExitCode::SUCCESS;
    }
}
