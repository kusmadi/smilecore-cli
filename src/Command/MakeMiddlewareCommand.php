<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Support\Str;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'make:middleware', description: 'Buat middleware PSR-15 di app/Middleware')]
final class MakeMiddlewareCommand extends MakeClassCommand
{
    protected function directory(): string
    {
        return 'app/Middleware';
    }

    protected function stub(): string
    {
        return 'middleware';
    }

    protected function className(string $name): string
    {
        return self::withSuffix(Str::studly($name), 'Middleware');
    }

    protected function label(): string
    {
        return 'Middleware';
    }

    protected function argumentDescription(): string
    {
        return 'Nama middleware, mis. EnsureAdmin';
    }

    protected function helpText(): string
    {
        return <<<'HELP'
Contoh:
  php smile make:middleware EnsureAdmin            → app/Middleware/EnsureAdminMiddleware.php
  php smile make:middleware EnsureAdminMiddleware  → nama yang sama, tanpa suffix ganda

Middleware yang dihasilkan mengimplementasikan PSR-15 MiddlewareInterface dan
meneruskan request ke handler. Daftarkan di config/http.php (global) atau pada route.
HELP;
    }

    protected function labelFor(string $class): string
    {
        return str_ends_with($class, 'Middleware') ? substr($class, 0, -10) : $class;
    }

    protected function hints(string $class): array
    {
        return ['Daftarkan di config/http.php (global) atau ->middleware(' . $class . '::class) pada route.'];
    }
}
