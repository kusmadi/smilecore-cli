<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Cli\Project\Bootstrapper;
use SmileCore\Cli\Project\ProjectDetector;
use SmileCore\Cli\Support\ExitCode;
use SmileCore\Exception\SmileException;
use SmileCore\Foundation\Version;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'version', description: 'Tampilkan versi SmileCore, PHP, dan aplikasi saat ini')]
final class VersionCommand extends Command
{
    protected function configure(): void
    {
        $this->addOption('json', null, InputOption::VALUE_NONE, 'Keluarkan hasil sebagai JSON');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $php = PHP_VERSION;
        $projectPath = ProjectDetector::detect();
        $appName = null;
        $appEnv = null;
        $warnings = [];

        if ($projectPath !== null) {
            try {
                $application = (new Bootstrapper())->boot($projectPath);
                $appName = (string) $application->config('app.name', '');
                $appEnv = $application->environment();
            } catch (SmileException $exception) {
                $warnings[] = 'Aplikasi di ' . $projectPath . ' gagal di-boot: ' . $exception->getMessage();
            }
        }

        if ($input->getOption('json') === true) {
            $output->writeln((string) json_encode([
                'smilecore' => Version::current(),
                'php' => $php,
                'project' => $projectPath,
                'app_name' => $appName,
                'app_env' => $appEnv,
                'warnings' => $warnings,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return ExitCode::SUCCESS;
        }

        $output->writeln(sprintf('SmileCore %s', Version::current()));
        $output->writeln(sprintf('PHP       %s (%s)', $php, PHP_SAPI));

        if ($projectPath === null) {
            $output->writeln('Proyek    tidak terdeteksi (jalankan di dalam proyek SmileCore)');
        } else {
            $output->writeln(sprintf('Proyek    %s', $projectPath));
            $output->writeln(sprintf('Aplikasi  %s', $appName ?? '-'));
            $output->writeln(sprintf('Env       %s', $appEnv ?? '-'));
        }

        foreach ($warnings as $warning) {
            $this->error($output, 'Peringatan: ' . $warning);
        }

        return ExitCode::SUCCESS;
    }
}
