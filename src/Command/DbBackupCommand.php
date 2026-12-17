<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Cli\Project\Bootstrapper;
use SmileCore\Cli\Support\ExitCode;
use SmileCore\Database\Connection\Connection;
use SmileCore\Exception\SmileException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

#[AsCommand(name: 'db:backup', description: 'Backup database ke file SQL memakai mysqldump')]
final class DbBackupCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this->addOption('output', null, InputOption::VALUE_REQUIRED, 'Path file backup (default: storage/backups/<database>-<waktu>.sql)');
        $this->addOption('mysqldump', null, InputOption::VALUE_REQUIRED, 'Binary mysqldump', 'mysqldump');
        $this->addOption('force', null, InputOption::VALUE_NONE, 'Timpa file backup yang sudah ada');
        $this->addOption('keep', null, InputOption::VALUE_REQUIRED, 'Simpan hanya N backup terbaru <database>-*.sql di direktori output');
        $this->setHelp(<<<'HELP'
Membuat backup logis database default ke satu file SQL. Password dikirim lewat
environment MYSQL_PWD, bukan argumen, agar tidak terlihat di daftar proses.

Contoh:
  php smile db:backup
  php smile db:backup --output=storage/backups/malam-ini.sql
  php smile db:backup --mysqldump=/usr/bin/mysqldump
  php smile db:backup --keep=14

Restore (buat database tujuan lebih dulu; dump tidak memuat CREATE DATABASE):
  mysql --host=127.0.0.1 --user=USER -p DATABASE < file.sql
HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $basePath = $this->projectBasePath($output);

        if ($basePath === null) {
            return ExitCode::CONFIG;
        }

        $keepOption = $input->getOption('keep');
        $keep = null;

        if ($keepOption !== null) {
            if ((!is_string($keepOption) && !is_int($keepOption)) || preg_match('/^[1-9][0-9]*$/', (string) $keepOption) !== 1) {
                $this->error($output, 'Opsi --keep harus bilangan bulat >= 1.');

                return ExitCode::USAGE;
            }

            $keep = (int) $keepOption;
        }

        try {
            $application = (new Bootstrapper())->boot($basePath);
        } catch (SmileException $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::CONFIG;
        }

        $connectionName = $application->config('database.default', 'mysql');
        $connectionName = is_string($connectionName) && $connectionName !== '' ? $connectionName : 'mysql';
        $config = $application->config('database.connections.' . $connectionName);

        if (!is_array($config)) {
            $this->error($output, sprintf('Config database.connections.%s tidak ditemukan.', $connectionName));

            return ExitCode::CONFIG;
        }

        $database = $config['database'] ?? null;

        if (!is_string($database) || $database === '') {
            $this->error($output, 'Nama database kosong di config/database.php.');

            return ExitCode::CONFIG;
        }

        $binaryOption = $input->getOption('mysqldump');
        $binary = $this->resolveBinary(is_string($binaryOption) ? $binaryOption : 'mysqldump');

        if ($binary === null) {
            $this->error($output, 'mysqldump tidak ditemukan. Pasang client MySQL atau tunjuk path lewat --mysqldump.');

            return ExitCode::PRECONDITION;
        }

        $target = $this->targetPath($basePath, $input->getOption('output'), $database);
        $relative = ltrim(substr($target, strlen($basePath)), '/');

        if ($target === '' || is_dir($target)) {
            $this->error($output, 'Path backup harus berupa nama file, bukan direktori.');

            return ExitCode::USAGE;
        }

        if (is_file($target) && $input->getOption('force') !== true) {
            $this->error($output, sprintf('File backup sudah ada: %s (gunakan --force untuk menimpa).', $relative));

            return ExitCode::CONFLICT;
        }

        $directory = dirname($target);

        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            $this->error($output, sprintf('Tidak dapat membuat direktori backup: %s', $directory));

            return ExitCode::FAILURE;
        }

        try {
            $version = $application->container()->get(Connection::class)->pdo()->getAttribute(\PDO::ATTR_SERVER_VERSION);
        } catch (Throwable $exception) {
            $this->error($output, 'Tidak dapat terhubung ke database: ' . $exception->getMessage());

            return ExitCode::DATABASE;
        }

        // MySQL menulis SET @@GLOBAL.GTID_PURGED yang gagal direstore ke server GTID lain;
        // MariaDB tidak mendukung opsi itu dan tidak menulisnya.
        $purgeGtid = is_string($version) && stripos($version, 'mariadb') === false;

        [$exitCode, $stderr] = $this->dump($binary, $config, $database, $target, $purgeGtid);

        if ($exitCode !== 0) {
            @unlink($target);
            $this->error($output, sprintf('mysqldump gagal (exit %d): %s', $exitCode, trim($stderr)));

            return ExitCode::DATABASE;
        }

        @chmod($target, 0600);

        $bytes = is_file($target) ? (int) filesize($target) : 0;
        $output->writeln(sprintf('Backup ditulis: %s (%s)', $relative, $this->formatBytes($bytes)));
        $output->writeln('Restore (database harus sudah ada): mysql --host=HOST --user=USER -p DATABASE < ' . $relative);

        if ($keep !== null) {
            $removed = $this->pruneBackups($directory, $database, $keep);
            $output->writeln(sprintf('Retensi backup: %d file lama dihapus (menyimpan %d terbaru).', $removed, $keep));
        }

        return ExitCode::SUCCESS;
    }

    /**
     * @param array<string, mixed> $config
     *
     * @return array{0: int, 1: string}
     */
    private function dump(string $binary, array $config, string $database, string $target, bool $purgeGtid): array
    {
        $command = [
            $binary,
            '--host=' . $this->stringValue($config, 'host', '127.0.0.1'),
            '--port=' . $this->stringValue($config, 'port', '3306'),
            '--user=' . $this->stringValue($config, 'username', ''),
            '--single-transaction',
            '--quick',
            '--skip-lock-tables',
            '--default-character-set=' . $this->stringValue($config, 'charset', 'utf8mb4'),
            '--result-file=' . $target,
            $database,
        ];

        if ($purgeGtid) {
            $command[] = '--set-gtid-purged=OFF';
        }

        $environment = getenv();

        if (!is_array($environment)) {
            $environment = [];
        }

        $password = $this->stringValue($config, 'password', '');

        if ($password !== '') {
            $environment['MYSQL_PWD'] = $password;
        }

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = proc_open($command, $descriptors, $pipes, null, $environment);

        if (!is_resource($process)) {
            return [ExitCode::FAILURE, 'Tidak dapat menjalankan mysqldump.'];
        }

        fclose($pipes[0]);
        stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        return [$exitCode, $stderr];
    }

    private function pruneBackups(string $directory, string $database, int $keep): int
    {
        $prefix = $database . '-';
        /** @var list<array{path: string, mtime: int, name: string}> $files */
        $files = [];

        foreach (scandir($directory) ?: [] as $entry) {
            if (!str_starts_with($entry, $prefix) || !str_ends_with($entry, '.sql')) {
                continue;
            }

            $path = $directory . '/' . $entry;

            if (!is_file($path) || is_link($path)) {
                continue;
            }

            $files[] = [
                'path' => $path,
                'mtime' => filemtime($path) ?: 0,
                'name' => $entry,
            ];
        }

        usort($files, static fn (array $a, array $b): int => ($b['mtime'] <=> $a['mtime']) ?: strcmp($b['name'], $a['name']));

        $removed = 0;

        foreach (array_slice($files, $keep) as $old) {
            if (@unlink($old['path'])) {
                $removed++;
            }
        }

        return $removed;
    }

    private function targetPath(string $basePath, mixed $output, string $database): string
    {
        $default = 'storage/backups/' . $database . '-' . gmdate('Ymd-His') . '.sql';
        $path = is_string($output) && $output !== '' ? $output : $default;

        if (preg_match('#^(?:/|[A-Za-z]:[\\\\/])#', $path) === 1) {
            return $path;
        }

        return rtrim($basePath, '/') . '/' . ltrim($path, '/');
    }

    /**
     * @param array<string, mixed> $config
     */
    private function stringValue(array $config, string $key, string $default): string
    {
        $value = $config[$key] ?? $default;

        return is_scalar($value) ? (string) $value : $default;
    }

    private function resolveBinary(string $binary): ?string
    {
        if (str_contains($binary, '/') || str_contains($binary, '\\')) {
            return is_executable($binary) ? $binary : null;
        }

        $path = getenv('PATH');
        $directories = is_string($path) ? explode(PATH_SEPARATOR, $path) : [];

        foreach ($directories as $directory) {
            foreach ([$binary, $binary . '.exe'] as $name) {
                $candidate = rtrim($directory, '/') . '/' . $name;

                if (is_executable($candidate)) {
                    return $candidate;
                }
            }
        }

        return null;
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes >= 1_048_576) {
            return sprintf('%.1f MB', $bytes / 1_048_576);
        }

        if ($bytes >= 1_024) {
            return sprintf('%.1f kB', $bytes / 1_024);
        }

        return $bytes . ' B';
    }
}
