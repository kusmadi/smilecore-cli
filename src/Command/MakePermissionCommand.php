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
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'make:permission', description: 'Buat permission RBAC di database')]
final class MakePermissionCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this->addArgument('name', InputArgument::REQUIRED, 'Nama permission, mis. students.create');
        $this->setHelp(<<<'HELP'
Contoh:
  php smile make:permission students.create
  php smile make:permission students.view

Grup permission diambil dari bagian sebelum titik (students), dan dipakai untuk
mengelompokkan permission di UI.
HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $basePath = $this->projectBasePath($output);

        if ($basePath === null) {
            return ExitCode::CONFIG;
        }

        $name = trim((string) $input->getArgument('name'));

        if (preg_match('/^[a-z][a-z0-9_-]*(?:\.[a-z][a-z0-9_-]*)*$/', $name) !== 1) {
            $this->error($output, 'Nama permission tidak valid. Contoh: students.create');

            return ExitCode::USAGE;
        }

        $group = str_contains($name, '.') ? explode('.', $name, 2)[0] : 'general';

        try {
            $connection = (new Bootstrapper())->boot($basePath)->container()->get(Connection::class);

            $existing = $connection->table('permissions')->where('name', $name)->first();

            if ($existing !== null) {
                $output->writeln(sprintf('Permission "%s" sudah ada (id %s).', $name, (string) ($existing['id'] ?? '')));

                return ExitCode::SUCCESS;
            }

            $id = $connection->table('permissions')->insertGetId([
                'name' => $name,
                'group' => $group,
                'created_at' => gmdate('Y-m-d H:i:s'),
                'updated_at' => gmdate('Y-m-d H:i:s'),
            ]);
        } catch (PDOException $exception) {
            $this->error($output, 'Tabel permissions belum ada. Jalankan `php smile auth:install` lalu `php smile migrate`.');

            return ExitCode::DATABASE;
        } catch (ConfigurationException|SmileException $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::CONFIG;
        }

        $output->writeln(sprintf('Permission "%s" dibuat (id %d, grup %s).', $name, $id, $group));

        return ExitCode::SUCCESS;
    }
}
