<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Cli\Support\ExitCode;
use SmileCore\UiGenerator\UiGenerator;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'make:dashboard', description: 'Buat/perbarui halaman dashboard admin (statistik, chart, aktivitas)')]
final class MakeDashboardCommand extends GeneratorCommand
{
    protected function configure(): void
    {
        $this
            ->addOption('title', null, InputOption::VALUE_REQUIRED, 'Judul dashboard', 'Dasbor')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Cetak rencana file tanpa menulis apa pun')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Timpa file hasil generator yang sudah berubah (dibuat .bak)')
            ->setHelp(<<<'HELP'
Contoh:
  php smile make:dashboard
  php smile make:dashboard --title="Ringkasan Sekolah"

Menghasilkan halaman dashboard + endpoint agregat /admin/api/dashboard.
Bila panel admin belum ada, shell admin dasar ikut dibuat agar hasilnya jalan.

Dashboard hanya mengirim COUNT dan beberapa baris terbaru (limit 1–20); atur
metrik/chart di config/dashboard.php. Setiap entri boleh punya `permission`.

Exit code: 0 sukses, 2 pemakaian salah, 3 proyek tidak valid, 7 konflik file,
8 prasyarat belum terpenuhi (Auth belum dipasang).
HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $basePath = $this->projectBasePath($output);

        if ($basePath === null) {
            return ExitCode::CONFIG;
        }

        if (!$this->authInstalled($basePath)) {
            $this->error($output, 'Dashboard admin membutuhkan Auth. Jalankan: php smile auth:install');

            return ExitCode::PRECONDITION;
        }

        $title = $input->getOption('title');
        $plan = (new UiGenerator($basePath))->dashboard(is_string($title) ? $title : 'Dasbor');

        return $this->finish($plan, $input, $output, $basePath, [
            'Atur metrik/chart di config/dashboard.php',
            'Bangun ulang aset: cd resources/js/admin && npm run build',
        ]);
    }
}
