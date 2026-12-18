<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Cli\Support\ExitCode;
use SmileCore\Exception\SmileException;
use SmileCore\Theme\ThemeManager;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'theme:remove', description: 'Hapus tema terpasang dan pertahankan file yang diubah developer')]
final class ThemeRemoveCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this
            ->addArgument('name', InputArgument::REQUIRED, 'Nama tema')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Hapus juga file yang diubah developer; wajib di production')
            ->setHelp(<<<'HELP'
Tanpa --force, file tema yang sudah diubah developer dipertahankan dan dilaporkan.
Di APP_ENV=production, command menolak tanpa --force (exit 8).

Contoh:
  php smile theme:remove kustom
  php smile theme:remove kustom --force
HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $basePath = $this->projectBasePath($output);

        if ($basePath === null) {
            return ExitCode::CONFIG;
        }

        $force = $input->getOption('force') === true;
        $environment = getenv('APP_ENV');

        if (!is_string($environment) || $environment === '') {
            $environment = $this->envValue($basePath . '/.env', 'APP_ENV') ?? 'production';
        }

        if ($environment === 'production' && !$force) {
            $this->error($output, 'theme:remove ditolak di production tanpa --force.');

            return ExitCode::PRECONDITION;
        }

        $name = (string) $input->getArgument('name');

        try {
            $result = (new ThemeManager($basePath))->remove($name, $force);
        } catch (SmileException $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::NOT_FOUND;
        }

        foreach ($result['preserved'] as $file) {
            $output->writeln('Dipertahankan (diubah developer): ' . $file);
        }

        $output->writeln(sprintf('Tema "%s" dihapus (%d file dihapus, %d dipertahankan).', $name, $result['removed'], count($result['preserved'])));

        return ExitCode::SUCCESS;
    }

    private function envValue(string $file, string $key): ?string
    {
        if (!is_file($file)) {
            return null;
        }

        foreach (explode("\n", (string) @file_get_contents($file)) as $line) {
            $line = trim($line);

            if (str_starts_with($line, $key . '=')) {
                $value = trim(substr($line, strlen($key) + 1), " \t\r\n\"'");

                return $value !== '' ? $value : null;
            }
        }

        return null;
    }
}
