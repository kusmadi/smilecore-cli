<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Cli\Project\Bootstrapper;
use SmileCore\Cli\Support\ExitCode;
use SmileCore\Exception\ConfigurationException;
use SmileCore\Exception\SmileException;
use SmileCore\Routing\Router;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Menulis route terdaftar ke bootstrap/cache/routes.php.
 */
#[AsCommand(name: 'route:cache', description: 'Cache definisi route ke bootstrap/cache/routes.php')]
final class RouteCacheCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this->setHelp(<<<'HELP'
Membaca route dari config/http.php → http.routes lalu menyimpannya ke
bootstrap/cache/routes.php (permission 0640). Route dengan Closure atau middleware object
ditolak karena tidak bisa dipulihkan dari cache.

Jalankan ulang setelah routes/ atau config/http.php berubah, atau pakai `route:clear`
untuk mematikan cache.

Contoh:
  php smile route:cache
HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $basePath = $this->projectBasePath($output);

        if ($basePath === null) {
            return ExitCode::CONFIG;
        }

        $target = $basePath . '/bootstrap/cache/routes.php';

        // Boot harus membaca route files, bukan cache lama.
        if (is_file($target) && !@unlink($target)) {
            $this->error($output, 'Route cache lama tidak dapat dihapus.');

            return ExitCode::FAILURE;
        }

        try {
            $application = (new Bootstrapper())->boot($basePath);
            $router = $application->container()->get(Router::class);

            if (!$router instanceof Router) {
                throw new ConfigurationException('Binding Router tidak valid.');
            }

            $routes = $router->export();
            $directory = dirname($target);

            if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
                throw new ConfigurationException(sprintf('Direktori "%s" tidak dapat dibuat.', $directory));
            }

            $contents = "<?php\n\ndeclare(strict_types=1);\n\n// Dibuat oleh `smile route:cache`. Jangan diedit manual.\nreturn "
                . var_export($routes, true) . ";\n";

            if (@file_put_contents($target, $contents, LOCK_EX) === false) {
                throw new ConfigurationException(sprintf('Route cache "%s" tidak dapat ditulis.', $target));
            }

            @chmod($target, 0640);
        } catch (ConfigurationException $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::CONFIG;
        } catch (SmileException $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::FAILURE;
        } catch (Throwable $exception) {
            $this->error($output, sprintf('Route cache gagal dibuat: %s', $exception->getMessage()));

            return ExitCode::FAILURE;
        }

        $output->writeln(sprintf('Route cache dibuat: bootstrap/cache/routes.php (%d route).', count($routes)));
        $output->writeln('Jalankan ulang command ini setiap kali route atau config/http.php berubah.');

        return ExitCode::SUCCESS;
    }
}
