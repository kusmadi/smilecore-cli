<?php

declare(strict_types=1);

namespace SmileCore\Cli\Skeleton;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SmileCore\Exception\SmileException;

/**
 * Copies the application skeleton and replaces `{{PLACEHOLDER}}` tokens in text files.
 *
 * The skeleton lives in the monorepo (`packages/appskeleton`). Locating it by walking up
 * from this file keeps `smile new` working from a repository checkout without configuration.
 */
final class Skeleton
{
    private const SKIPPED_DIRECTORIES = ['vendor', 'node_modules', '.git', '.idea', '.vscode'];

    private const SKIPPED_FILES = ['composer.lock', '.DS_Store'];

    private const MAX_TEMPLATE_BYTES = 524288;

    private function __construct(private readonly string $path)
    {
    }

    public static function locate(): self
    {
        $directory = __DIR__;

        for ($depth = 0; $depth < 6; $depth++) {
            $directory = dirname($directory);
            $candidate = $directory . '/packages/appskeleton';

            if (is_dir($candidate) && is_file($candidate . '/composer.json')) {
                return new self($candidate);
            }
        }

        throw new SmileException(
            'Template skeleton tidak ditemukan. `smile new` membutuhkan checkout monorepo SmileCore (packages/appskeleton).',
        );
    }

    public function path(): string
    {
        return $this->path;
    }

    public function packagesPath(): string
    {
        return dirname($this->path);
    }

    /**
     * @param array<string, string> $variables placeholder => replacement
     *
     * @return int number of files written
     */
    public function create(string $target, array $variables): int
    {
        if (!is_dir($target) && !mkdir($target, 0775, true) && !is_dir($target)) {
            throw new SmileException(sprintf('Tidak dapat membuat direktori "%s".', $target));
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->path, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST,
        );

        $written = 0;

        foreach ($iterator as $item) {
            $relative = substr($item->getPathname(), strlen($this->path) + 1);

            if ($this->isSkipped($relative)) {
                continue;
            }

            $destination = $target . '/' . $relative;

            if ($item->isDir()) {
                if (!is_dir($destination)) {
                    mkdir($destination, 0775, true);
                }

                continue;
            }

            $directory = dirname($destination);

            if (!is_dir($directory)) {
                mkdir($directory, 0775, true);
            }

            $contents = (string) file_get_contents($item->getPathname());
            $contents = $this->render($contents, $variables);

            file_put_contents($destination, $contents);

            if ($relative === 'smile' || is_executable($item->getPathname())) {
                chmod($destination, 0755);
            }

            $written++;
        }

        return $written;
    }

    /**
     * @param array<string, string> $variables
     */
    public function render(string $contents, array $variables): string
    {
        if (strlen($contents) > self::MAX_TEMPLATE_BYTES || str_contains($contents, "\0")) {
            return $contents;
        }

        return strtr($contents, $variables);
    }

    private function isSkipped(string $relative): bool
    {
        $segments = explode('/', str_replace('\\', '/', $relative));

        foreach ($segments as $segment) {
            if (in_array($segment, self::SKIPPED_DIRECTORIES, true)) {
                return true;
            }
        }

        return in_array(basename($relative), self::SKIPPED_FILES, true);
    }
}
