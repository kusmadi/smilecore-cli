<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Cli\Project\Bootstrapper;
use SmileCore\Cli\Support\ExitCode;
use SmileCore\Schedule\CronExpression;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

#[AsCommand(name: 'schedule:run', description: 'Jalankan task terjadwal dari config/schedule.php yang jatuh tempo')]
final class ScheduleRunCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this
            ->addOption('force', null, InputOption::VALUE_NONE, 'Jalankan semua task tanpa memeriksa jadwal')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Tampilkan task yang akan dijalankan tanpa menjalankannya')
            ->addOption('task', null, InputOption::VALUE_REQUIRED, 'Hanya jalankan task dengan nama ini');

        $this->setHelp(<<<'HELP'
Menjalankan task yang terdaftar di config/schedule.php dan jatuh tempo pada menit ini.
Cocok untuk cron setiap menit di shared hosting:

  * * * * * cd /home/USER/smilecore && php smile schedule:run >/dev/null 2>&1

Task di config berisi nama, ekspresi cron 5 field, dan command SmileCore:

  'tasks' => [
      ['name' => 'queue', 'cron' => '* * * * *', 'command' => 'queue:work --max-jobs=100'],
      ['name' => 'backup', 'cron' => '30 3 * * *', 'command' => 'db:backup --keep=14'],
  ],

Contoh:
  php smile schedule:run
  php smile schedule:run --dry-run
  php smile schedule:run --task=queue --force

Exit: 0 berhasil, 1 ada task gagal, 2 opsi tidak valid, 3 bukan proyek/config salah.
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
        } catch (Throwable $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::CONFIG;
        }

        $rawTasks = $application->config('schedule.tasks', []);
        $rawTasks = is_array($rawTasks) ? $rawTasks : [];
        $tasks = [];

        foreach ($rawTasks as $index => $raw) {
            if (!is_array($raw)) {
                $this->error($output, sprintf('Task jadwal #%s harus berupa array.', (string) $index));

                return ExitCode::CONFIG;
            }

            $name = $raw['name'] ?? null;
            $cron = $raw['cron'] ?? null;
            $command = $raw['command'] ?? null;

            if (!is_string($name) || trim($name) === '' || !is_string($cron) || trim($cron) === '' || !is_string($command) || trim($command) === '') {
                $this->error($output, sprintf('Task jadwal #%s membutuhkan name, cron, dan command berupa string.', (string) $index));

                return ExitCode::CONFIG;
            }

            if (isset($tasks[$name])) {
                $this->error($output, sprintf('Nama task jadwal "%s" ganda.', $name));

                return ExitCode::CONFIG;
            }

            try {
                $expression = new CronExpression($cron);
            } catch (Throwable $exception) {
                $this->error($output, $exception->getMessage());

                return ExitCode::CONFIG;
            }

            $timeout = $raw['timeout'] ?? 60;

            if (!is_int($timeout) && !(is_string($timeout) && ctype_digit($timeout))) {
                $this->error($output, sprintf('Timeout task "%s" harus bilangan bulat >= 1.', $name));

                return ExitCode::CONFIG;
            }

            $tasks[$name] = [
                'name' => $name,
                'cron' => $expression,
                'command' => trim($command),
                'enabled' => ($raw['enabled'] ?? true) !== false,
                'timeout' => max(1, (int) $timeout),
            ];
        }

        $taskOption = $input->getOption('task');

        if ($taskOption !== null && (!is_string($taskOption) || !isset($tasks[$taskOption]))) {
            $this->error($output, sprintf('Task jadwal "%s" tidak ditemukan.', is_string($taskOption) ? $taskOption : ''));

            return ExitCode::USAGE;
        }

        $force = $input->getOption('force') === true;
        $dryRun = $input->getOption('dry-run') === true;
        $due = [];

        foreach ($tasks as $name => $task) {
            if (!$task['enabled']) {
                continue;
            }

            if (is_string($taskOption) && $name !== $taskOption) {
                continue;
            }

            if (!$force && !$task['cron']->matches()) {
                continue;
            }

            $due[] = $task;
        }

        if ($due === []) {
            if ($dryRun) {
                $output->writeln('Tidak ada task yang jatuh tempo.');
            }

            return ExitCode::SUCCESS;
        }

        $failed = 0;

        foreach ($due as $task) {
            if ($dryRun) {
                $output->writeln(sprintf('Akan dijalankan: %s [%s] %s', $task['name'], $task['cron']->expression(), $task['command']));

                continue;
            }

            $result = $this->runTask($basePath, $task['command'], $task['timeout']);
            $status = $result['exit_code'] === 0 ? 'OK' : 'GAGAL';
            $output->writeln(sprintf('[%s] %s: %s (exit %d)', $task['name'], $status, $task['command'], $result['exit_code']));

            $combined = trim($result['output']);

            if ($combined !== '') {
                foreach (explode("\n", $combined) as $line) {
                    $output->writeln('  ' . $line);
                }
            }

            if ($result['exit_code'] !== 0) {
                $failed++;
            }
        }

        return $failed > 0 ? ExitCode::FAILURE : ExitCode::SUCCESS;
    }

    /**
     * @return array{exit_code: int, output: string}
     */
    private function runTask(string $basePath, string $command, int $timeout): array
    {
        $smile = $basePath . '/smile';

        if (!is_file($smile)) {
            return ['exit_code' => 1, 'output' => 'File smile tidak ditemukan di akar proyek.'];
        }

        $parts = preg_split('/\s+/', trim($command)) ?: [];
        $arguments = array_values(array_filter($parts, static fn (string $part): bool => $part !== ''));
        $process = proc_open(
            array_merge([PHP_BINARY, $smile], $arguments),
            [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ],
            $pipes,
            $basePath,
            null,
        );

        if (!is_resource($process)) {
            return ['exit_code' => 1, 'output' => 'Tidak dapat menjalankan command.'];
        }

        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $deadline = microtime(true) + $timeout;
        $output = '';
        $exitCode = null;
        $timedOut = false;

        while (true) {
            $output .= (string) stream_get_contents($pipes[1]);
            $output .= (string) stream_get_contents($pipes[2]);
            $status = proc_get_status($process);

            if (!$status['running']) {
                $exitCode = $status['exitcode'];

                break;
            }

            if (microtime(true) >= $deadline) {
                $timedOut = true;
                proc_terminate($process, 9);

                break;
            }

            usleep(20_000);
        }

        $output .= (string) stream_get_contents($pipes[1]);
        $output .= (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $closed = proc_close($process);

        if ($exitCode === null || $exitCode < 0) {
            $exitCode = $closed;
        }

        if ($timedOut) {
            return ['exit_code' => 124, 'output' => trim($output . "\nTimeout setelah {$timeout} detik.")];
        }

        return ['exit_code' => $exitCode, 'output' => $output];
    }
}
