<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Cli\Support\ExitCode;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

#[AsCommand(name: 'log:rotate', description: 'Rotasi file log di storage/logs agar tidak membesar tanpa batas')]
final class LogRotateCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this->addOption('days', null, InputOption::VALUE_REQUIRED, 'Rotasi file yang lebih tua dari N hari', '14');
        $this->addOption('max-bytes', null, InputOption::VALUE_REQUIRED, 'Rotasi file yang ukurannya >= N byte', '10485760');
        $this->addOption('keep', null, InputOption::VALUE_REQUIRED, 'Jumlah arsip .1 .. .N yang disimpan per file', '7');
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Tampilkan rencana tanpa mengubah file');

        $this->setHelp(<<<'HELP'
Merotasi file `*.log` di `storage/logs` (app, request, audit, mail, queue, dan log lain).
File dirotasi bila ukurannya mencapai --max-bytes atau umurnya melewati --days. Arsip
lama digeser menjadi `.1`, `.2`, dan seterusnya; arsip di luar --keep dihapus. File baru
dibuat kosong dengan permission 0640 dan arsip juga 0640.

Contoh cron harian di shared hosting:
  15 3 * * * cd /home/USER/smilecore && php smile log:rotate >/dev/null 2>&1

Contoh:
  php smile log:rotate
  php smile log:rotate --days=14 --max-bytes=10485760 --keep=7
  php smile log:rotate --dry-run

Exit: 0 berhasil, 1 gagal menulis/mengganti file, 2 opsi tidak valid, 3 bukan proyek.
HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $days = $this->positiveInt($input->getOption('days'));
        $maxBytes = $this->positiveInt($input->getOption('max-bytes'));
        $keep = $this->positiveInt($input->getOption('keep'));

        if ($days === null || $maxBytes === null || $keep === null) {
            $this->error($output, 'Opsi --days, --max-bytes, dan --keep harus bilangan bulat >= 1.');

            return ExitCode::USAGE;
        }

        $basePath = $this->projectBasePath($output);

        if ($basePath === null) {
            return ExitCode::CONFIG;
        }

        $directory = $basePath . '/storage/logs';

        if (!is_dir($directory)) {
            $output->writeln('Direktori log belum ada: storage/logs.');

            return ExitCode::SUCCESS;
        }

        $dryRun = $input->getOption('dry-run') === true;
        $rotated = 0;
        $files = glob($directory . '/*.log') ?: [];
        sort($files);

        try {
            foreach ($files as $file) {
                if (!is_file($file) || is_link($file)) {
                    continue;
                }

                $size = filesize($file);
                $modified = filemtime($file);

                if ($size === false || $modified === false || $size === 0) {
                    continue;
                }

                $bySize = $size >= $maxBytes;
                $byAge = time() - $modified >= $days * 86400;

                if (!$bySize && !$byAge) {
                    continue;
                }

                $relative = 'storage/logs/' . basename($file);

                if ($dryRun) {
                    $output->writeln(sprintf('Akan rotasi: %s (%d byte, umur %d hari)', $relative, $size, (int) floor((time() - $modified) / 86400)));
                    $rotated++;

                    continue;
                }

                $this->rotate($file, $keep, $basePath);
                $output->writeln(sprintf('Dirotasi: %s -> %s.1', $relative, $relative));
                $rotated++;
            }
        } catch (Throwable $exception) {
            $this->error($output, sprintf('Rotasi log gagal: %s', $exception->getMessage()));

            return ExitCode::FAILURE;
        }

        if ($rotated === 0) {
            $output->writeln('Tidak ada log yang perlu dirotasi.');
        }

        return ExitCode::SUCCESS;
    }

    private function rotate(string $file, int $keep, string $basePath): void
    {
        $oldest = $file . '.' . $keep;

        if (is_file($oldest) && !@unlink($oldest)) {
            throw new \RuntimeException('Tidak dapat menghapus arsip lama: ' . $this->relative($oldest, $basePath));
        }

        for ($index = $keep - 1; $index >= 1; $index--) {
            $source = $file . '.' . $index;

            if (is_file($source) && !@rename($source, $file . '.' . ($index + 1))) {
                throw new \RuntimeException('Tidak dapat menggeser arsip: ' . $this->relative($source, $basePath));
            }
        }

        if (!@rename($file, $file . '.1')) {
            throw new \RuntimeException('Tidak dapat merotasi file: ' . $this->relative($file, $basePath));
        }

        if (!@touch($file) || !@chmod($file, 0640) || !@chmod($file . '.1', 0640)) {
            throw new \RuntimeException('Tidak dapat menyiapkan file log baru: ' . $this->relative($file, $basePath));
        }
    }

    private function relative(string $path, string $basePath): string
    {
        return ltrim(str_replace($basePath, '', $path), '/');
    }

    private function positiveInt(mixed $value): ?int
    {
        if (!is_string($value) && !is_int($value)) {
            return null;
        }

        if (preg_match('/^[1-9][0-9]*$/', (string) $value) !== 1) {
            return null;
        }

        return (int) $value;
    }
}
