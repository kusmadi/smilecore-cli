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

#[AsCommand(name: 'make:role', description: 'Buat role RBAC di database')]
final class MakeRoleCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this
            ->addArgument('name', InputArgument::REQUIRED, 'Nama role, mis. Admin')
            ->addOption('label', null, InputOption::VALUE_REQUIRED, 'Label tampilan (default: nama role)')
            ->addOption('system', null, InputOption::VALUE_NONE, 'Tandai sebagai role sistem (semua permission)')
            ->setHelp(<<<'HELP'
Contoh:
  php smile make:role Admin
  php smile make:role SuperAdmin --system
  php smile make:role Editor --label="Editor Konten"

Role disimpan di tabel roles; jalankan `php smile migrate` setelah auth:install.
HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $basePath = $this->projectBasePath($output);

        if ($basePath === null) {
            return ExitCode::CONFIG;
        }

        $name = trim((string) $input->getArgument('name'));

        if (preg_match('/^[A-Za-z][A-Za-z0-9 _-]{0,79}$/', $name) !== 1) {
            $this->error($output, 'Nama role tidak valid. Gunakan huruf/angka/spasi/-/_, maksimal 80 karakter.');

            return ExitCode::USAGE;
        }

        $label = $input->getOption('label');
        $label = is_string($label) && trim($label) !== '' ? trim($label) : $name;

        try {
            $connection = (new Bootstrapper())->boot($basePath)->container()->get(Connection::class);

            $existing = $connection->table('roles')->where('name', $name)->first();

            if ($existing !== null) {
                $output->writeln(sprintf('Role "%s" sudah ada (id %s).', $name, (string) ($existing['id'] ?? '')));

                return ExitCode::SUCCESS;
            }

            $id = $connection->table('roles')->insertGetId([
                'name' => $name,
                'label' => $label,
                'is_system' => $input->getOption('system') === true ? 1 : 0,
                'created_at' => gmdate('Y-m-d H:i:s'),
                'updated_at' => gmdate('Y-m-d H:i:s'),
            ]);
        } catch (PDOException $exception) {
            $this->error($output, 'Tabel roles belum ada. Jalankan `php smile auth:install` lalu `php smile migrate`.');

            return ExitCode::DATABASE;
        } catch (ConfigurationException|SmileException $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::CONFIG;
        }

        $output->writeln(sprintf('Role "%s" dibuat (id %d).', $name, $id));

        return ExitCode::SUCCESS;
    }
}
