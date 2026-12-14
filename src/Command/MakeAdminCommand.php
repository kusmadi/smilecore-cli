<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Cli\Support\ExitCode;
use SmileCore\UiGenerator\UiGenerator;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'make:admin', description: 'Buat panel admin Svelte 5 (Aurora UI): shell, sidebar, dashboard, profil, pengaturan')]
final class MakeAdminCommand extends GeneratorCommand
{
    private const THEMES = ['aurora', 'aurora-dark', 'aurora-light'];

    protected function configure(): void
    {
        $this
            ->addOption('title', null, InputOption::VALUE_REQUIRED, 'Judul panel admin', 'Admin')
            ->addOption('theme', null, InputOption::VALUE_REQUIRED, 'Tema awal: ' . implode('|', self::THEMES), 'aurora')
            ->addOption('aurora-path', null, InputOption::VALUE_REQUIRED, 'Lokasi npm @smilecore/aurora', UiGenerator::AURORA_PATH)
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Cetak rencana file tanpa menulis apa pun')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Timpa file hasil generator yang sudah berubah (dibuat .bak)')
            ->setHelp(<<<'HELP'
Contoh:
  php smile make:admin
  php smile make:admin --title="Admin Sekolah" --theme=aurora-dark
  php smile make:admin --dry-run

Menghasilkan panel admin Svelte 5 yang memakai package @smilecore/aurora:
shell + sidebar permission-aware, navbar, dashboard (agregat + chart), profil,
pengaturan, notification center, theme switcher, dan view PHP /admin.

Prasyarat: Auth sudah terpasang (php smile auth:install), karena /admin dan
/admin/api/* dilindungi middleware Authenticate.

Setelah generate:
  cd resources/js/admin && npm install && npm run build
  php smile serve   # buka /admin setelah login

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
            $this->error($output, 'Panel admin membutuhkan Auth. Jalankan: php smile auth:install');

            return ExitCode::PRECONDITION;
        }

        $theme = $input->getOption('theme');
        $theme = is_string($theme) ? strtolower($theme) : 'aurora';

        if (!in_array($theme, self::THEMES, true)) {
            $this->error($output, sprintf('Tema "%s" tidak dikenal. Pilihan: %s.', $theme, implode(', ', self::THEMES)));

            return ExitCode::USAGE;
        }

        $title = $input->getOption('title');
        $auroraPath = $input->getOption('aurora-path');
        $generator = new UiGenerator($basePath);
        $plan = $generator->admin(
            is_string($title) ? $title : 'Admin',
            $theme,
            is_string($auroraPath) && $auroraPath !== '' ? $auroraPath : UiGenerator::AURORA_PATH,
        );

        return $this->finish($plan, $input, $output, $basePath, [
            'cd resources/js/admin && npm install && npm run build',
            'php smile serve  →  buka /admin setelah login',
            'php smile bake crud <Model> --ui  untuk menambah halaman CRUD',
        ]);
    }
}
