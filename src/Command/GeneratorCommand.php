<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Cli\Support\ExitCode;
use SmileCore\Smile\GenerationPlan;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Shared plan writer for generator commands: dry-run, conflict detection, backups,
 * and the same exit codes as `bake`.
 */
abstract class GeneratorCommand extends ProjectCommand
{
    protected function authInstalled(string $basePath): bool
    {
        return is_file($basePath . '/config/auth.php');
    }

    /**
     * @param list<string> $nextSteps
     */
    protected function finish(
        GenerationPlan $plan,
        InputInterface $input,
        OutputInterface $output,
        string $basePath,
        array $nextSteps = [],
    ): int {
        if ($plan->isEmpty()) {
            $output->writeln('Tidak ada file yang perlu diubah.');

            return ExitCode::SUCCESS;
        }

        if ($input->getOption('dry-run') === true) {
            $output->writeln('Rencana (tidak ada file ditulis):');

            foreach ($plan->files() as $file) {
                $exists = is_file($basePath . '/' . $file->path);
                $marker = $exists ? ($file->optional ? '=' : '~') : '+';
                $suffix = $exists && $file->optional ? ' (sudah ada, dilewati)' : '';
                $output->writeln(sprintf('  %s %s%s', $marker, $file->path, $suffix));
            }

            return ExitCode::SUCCESS;
        }

        $result = $plan->write($basePath, $input->getOption('force') === true);

        if (!$result->successful()) {
            $this->error($output, 'Konflik: file berikut sudah ada dan bukan hasil generator yang belum diubah:');

            foreach ($result->conflicts as $conflict) {
                $output->writeln('  - ' . $conflict);
            }

            $output->writeln('Tidak ada file yang ditulis. Gunakan --force untuk membuat .bak lalu menimpa.');

            return ExitCode::CONFLICT;
        }

        foreach ($result->written as $path) {
            $output->writeln('Dibuat/diperbarui: ' . $path);
        }

        foreach ($result->skipped as $path) {
            $output->writeln('Dilewati (sudah ada): ' . $path);
        }

        foreach ($result->backups as $path) {
            $output->writeln('Backup: ' . $path);
        }

        foreach ($result->notes as $note) {
            $output->writeln('Catatan: ' . $note);
        }

        if ($nextSteps !== []) {
            $output->writeln('');
            $output->writeln('Langkah berikutnya:');

            foreach ($nextSteps as $step) {
                $output->writeln('  ' . $step);
            }
        }

        return ExitCode::SUCCESS;
    }
}
