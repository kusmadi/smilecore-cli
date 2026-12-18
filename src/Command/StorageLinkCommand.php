<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Cli\Support\ExitCode;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Membuat symlink public/storage ke storage/app/public.
 */
#[AsCommand(name: 'storage:link', description: 'Buat symlink public/storage ke storage/app/public')]
final class StorageLinkCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this
            ->addOption('force', null, InputOption::VALUE_NONE, 'Ganti symlink yang sudah ada')
            ->setHelp(<<<'HELP'
Membuat direktori storage/app/public dan symlink public/storage yang menunjuk ke sana
(relatif: ../storage/app/public). Bila public/storage sudah ada sebagai direktori atau file
biasa, command menolak (exit 7) agar data tidak hilang; --force hanya mengganti symlink.

Contoh:
  php smile storage:link
  php smile storage:link --force
HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $basePath = $this->projectBasePath($output);

        if ($basePath === null) {
            return ExitCode::CONFIG;
        }

        $target = $basePath . '/storage/app/public';
        $link = $basePath . '/public/storage';

        if (!is_dir($target) && !@mkdir($target, 0775, true) && !is_dir($target)) {
            $this->error($output, 'Direktori storage/app/public tidak dapat dibuat.');

            return ExitCode::FAILURE;
        }

        $public = dirname($link);

        if (!is_dir($public) && !@mkdir($public, 0775, true) && !is_dir($public)) {
            $this->error($output, 'Direktori public tidak dapat dibuat.');

            return ExitCode::FAILURE;
        }

        if (is_link($link)) {
            $current = readlink($link);

            if ($current === '../storage/app/public' || realpath($link) === realpath($target)) {
                $output->writeln('Symlink sudah ada: public/storage -> ../storage/app/public');

                return ExitCode::SUCCESS;
            }

            if ($input->getOption('force') !== true) {
                $this->error($output, 'public/storage sudah menunjuk ke tempat lain. Gunakan --force untuk mengganti symlink.');

                return ExitCode::CONFLICT;
            }

            if (!@unlink($link)) {
                $this->error($output, 'Symlink public/storage lama tidak dapat dihapus.');

                return ExitCode::FAILURE;
            }
        } elseif (file_exists($link)) {
            $this->error($output, 'public/storage sudah ada dan bukan symlink. Command tidak menghapus direktori atau file.');

            return ExitCode::CONFLICT;
        }

        if (!@symlink('../storage/app/public', $link)) {
            $this->error($output, 'Symlink tidak dapat dibuat. Di Windows aktifkan Developer Mode atau buat junction manual.');

            return ExitCode::FAILURE;
        }

        $output->writeln('Symlink dibuat: public/storage -> ../storage/app/public');

        return ExitCode::SUCCESS;
    }
}
