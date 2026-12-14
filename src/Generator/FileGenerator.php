<?php

declare(strict_types=1);

namespace SmileCore\Cli\Generator;

use SmileCore\Exception\SmileException;

/**
 * Renders a stub and writes it to disk.
 *
 * Existing files are never overwritten: the generator opens the target in exclusive-create
 * mode and fails with a clear message instead, so a developer's code cannot be lost.
 */
final class FileGenerator
{
    public function __construct(private readonly string $stubPath)
    {
    }

    /**
     * @param array<string, string> $replacements
     */
    public function write(string $path, string $stub, array $replacements): void
    {
        $contents = strtr($this->stub($stub), $replacements);
        $directory = dirname($path);

        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new SmileException(sprintf('Direktori "%s" tidak dapat dibuat.', $directory));
        }

        $handle = @fopen($path, 'x');

        if ($handle === false) {
            throw new FileExistsException(sprintf('File "%s" sudah ada; generator tidak menimpa file.', $path));
        }

        fwrite($handle, $contents);
        fclose($handle);
    }

    public function stub(string $name): string
    {
        $path = rtrim($this->stubPath, '/') . '/' . $name . '.stub';

        if (!is_file($path)) {
            throw new SmileException(sprintf('Stub "%s" tidak ditemukan.', $name));
        }

        return (string) file_get_contents($path);
    }
}
