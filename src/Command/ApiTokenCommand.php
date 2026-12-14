<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Auth\Api\ApiTokenStore;
use SmileCore\Auth\Auth;
use SmileCore\Auth\User;
use SmileCore\Cli\Project\Bootstrapper;
use SmileCore\Cli\Support\ExitCode;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

#[AsCommand(name: 'api:token', description: 'Buat token API untuk satu pengguna')]
final class ApiTokenCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'Email pengguna pemilik token')
            ->addOption('name', null, InputOption::VALUE_REQUIRED, 'Nama token (untuk audit)', 'api')
            ->addOption('abilities', null, InputOption::VALUE_REQUIRED, 'Ability dipisah koma, * = semua', '*')
            ->addOption('days', null, InputOption::VALUE_REQUIRED, 'Masa berlaku dalam hari (kosong = tanpa kedaluwarsa)');

        $this->setHelp(<<<'HELP'
Membuat token Bearer untuk frontend terpisah. Token dicetak satu kali; database hanya
menyimpan hash SHA-256-nya.

Contoh:
  php smile api:token budi@example.test
  php smile api:token budi@example.test --name="Mobile app" --abilities=students.read --days=90

Pakai di route: ->middleware('auth.api') atau ->middleware('auth.api:students.read').
HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $basePath = $this->projectBasePath($output);

        if ($basePath === null) {
            return ExitCode::CONFIG;
        }

        try {
            $application = (new Bootstrapper())->boot($basePath);
            $store = $application->container()->get(ApiTokenStore::class);
            $auth = $application->container()->get(Auth::class);
        } catch (Throwable $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::CONFIG;
        }

        if (!$store instanceof ApiTokenStore || !$auth instanceof Auth) {
            $this->error($output, 'Autentikasi belum terpasang. Jalankan: php smile auth:install');

            return ExitCode::CONFIG;
        }

        $email = mb_strtolower(trim((string) $input->getArgument('email')));

        if ($email === '') {
            $this->error($output, 'Email pengguna wajib diisi.');

            return ExitCode::USAGE;
        }

        $name = $input->getOption('name');
        $name = is_string($name) && trim($name) !== '' ? trim($name) : 'api';

        if (mb_strlen($name) > 120) {
            $this->error($output, '--name maksimal 120 karakter.');

            return ExitCode::USAGE;
        }

        $rawAbilities = $input->getOption('abilities');
        $abilities = is_string($rawAbilities)
            ? array_values(array_filter(
                array_map('trim', explode(',', $rawAbilities)),
                static fn (string $ability): bool => $ability !== '',
            ))
            : [];

        if ($abilities === []) {
            $this->error($output, '--abilities harus berisi minimal satu ability.');

            return ExitCode::USAGE;
        }

        $daysOption = $input->getOption('days');
        $days = null;

        if ($daysOption !== null && $daysOption !== '') {
            if (!is_string($daysOption) || preg_match('/^\d{1,5}$/', $daysOption) !== 1 || (int) $daysOption < 1) {
                $this->error($output, '--days harus bilangan bulat 1–99999.');

                return ExitCode::USAGE;
            }

            $days = (int) $daysOption;
        }

        $class = $auth->userModel();

        try {
            $user = $class::query()->where('email', $email)->first();
        } catch (Throwable $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::DATABASE;
        }

        if (!$user instanceof User) {
            $this->error($output, sprintf('Pengguna dengan email "%s" tidak ditemukan.', $email));

            return ExitCode::FAILURE;
        }

        try {
            $issued = $store->issue((int) $user->getKey(), $name, $abilities, $days);
        } catch (Throwable $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::DATABASE;
        }

        $output->writeln(sprintf('Token API dibuat untuk %s (%s).', $user->getAttribute('email'), $name));
        $output->writeln($issued->plainText);
        $output->writeln('Simpan sekarang: token tidak ditampilkan lagi.');

        return ExitCode::SUCCESS;
    }
}
