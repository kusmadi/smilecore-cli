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

#[AsCommand(name: 'role:grant', description: 'Beri atau cabut permission dari role')]
final class RoleGrantCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this
            ->addArgument('role', InputArgument::REQUIRED, 'Nama role, mis. Admin')
            ->addArgument('permission', InputArgument::REQUIRED, 'Nama permission, mis. students.create')
            ->addOption('revoke', null, InputOption::VALUE_NONE, 'Cabut permission dari role')
            ->setHelp(<<<'HELP'
Contoh:
  php smile role:grant Admin students.create
  php smile role:grant Admin students.create --revoke

Role dan permission harus sudah dibuat dengan make:role / make:permission.
HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $basePath = $this->projectBasePath($output);

        if ($basePath === null) {
            return ExitCode::CONFIG;
        }

        $roleName = trim((string) $input->getArgument('role'));
        $permissionName = trim((string) $input->getArgument('permission'));

        try {
            $connection = (new Bootstrapper())->boot($basePath)->container()->get(Connection::class);

            $role = $connection->table('roles')->where('name', $roleName)->first();
            $permission = $connection->table('permissions')->where('name', $permissionName)->first();

            if ($role === null) {
                $this->error($output, sprintf('Role "%s" tidak ditemukan. Buat dulu: php smile make:role %s', $roleName, $roleName));

                return ExitCode::NOT_FOUND;
            }

            if ($permission === null) {
                $this->error($output, sprintf('Permission "%s" tidak ditemukan. Buat dulu: php smile make:permission %s', $permissionName, $permissionName));

                return ExitCode::NOT_FOUND;
            }

            $roleId = (int) ($role['id'] ?? 0);
            $permissionId = (int) ($permission['id'] ?? 0);

            $exists = $connection->table('role_permission')
                ->where('role_id', $roleId)
                ->where('permission_id', $permissionId)
                ->exists();

            if ($input->getOption('revoke') === true) {
                if ($exists) {
                    $connection->table('role_permission')
                        ->where('role_id', $roleId)
                        ->where('permission_id', $permissionId)
                        ->delete();
                }

                $output->writeln(sprintf('Permission "%s" dicabut dari role "%s".', $permissionName, $roleName));

                return ExitCode::SUCCESS;
            }

            if (!$exists) {
                $connection->table('role_permission')->insert([
                    'role_id' => $roleId,
                    'permission_id' => $permissionId,
                    'created_at' => gmdate('Y-m-d H:i:s'),
                    'updated_at' => gmdate('Y-m-d H:i:s'),
                ]);
            }

            $output->writeln(sprintf('Permission "%s" diberikan ke role "%s".', $permissionName, $roleName));
        } catch (PDOException $exception) {
            $this->error($output, 'Tabel RBAC belum ada. Jalankan `php smile auth:install` lalu `php smile migrate`.');

            return ExitCode::DATABASE;
        } catch (ConfigurationException|SmileException $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::CONFIG;
        }

        return ExitCode::SUCCESS;
    }
}
