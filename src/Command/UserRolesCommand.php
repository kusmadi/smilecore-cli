<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use PDOException;
use SmileCore\Auth\Auth;
use SmileCore\Auth\Rbac;
use SmileCore\Auth\User;
use SmileCore\Cli\Project\Bootstrapper;
use SmileCore\Cli\Support\ExitCode;
use SmileCore\Database\Connection\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

#[AsCommand(name: 'user:roles', description: 'Tampilkan role yang dimiliki satu pengguna')]
final class UserRolesCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'Email pengguna, mis. budi@sekolah.test')
            ->addOption('json', null, InputOption::VALUE_NONE, 'Keluarkan sebagai JSON')
            ->setHelp(<<<'HELP'
Contoh:
  php smile user:roles budi@sekolah.test
  php smile user:roles budi@sekolah.test --json

Memakai email yang sama dengan `role:assign`, sehingga hasil penugasan bisa diperiksa
tanpa query database manual.

Exit code: 0 sukses, 2 email tidak valid, 3 proyek/konfigurasi tidak valid,
4 tabel RBAC/database gagal, 6 pengguna tidak ditemukan.
HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $basePath = $this->projectBasePath($output);

        if ($basePath === null) {
            return ExitCode::CONFIG;
        }

        $email = mb_strtolower(trim((string) $input->getArgument('email')));

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 190) {
            $this->error($output, 'Email tidak valid. Contoh: budi@sekolah.test');

            return ExitCode::USAGE;
        }

        try {
            $application = (new Bootstrapper())->boot($basePath);
            $connection = $application->container()->get(Connection::class);
            $auth = $application->container()->get(Auth::class);

            if (!$auth instanceof Auth) {
                $this->error($output, 'Autentikasi belum terpasang. Jalankan: php smile auth:install');

                return ExitCode::CONFIG;
            }

            $class = $auth->userModel();
            $user = $class::query()->where('email', $email)->first();

            if (!$user instanceof User) {
                $this->error($output, sprintf('Pengguna dengan email "%s" tidak ditemukan.', $email));

                return ExitCode::NOT_FOUND;
            }

            $userId = (int) $user->getKey();
            $roles = (new Rbac($connection))->roles($userId);
        } catch (PDOException $exception) {
            $this->error($output, 'Tabel RBAC belum ada. Jalankan `php smile auth:install` lalu `php smile migrate`.');

            return ExitCode::DATABASE;
        } catch (Throwable $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::CONFIG;
        }

        if ($input->getOption('json') === true) {
            $output->writeln((string) json_encode([
                'email' => $email,
                'user_id' => $userId,
                'roles' => array_values($roles),
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

            return ExitCode::SUCCESS;
        }

        if ($roles === []) {
            $output->writeln(sprintf('%s (id %d) belum punya role.', $email, $userId));

            return ExitCode::SUCCESS;
        }

        $output->writeln(sprintf('%s (id %d):', $email, $userId));

        foreach ($roles as $role) {
            $output->writeln('  - ' . $role);
        }

        return ExitCode::SUCCESS;
    }
}
