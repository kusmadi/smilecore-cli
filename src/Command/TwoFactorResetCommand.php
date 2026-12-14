<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Auth\Auth;
use SmileCore\Auth\RememberMe;
use SmileCore\Auth\TwoFactor;
use SmileCore\Auth\User;
use SmileCore\Cli\Project\Bootstrapper;
use SmileCore\Cli\Support\ExitCode;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

#[AsCommand(name: 'two-factor:reset', description: 'Reset verifikasi dua langkah (2FA) satu pengguna')]
final class TwoFactorResetCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this->addArgument('email', InputArgument::REQUIRED, 'Email pengguna yang 2FA-nya direset');

        $this->setHelp(<<<'HELP'
Menghapus secret TOTP dan semua kode pemulihan milik satu pengguna, lalu mencabut token
"Ingat saya" miliknya. Dipakai support saat pengguna kehilangan perangkat dan kode
pemulihan.

Rename dibatasi pada email yang diberikan: pengguna lain tidak tersentuh. Setelah reset,
pengguna masuk dengan password saja dan mendaftarkan ulang aplikasi autentikator di
/two-factor.

Contoh:
  php smile two-factor:reset budi@example.test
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
            $twoFactor = $application->container()->get(TwoFactor::class);
            $auth = $application->container()->get(Auth::class);
            $remember = $application->container()->get(RememberMe::class);
        } catch (Throwable $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::CONFIG;
        }

        if (!$twoFactor instanceof TwoFactor || !$auth instanceof Auth) {
            $this->error($output, 'Autentikasi belum terpasang. Jalankan: php smile auth:install');

            return ExitCode::CONFIG;
        }

        $email = mb_strtolower(trim((string) $input->getArgument('email')));

        if ($email === '') {
            $this->error($output, 'Email pengguna wajib diisi.');

            return ExitCode::USAGE;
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

        $wasEnabled = $twoFactor->isEnabledFor($user);

        try {
            $twoFactor->disable($user);

            if ($remember instanceof RememberMe) {
                // A remembered device must not turn into a full login once 2FA is gone.
                $remember->revokeUser((int) $user->getKey());
            }
        } catch (Throwable $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::DATABASE;
        }

        if (!$wasEnabled) {
            $output->writeln(sprintf('2FA tidak aktif untuk %s; tidak ada yang perlu direset.', $email));

            return ExitCode::SUCCESS;
        }

        $output->writeln(sprintf('2FA untuk %s direset.', $email));
        $output->writeln('Secret dan kode pemulihan dihapus; token "Ingat saya" dicabut.');
        $output->writeln('Minta pengguna masuk dengan password, lalu daftarkan ulang aplikasi autentikator di /two-factor.');

        return ExitCode::SUCCESS;
    }
}
