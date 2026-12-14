<?php

declare(strict_types=1);

namespace SmileCore\Cli\Project;

/**
 * Finds the nearest SmileCore application root by walking up from a directory.
 *
 * A directory is a project root when it contains both `bootstrap/app.php` and `composer.json`,
 * so a stray file with the same name cannot capture the CLI.
 */
final class ProjectDetector
{
    private const MAX_DEPTH = 12;

    public static function detect(?string $start = null): ?string
    {
        $directory = $start ?? getcwd();

        if ($directory === false) {
            return null;
        }

        $current = realpath($directory);

        if ($current === false) {
            return null;
        }

        for ($depth = 0; $depth < self::MAX_DEPTH; $depth++) {
            if (self::isProjectRoot($current)) {
                return $current;
            }

            $parent = dirname($current);

            if ($parent === $current) {
                return null;
            }

            $current = $parent;
        }

        return null;
    }

    private static function isProjectRoot(string $directory): bool
    {
        return is_file($directory . '/bootstrap/app.php') && is_file($directory . '/composer.json');
    }
}
