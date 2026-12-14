<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Cli\Generator\FileGenerator;
use SmileCore\Cli\Project\ProjectDetector;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Commands that need an application root and/or a booted application.
 */
abstract class ProjectCommand extends Command
{
    protected function projectBasePath(OutputInterface $output): ?string
    {
        $path = ProjectDetector::detect();

        if ($path === null) {
            $this->error($output, 'Tidak berada di dalam proyek SmileCore (bootstrap/app.php + composer.json tidak ditemukan).');
        }

        return $path;
    }

    /**
     * Stubs travel with this package, so generators work before the project's vendor is built.
     */
    protected function generator(): FileGenerator
    {
        return new FileGenerator(dirname(__DIR__, 2) . '/stubs');
    }
}
