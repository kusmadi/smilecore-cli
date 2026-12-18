<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Cli\Support\ExitCode;
use SmileCore\Theme\ThemeManager;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'theme:list', description: 'Tampilkan tema terpasang dan tema bawaan yang tersedia')]
final class ThemeListCommand extends ProjectCommand
{
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $basePath = $this->projectBasePath($output);

        if ($basePath === null) {
            return ExitCode::CONFIG;
        }

        $manager = new ThemeManager($basePath);
        $active = $manager->current();
        $table = new Table($output);
        $table->setHeaders(['Tema', 'Versi', 'Status', 'Keterangan']);
        $rows = [];

        foreach ($manager->installed() as $name) {
            $metadata = $manager->metadata($name);
            $rows[$name] = [
                $name,
                is_scalar($metadata['version'] ?? null) ? (string) $metadata['version'] : '-',
                $active === $name ? 'aktif' : 'terpasang',
                is_scalar($metadata['description'] ?? null) ? (string) $metadata['description'] : '-',
            ];
        }

        if (!isset($rows['aurora'])) {
            $bundled = $manager->bundled('aurora');

            if ($bundled !== null) {
                $rows['aurora'] = ['aurora', '-', 'tersedia (bawaan)', 'Jalankan: php smile theme:install aurora'];
            }
        }

        ksort($rows);

        foreach ($rows as $row) {
            $table->addRow($row);
        }

        $table->render();

        return ExitCode::SUCCESS;
    }
}
