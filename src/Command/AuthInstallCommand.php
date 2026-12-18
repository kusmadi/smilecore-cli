<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Auth\Install\AuthInstaller;
use SmileCore\Cli\Support\ExitCode;
use SmileCore\Exception\SmileException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'auth:install', description: 'Pasang login, logout, reset password, dan RBAC')]
final class AuthInstallCommand extends ProjectCommand
{
    private const FEATURES = ['login', 'logout', 'session', 'reset', 'rbac', 'registration'];

    protected function configure(): void
    {
        $this
            ->addOption('preset', null, InputOption::VALUE_REQUIRED, 'minimal|standard|full (full mengaktifkan registrasi)')
            ->addOption('features', null, InputOption::VALUE_REQUIRED, 'Daftar fitur dipisah koma: ' . implode(',', self::FEATURES))
            ->addOption('ui', null, InputOption::VALUE_NONE, 'Tambahkan halaman auth Svelte 5 + client API di resources/js/auth')
            ->setHelp(<<<'HELP'
Contoh:
  php smile auth:install
  php smile auth:install --preset=standard
  php smile auth:install --features=login,logout,reset,rbac,registration
  php smile auth:install --ui

Installer menulis migration, config/auth.php, routes/auth.php, app/Models/User.php,
view auth, mendaftarkan AuthServiceProvider, dan menambahkan routes/auth.php ke
config/http.php. File yang sudah ada TIDAK ditimpa; file itu dilaporkan sebagai
"dilewati" agar perubahan developer aman.

Setelah install:
  php smile migrate
  php smile make:role Admin --system
  php smile make:permission students.create
  php smile role:grant Admin students.create
HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $basePath = $this->projectBasePath($output);

        if ($basePath === null) {
            return ExitCode::CONFIG;
        }

        $preset = $input->getOption('preset');
        $features = $input->getOption('features');

        if ($preset !== null && !in_array($preset, ['minimal', 'standard', 'full'], true)) {
            $this->error($output, 'Preset harus minimal, standard, atau full.');

            return ExitCode::USAGE;
        }

        $registration = $preset === 'full';
        $unknown = [];

        if (is_string($features) && $features !== '') {
            foreach (explode(',', $features) as $feature) {
                $feature = trim($feature);

                if ($feature === '') {
                    continue;
                }

                if (!in_array($feature, self::FEATURES, true)) {
                    $unknown[] = $feature;
                }

                if ($feature === 'registration') {
                    $registration = true;
                }
            }
        }

        if ($unknown !== []) {
            $this->error($output, sprintf(
                'Fitur tidak dikenal: %s. Pilihan: %s.',
                implode(', ', $unknown),
                implode(', ', self::FEATURES),
            ));

            return ExitCode::USAGE;
        }

        $ui = $input->getOption('ui') === true;

        try {
            $result = (new AuthInstaller($basePath))->install($registration, $ui);
        } catch (SmileException $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::CONFIG;
        }

        foreach ($result->written as $path) {
            $output->writeln('Dibuat: ' . $path);
        }

        foreach ($result->merged as $path) {
            $output->writeln('Diperbarui: ' . $path);
        }

        foreach ($result->skipped as $path) {
            $output->writeln('Dilewati (sudah ada): ' . $path);
        }

        $output->writeln('');
        $output->writeln('Langkah berikutnya:');
        $output->writeln('  php smile migrate');
        $output->writeln('  php smile make:role Admin --system');
        $output->writeln('  php smile make:permission students.create');
        $output->writeln('  php smile role:grant Admin students.create');

        if ($ui) {
            $output->writeln('');
            $output->writeln('UI Svelte ditulis ke resources/js/auth. Bangun dengan:');
            $output->writeln('  cd resources/js/auth && npm install && npm run build');
            $output->writeln('Lalu buka /auth (link /assets/aurora/aurora.css diambil dari tema Aurora).');
        }

        return ExitCode::SUCCESS;
    }
}
