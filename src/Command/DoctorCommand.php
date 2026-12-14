<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Cli\Project\Bootstrapper;
use SmileCore\Cli\Project\ProjectDetector;
use SmileCore\Cli\Support\ExitCode;
use SmileCore\Diagnostics\Check;
use SmileCore\Diagnostics\DiagnosticStatus;
use SmileCore\Diagnostics\Doctor;
use SmileCore\Exception\ConfigurationException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'doctor', description: 'Diagnostik lingkungan: PHP, ekstensi, APP_KEY, direktori writable')]
final class DoctorCommand extends Command
{
    protected function configure(): void
    {
        $this->addOption('json', null, InputOption::VALUE_NONE, 'Keluarkan laporan sebagai JSON');
        $this->setHelp(<<<'HELP'
Memeriksa prasyarat runtime SmileCore dan keluar dengan kode 8 bila ada FAIL.

Contoh:
  php smile doctor
  php smile doctor --json
HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $projectPath = ProjectDetector::detect();

        if ($projectPath === null) {
            $this->error($output, 'Tidak berada di dalam proyek SmileCore (bootstrap/app.php + composer.json tidak ditemukan).');

            return ExitCode::CONFIG;
        }

        try {
            $application = (new Bootstrapper())->boot($projectPath);
        } catch (ConfigurationException $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::CONFIG;
        }

        $report = (new Doctor($application))->run();

        if ($input->getOption('json') === true) {
            $output->writeln((string) json_encode(
                $report->toArray() + ['project' => $projectPath],
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES,
            ));

            return $report->hasFailures() ? ExitCode::PRECONDITION : ExitCode::SUCCESS;
        }

        $output->writeln(sprintf('SmileCore doctor — %s', $projectPath));
        $output->writeln('');

        $table = new Table($output);
        $table->setHeaders(['Status', 'Pemeriksaan', 'Detail']);

        foreach ($report->checks() as $check) {
            $table->addRow([$this->label($check), $check->name, $check->detail]);
        }

        $table->render();

        $output->writeln('');
        $output->writeln(sprintf(
            '%d OK, %d WARN, %d FAIL',
            $report->count(DiagnosticStatus::Ok),
            $report->count(DiagnosticStatus::Warn),
            $report->count(DiagnosticStatus::Fail),
        ));

        if ($report->hasFailures()) {
            $this->error($output, 'Prasyarat belum terpenuhi. Perbaiki item FAIL sebelum melanjutkan.');

            return ExitCode::PRECONDITION;
        }

        return ExitCode::SUCCESS;
    }

    private function label(Check $check): string
    {
        return match ($check->status) {
            DiagnosticStatus::Ok => '<info>OK</info>',
            DiagnosticStatus::Warn => '<comment>WARN</comment>',
            DiagnosticStatus::Fail => '<error>FAIL</error>',
        };
    }
}
