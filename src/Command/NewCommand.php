<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Cli\Skeleton\Skeleton;
use SmileCore\Cli\Support\ExitCode;
use SmileCore\Exception\SmileException;
use SmileCore\Foundation\Version;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'new', description: 'Buat proyek SmileCore baru dari skeleton')]
final class NewCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->addArgument('name', InputArgument::REQUIRED, 'Nama direktori proyek (huruf, angka, - dan _)')
            ->addOption('path', null, InputOption::VALUE_REQUIRED, 'Direktori induk tempat proyek dibuat (default: direktori kerja)')
            ->addOption('no-install', null, InputOption::VALUE_NONE, 'Jangan jalankan composer install setelah membuat proyek')
            ->setHelp(<<<'HELP'
Membuat proyek baru dari skeleton SmileCore: struktur direktori, konfigurasi,
.env dengan APP_KEY baru, dan shim `smile`.

Contoh:
  php smile new demo
  php smile new demo --path=/tmp --no-install
HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $name = (string) $input->getArgument('name');

        if (preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/', $name) !== 1) {
            $this->error($output, 'Nama proyek tidak valid. Gunakan huruf di awal, lalu huruf/angka/-/_.');

            return ExitCode::USAGE;
        }

        $base = $input->getOption('path');
        $base = is_string($base) && $base !== '' ? $base : (string) getcwd();

        if (!is_dir($base)) {
            $this->error($output, sprintf('Direktori induk "%s" tidak ditemukan.', $base));

            return ExitCode::USAGE;
        }

        $base = rtrim((string) realpath($base), DIRECTORY_SEPARATOR);
        $target = $base . DIRECTORY_SEPARATOR . $name;

        if (file_exists($target)) {
            $this->error($output, sprintf('Target "%s" sudah ada. Pilih nama lain atau hapus dulu.', $target));

            return ExitCode::CONFLICT;
        }

        try {
            $skeleton = Skeleton::locate();
        } catch (SmileException $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::PRECONDITION;
        }

        $appKey = bin2hex(random_bytes(32));
        $appName = $this->humanize($name);

        $repositories = json_encode(
            $this->pathRepositories($skeleton->packagesPath()),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        );

        $variables = [
            '{{APP_NAME}}' => $appName,
            '{{APP_SLUG}}' => strtolower(str_replace('_', '-', $name)),
            '{{APP_KEY}}' => $appKey,
            '{{PACKAGES_REPOSITORIES}}' => str_replace("\n", "\n    ", $repositories),
            '{{SMILECORE_VERSION}}' => Version::current(),
        ];

        $written = $skeleton->create($target, $variables);

        $envExample = $target . '/.env.example';

        if (is_file($envExample)) {
            file_put_contents($target . '/.env', (string) file_get_contents($envExample));
        }

        $output->writeln(sprintf('Proyek dibuat: %s', $target));
        $output->writeln(sprintf('File ditulis: %d', $written));
        $output->writeln(sprintf('APP_KEY      : dibuat (%d karakter)', strlen($appKey)));

        if ($input->getOption('no-install') !== true) {
            $exitCode = $this->installDependencies($target, $output);

            if ($exitCode !== 0) {
                $this->error($output, 'composer install gagal. Jalankan manual di dalam proyek untuk melihat detail.');

                return ExitCode::PRECONDITION;
            }
        }

        $output->writeln('');
        $output->writeln('Langkah berikutnya:');
        $output->writeln(sprintf('  cd %s', $target));

        if ($input->getOption('no-install') === true) {
            $output->writeln('  composer install');
        }

        $output->writeln('  php smile doctor');
        $output->writeln('  php smile route:list');
        $output->writeln('  php smile serve');

        return ExitCode::SUCCESS;
    }

    private function installDependencies(string $target, OutputInterface $output): int
    {
        $output->writeln('');
        $output->writeln('Menjalankan composer install ...');

        $command = sprintf(
            'cd %s && composer install --no-interaction --no-progress',
            escapeshellarg($target),
        );

        $exitCode = 0;
        passthru($command, $exitCode);

        return (int) $exitCode;
    }

    /**
     * Builds the Composer path repositories for every distributable package in the monorepo.
     *
     * Only packages that declare a valid `name` and `version` are included; this keeps the
     * skeleton template (which contains placeholders) out of the generated project's
     * repository list, where it would be an unparseable package.
     *
     * @return list<array{type: string, url: string, options: array{symlink: bool}}>
     */
    private function pathRepositories(string $packagesPath): array
    {
        $directories = glob($packagesPath . '/*', GLOB_ONLYDIR) ?: [];
        sort($directories);

        $repositories = [];

        foreach ($directories as $directory) {
            $manifest = $directory . '/composer.json';

            if (!is_file($manifest)) {
                continue;
            }

            $decoded = json_decode((string) file_get_contents($manifest), true);

            if (!is_array($decoded)) {
                continue;
            }

            $packageName = $decoded['name'] ?? null;
            $version = $decoded['version'] ?? null;

            if (!is_string($packageName) || !is_string($version) || !str_starts_with($packageName, 'smilecore/')) {
                continue;
            }

            $repositories[] = [
                'type' => 'path',
                'url' => $directory,
                'options' => ['symlink' => true],
            ];
        }

        return $repositories;
    }

    private function humanize(string $name): string
    {
        $words = preg_split('/[-_]+/', $name) ?: [$name];
        $words = array_map(static fn (string $word): string => ucfirst($word), $words);

        return implode(' ', $words);
    }
}
