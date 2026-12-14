<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use PDOException;
use SmileCore\Cli\Project\Bootstrapper;
use SmileCore\Cli\Support\ExitCode;
use SmileCore\Database\Connection\Connection;
use SmileCore\Exception\ConfigurationException;
use SmileCore\Exception\SmileException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'role:assign', description: 'Beri atau cabut role dari pengguna')]
final class RoleAssignCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this
            ->addArgument('role', InputArgument::REQUIRED, 'Nama role, mis. Admin')
            ->addArgument('email', InputArgument::REQUIRED, 'Email pengguna, mis. budi@sekolah.test')
            ->addOption('revoke', null, InputOption::VALUE_NONE, 'Cabut role dari pengguna')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Izinkan mencabut role sistem terakhir dari pengguna aktif')
            ->setHelp(<<<'HELP'
Contoh:
  php smile role:assign Admin budi@sekolah.test
  php smile role:assign Admin budi@sekolah.test --revoke

Role harus sudah dibuat dengan make:role; pengguna harus sudah terdaftar.
Perintah aman dijalankan berulang: role yang sudah dimiliki tidak digandakan.

Pengaman: mencabut role sistem (is_system) dari pengguna aktif ditolak bila itu
menyisakan tidak ada satu pun pengguna aktif dengan role sistem, agar akses admin
tidak terkunci tanpa sengaja. Pakai --force hanya jika penolakan itu disengaja.

Exit code: 0 sukses, 2 pemakaian salah, 3 proyek/konfigurasi tidak valid,
4 database gagal, 5 penolakan pengaman (butuh --force), 6 role/pengguna tidak ditemukan.
HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $basePath = $this->projectBasePath($output);

        if ($basePath === null) {
            return ExitCode::CONFIG;
        }

        $roleName = trim((string) $input->getArgument('role'));
        $email = mb_strtolower(trim((string) $input->getArgument('email')));

        if (preg_match('/^[A-Za-z][A-Za-z0-9 _-]{0,79}$/', $roleName) !== 1) {
            $this->error($output, 'Nama role tidak valid. Gunakan huruf/angka/spasi/-/_, maksimal 80 karakter.');

            return ExitCode::USAGE;
        }

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 190) {
            $this->error($output, 'Email tidak valid. Contoh: budi@sekolah.test');

            return ExitCode::USAGE;
        }

        try {
            $connection = (new Bootstrapper())->boot($basePath)->container()->get(Connection::class);

            $role = $connection->table('roles')->where('name', $roleName)->first();
            $user = $connection->table('users')->where('email', $email)->first();

            if ($role === null) {
                $this->error($output, sprintf('Role "%s" tidak ditemukan. Buat dulu: php smile make:role %s', $roleName, $roleName));

                return ExitCode::NOT_FOUND;
            }

            if ($user === null) {
                $this->error($output, sprintf('Pengguna dengan email "%s" tidak ditemukan.', $email));

                return ExitCode::NOT_FOUND;
            }

            $roleId = (int) ($role['id'] ?? 0);
            $userId = (int) ($user['id'] ?? 0);

            $exists = $connection->table('user_role')
                ->where('user_id', $userId)
                ->where('role_id', $roleId)
                ->exists();

            if ($input->getOption('revoke') === true) {
                if ($exists && $this->wouldRemoveLastActiveSystemUser($connection, $userId, $roleId)) {
                    if ($input->getOption('force') !== true) {
                        $this->error($output, 'Penolakan: ini role sistem terakhir untuk satu-satunya pengguna aktif; akses admin bisa terkunci. Jalankan ulang dengan --force hanya jika ini disengaja.');

                        return ExitCode::VALIDATION;
                    }
                }

                if ($exists) {
                    $connection->table('user_role')
                        ->where('user_id', $userId)
                        ->where('role_id', $roleId)
                        ->delete();
                }

                $output->writeln(sprintf('Role "%s" dicabut dari "%s".', $roleName, $email));

                return ExitCode::SUCCESS;
            }

            if (!$exists) {
                $connection->table('user_role')->insert([
                    'user_id' => $userId,
                    'role_id' => $roleId,
                    'created_at' => gmdate('Y-m-d H:i:s'),
                    'updated_at' => gmdate('Y-m-d H:i:s'),
                ]);
            }

            $output->writeln(sprintf('Role "%s" diberikan ke "%s".', $roleName, $email));
        } catch (PDOException $exception) {
            $this->error($output, 'Tabel RBAC belum ada. Jalankan `php smile auth:install` lalu `php smile migrate`.');

            return ExitCode::DATABASE;
        } catch (ConfigurationException|SmileException $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::CONFIG;
        }

        return ExitCode::SUCCESS;
    }

    /**
     * Mencegah lockout: role sistem terakhir milik satu-satunya pengguna aktif.
     * Role non-sistem, pengguna non-aktif, atau pengguna yang masih punya role
     * sistem lain tidak dikunci.
     */
    private function wouldRemoveLastActiveSystemUser(Connection $connection, int $userId, int $roleId): bool
    {
        $role = $connection->table('roles')->where('id', $roleId)->first();

        if ($role === null || (int) ($role['is_system'] ?? 0) !== 1) {
            return false;
        }

        $user = $connection->table('users')->where('id', $userId)->first();

        if ($user === null || (string) ($user['status'] ?? 'active') !== 'active') {
            return false;
        }

        $systemRoleIds = [];

        foreach ($connection->table('roles')->where('is_system', 1)->get() as $systemRole) {
            $systemRoleIds[] = (int) ($systemRole['id'] ?? 0);
        }

        $hasAnotherSystemRole = $connection->table('user_role')
            ->where('user_id', $userId)
            ->where('role_id', '!=', $roleId)
            ->whereIn('role_id', $systemRoleIds)
            ->exists();

        if ($hasAnotherSystemRole) {
            return false;
        }

        $otherUserIds = [];

        foreach ($connection->table('user_role')
            ->whereIn('role_id', $systemRoleIds)
            ->where('user_id', '!=', $userId)
            ->get() as $assignment) {
            $otherUserIds[] = (int) ($assignment['user_id'] ?? 0);
        }

        if ($otherUserIds === []) {
            return true;
        }

        return (int) $connection->table('users')
            ->whereIn('id', $otherUserIds)
            ->where('status', 'active')
            ->count() === 0;
    }
}
