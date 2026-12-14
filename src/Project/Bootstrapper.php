<?php

declare(strict_types=1);

namespace SmileCore\Cli\Project;

use SmileCore\Exception\ConfigurationException;
use SmileCore\Foundation\Application;

/**
 * Boots a project's Application from its own bootstrap/app.php.
 *
 * The project boots with its own autoloader, so this works even when the CLI itself was
 * installed from a different vendor directory.
 */
final class Bootstrapper
{
    public function boot(string $basePath): Application
    {
        $autoload = $basePath . '/vendor/autoload.php';

        if (!is_file($autoload)) {
            throw new ConfigurationException(sprintf(
                "vendor/autoload.php tidak ditemukan di %s.\nJalankan: composer install",
                $basePath,
            ));
        }

        require_once $autoload;

        $factory = $basePath . '/bootstrap/app.php';

        if (!is_file($factory)) {
            throw new ConfigurationException(sprintf('bootstrap/app.php tidak ditemukan di %s.', $basePath));
        }

        $application = (static function (string $path): mixed {
            return require $path;
        })($factory);

        if (!$application instanceof Application) {
            throw new ConfigurationException(sprintf(
                'bootstrap/app.php harus mengembalikan %s, mendapat %s.',
                Application::class,
                get_debug_type($application),
            ));
        }

        return $application->boot();
    }
}
