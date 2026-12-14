<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Cli\Project\ProjectDetector;
use SmileCore\Cli\Support\ExitCode;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'serve', description: 'Jalankan server pengembangan PHP di alamat loopback')]
final class ServeCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->addOption('host', null, InputOption::VALUE_REQUIRED, 'Host (default 127.0.0.1)', '127.0.0.1')
            ->addOption('port', null, InputOption::VALUE_REQUIRED, 'Port (default 8000)', '8000')
            ->setHelp(<<<'HELP'
Menjalankan server bawaan PHP untuk pengembangan. Bukan untuk produksi.

Contoh:
  php smile serve
  php smile serve --port=8080
HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $projectPath = ProjectDetector::detect();

        if ($projectPath === null) {
            $this->error($output, 'Tidak berada di dalam proyek SmileCore (bootstrap/app.php + composer.json tidak ditemukan).');

            return ExitCode::CONFIG;
        }

        $host = (string) $input->getOption('host');
        $port = (string) $input->getOption('port');

        if (preg_match('/^[A-Za-z0-9.\-:\[\]]+$/', $host) !== 1) {
            $this->error($output, 'Host tidak valid.');

            return ExitCode::USAGE;
        }

        if (preg_match('/^\d{1,5}$/', $port) !== 1 || (int) $port < 1 || (int) $port > 65535) {
            $this->error($output, 'Port harus angka 1–65535.');

            return ExitCode::USAGE;
        }

        $output->writeln(sprintf('SmileCore dev server: http://%s:%s (Ctrl-C untuk berhenti)', $host, $port));

        // The built-in server sends no cache headers for static files, so a normal reload
        // keeps old CSS/JS. The router answers with no-store and serves files itself.
        $router = dirname(__DIR__, 2) . '/resources/dev-router.php';

        if (!is_file($router)) {
            $this->error($output, sprintf('Router dev server tidak ditemukan: %s', $router));

            return ExitCode::FAILURE;
        }

        // PHP_BINARY, not "php": the dev server must run the same PHP that started the
        // command, otherwise a project needing 8.5 is served by whatever is first in PATH.
        // The argument list skips the shell, so no quoting and no `cd` are needed.
        $process = proc_open(
            [PHP_BINARY, '-S', $host . ':' . $port, '-t', 'public', $router],
            [STDIN, STDOUT, STDERR],
            $pipes,
            $projectPath,
        );

        if (!is_resource($process)) {
            $this->error($output, 'Server PHP tidak dapat dijalankan.');

            return ExitCode::FAILURE;
        }

        $exitCode = proc_close($process);

        return $exitCode >= 0 ? $exitCode : ExitCode::FAILURE;
    }
}
