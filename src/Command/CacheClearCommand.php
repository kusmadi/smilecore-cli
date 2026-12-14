<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Cache\Cache;
use SmileCore\Cli\Project\Bootstrapper;
use SmileCore\Cli\Support\ExitCode;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

#[AsCommand(name: 'cache:clear', description: 'Kosongkan cache aplikasi')]
final class CacheClearCommand extends ProjectCommand
{
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $basePath = $this->projectBasePath($output);

        if ($basePath === null) {
            return ExitCode::CONFIG;
        }

        try {
            $app = (new Bootstrapper())->boot($basePath);
            $cache = $app->container()->get(Cache::class);
            $cache->flush();
        } catch (Throwable $exception) {
            $this->error($output, sprintf('Cache tidak dapat dibersihkan: %s', $exception->getMessage()));

            return ExitCode::FAILURE;
        }

        $output->writeln('Cache aplikasi dikosongkan.');

        return ExitCode::SUCCESS;
    }
}
