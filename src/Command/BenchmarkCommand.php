<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use GuzzleHttp\Psr7\ServerRequest;
use SmileCore\Cache\Cache;
use SmileCore\Cli\Project\Bootstrapper;
use SmileCore\Cli\Support\ExitCode;
use SmileCore\Config\Loader;
use SmileCore\Database\Connection\Connection;
use SmileCore\Http\Kernel;
use SmileCore\Routing\Router;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Reproducible micro-benchmarks (blueprint §31, §70).
 *
 * This measures the current machine, not a promise: numbers are printed with the iteration
 * count so a regression can be compared like-for-like. Nothing is cached across runs on
 * purpose, so the numbers include real bootstrap and query costs.
 */
#[AsCommand(name: 'benchmark', description: 'Ukur bootstrap, routing, HTTP, cache, dan query database')]
final class BenchmarkCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this->addOption('iterations', null, InputOption::VALUE_REQUIRED, 'Iterasi per operasi (default 200)', '200');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $basePath = $this->projectBasePath($output);

        if ($basePath === null) {
            return ExitCode::CONFIG;
        }

        $iterations = (int) $input->getOption('iterations');

        if ($iterations < 1 || $iterations > 100_000) {
            $this->error($output, 'Iterasi harus 1–100000.');

            return ExitCode::USAGE;
        }

        try {
            $started = hrtime(true);
            $app = (new Bootstrapper())->boot($basePath);
            $bootstrapMs = (hrtime(true) - $started) / 1_000_000;
        } catch (Throwable $exception) {
            $this->error($output, sprintf('Aplikasi tidak dapat di-boot: %s', $exception->getMessage()));

            return ExitCode::CONFIG;
        }

        $container = $app->container();
        $rows = [];
        $rows[] = ['bootstrap', 1, $this->measure(static fn (): mixed => null, $bootstrapMs)];

        $loader = new Loader();
        $configPath = $basePath . '/config';
        $rows[] = ['config-load', $iterations, $this->benchmark(static fn (): mixed => $loader->load($configPath), $iterations)];

        $kernel = $container->get(Kernel::class);
        $router = $container->get(Router::class);

        $rows[] = ['route-dispatch', $iterations, $this->benchmark(static fn (): mixed => $router->dispatch(new ServerRequest('GET', '/')), $iterations)];
        $rows[] = ['http-kernel', $iterations, $this->benchmark(static fn (): mixed => $kernel->handle(new ServerRequest('GET', '/')), $iterations)];

        $cache = $container->get(Cache::class);
        $rows[] = ['cache-put-get', $iterations, $this->benchmark(static function () use ($cache): mixed {
            $cache->put('benchmark', ['value' => 42], 60);

            return $cache->get('benchmark');
        }, $iterations)];
        $cache->forget('benchmark');

        if ($container->has(Connection::class)) {
            try {
                $connection = $container->get(Connection::class);
                $connection->pdo();
                $rows[] = ['db-select-1', $iterations, $this->benchmark(static fn (): mixed => $connection->select('select 1 as ok'), $iterations)];
            } catch (Throwable $exception) {
                $output->writeln(sprintf('<comment>Database dilewati: %s</comment>', $exception->getMessage()), OutputInterface::VERBOSITY_VERBOSE);
            }
        }

        $output->writeln(sprintf('<info>SmileCore benchmark</info> — PHP %s, %d iterasi', PHP_VERSION, $iterations));

        $table = new Table($output);
        $table->setHeaders(['Operasi', 'Iterasi', 'Total (ms)', 'Rata-rata (ms)', 'Ops/detik']);

        foreach ($rows as [$name, $count, $result]) {
            /** @var array{seconds: float, iterations: int} $result */
            $seconds = $result['seconds'];
            $totalMs = $seconds * 1000;
            $average = $result['iterations'] > 0 ? $totalMs / $result['iterations'] : 0;
            $perSecond = $seconds > 0 ? $result['iterations'] / $seconds : 0;

            $table->addRow([
                $name,
                (string) $result['iterations'],
                number_format($totalMs, 2, '.', ''),
                number_format($average, 4, '.', ''),
                number_format($perSecond, 0, '.', ''),
            ]);
        }

        $table->render();

        $output->writeln(sprintf('Memori puncak: %.2f MB', memory_get_peak_usage(true) / 1048576));
        $output->writeln('Angka bergantung pada mesin ini; bandingkan hanya pada perangkat dan iterasi yang sama.');

        return ExitCode::SUCCESS;
    }

    /**
     * @param callable(): mixed $operation
     *
     * @return array{seconds: float, iterations: int}
     */
    private function benchmark(callable $operation, int $iterations): array
    {
        $started = hrtime(true);

        for ($i = 0; $i < $iterations; $i++) {
            $operation();
        }

        return [
            'seconds' => (hrtime(true) - $started) / 1_000_000_000,
            'iterations' => $iterations,
        ];
    }

    /**
     * @return array{seconds: float, iterations: int}
     */
    private function measure(callable $operation, float $milliseconds): array
    {
        $started = hrtime(true);
        $operation();

        return [
            'seconds' => $milliseconds / 1000,
            'iterations' => 1,
        ];
    }
}
