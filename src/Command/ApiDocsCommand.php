<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Api\OpenApi\OpenApiGenerator;
use SmileCore\Cli\Project\Bootstrapper;
use SmileCore\Cli\Support\ExitCode;
use SmileCore\Exception\SmileException;
use SmileCore\Routing\Router;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

#[AsCommand(name: 'api:docs', description: 'Hasilkan dokumen OpenAPI dari route API yang terdaftar')]
final class ApiDocsCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this
            ->addOption('output', null, InputOption::VALUE_REQUIRED, 'Tulis ke file (relatif terhadap proyek). Tanpa opsi ini, JSON dicetak ke stdout.')
            ->addOption('api-version', null, InputOption::VALUE_REQUIRED, 'Versi API, default dari config/api.php')
            ->addOption('check', null, InputOption::VALUE_NONE, 'Gagal (exit 1) bila file output berbeda dari hasil generate');
        $this->setHelp(<<<'HELP'
Membaca route nyata untuk satu versi API, lalu menghasilkan OpenAPI 3.1.

Contoh:
  php smile api:docs --output=public/openapi.json
  php smile api:docs --api-version=v1 --check --output=docs/openapi.json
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
            $router = $application->container()->get(Router::class);
        } catch (Throwable $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::CONFIG;
        }

        if (!$router instanceof Router) {
            $this->error($output, 'Binding Router tidak valid.');

            return ExitCode::CONFIG;
        }

        $config = $application->config('api', []);

        if (!is_array($config)) {
            $this->error($output, 'config/api.php harus mengembalikan array.');

            return ExitCode::CONFIG;
        }

        $versions = $config['versions'] ?? [];

        if (!is_array($versions) || $versions === []) {
            $this->error($output, 'config/api.php belum mendefinisikan versi API.');

            return ExitCode::CONFIG;
        }

        $version = $input->getOption('api-version');

        if ($version === null) {
            $version = isset($config['default_version']) && is_string($config['default_version'])
                ? $config['default_version']
                : (string) array_key_first($versions);
        }

        if (!is_string($version) || !array_key_exists($version, $versions)) {
            $this->error($output, sprintf('Versi API "%s" tidak terdefinisi di config/api.php.', is_string($version) ? $version : get_debug_type($version)));

            return ExitCode::CONFIG;
        }

        try {
            $generator = new OpenApiGenerator($config, $version);
            $json = $generator->toJson($generator->generate($router));
        } catch (SmileException $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::CONFIG;
        }

        $target = $input->getOption('output');

        if ($target === null) {
            $output->write($json);

            return ExitCode::SUCCESS;
        }

        if (!is_string($target) || $target === '' || str_contains($target, '..')) {
            $this->error($output, '--output harus path file di dalam proyek.');

            return ExitCode::USAGE;
        }

        $path = str_starts_with($target, '/') ? $target : rtrim($basePath, '/') . '/' . ltrim($target, '/');
        $check = $input->getOption('check') === true;

        if ($check) {
            $current = is_file($path) ? (string) file_get_contents($path) : null;

            if ($current === $json) {
                $output->writeln(sprintf('OpenAPI %s sudah sinkron: %s', $version, $target));

                return ExitCode::SUCCESS;
            }

            $this->error($output, sprintf('OpenAPI %s tidak sinkron dengan route: %s', $version, $target));

            return ExitCode::FAILURE;
        }

        $directory = dirname($path);

        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            $this->error($output, sprintf('Direktori output tidak dapat dibuat: %s', $directory));

            return ExitCode::FAILURE;
        }

        if (@file_put_contents($path, $json, LOCK_EX) === false) {
            $this->error($output, sprintf('File output tidak dapat ditulis: %s', $path));

            return ExitCode::FAILURE;
        }

        $output->writeln(sprintf('OpenAPI %s ditulis: %s', $version, $target));

        return ExitCode::SUCCESS;
    }
}
