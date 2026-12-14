<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Support\Str;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'make:controller', description: 'Buat controller di app/Controllers')]
final class MakeControllerCommand extends MakeClassCommand
{
    protected function directory(): string
    {
        return 'app/Controllers';
    }

    protected function stub(): string
    {
        return 'controller';
    }

    protected function className(string $name): string
    {
        return self::withSuffix(Str::studly($name), 'Controller');
    }

    protected function label(): string
    {
        return 'Controller';
    }

    protected function argumentDescription(): string
    {
        return 'Nama controller, mis. Student';
    }

    protected function helpText(): string
    {
        return <<<'HELP'
Contoh:
  php smile make:controller Student            → app/Controllers/StudentController.php
  php smile make:controller StudentController  → nama yang sama, tanpa suffix ganda

Controller yang dihasilkan mengembalikan Response::html sederhana supaya langsung
dapat dijalankan setelah route didaftarkan di routes/web.php.
HELP;
    }

    protected function labelFor(string $class): string
    {
        return str_ends_with($class, 'Controller') ? substr($class, 0, -10) : $class;
    }

    protected function hints(string $class): array
    {
        return [
            sprintf(
                'Daftarkan route, mis. $router->get(\'/%s\', [%s::class, \'index\']);',
                strtolower($this->labelFor($class)),
                $class,
            ),
        ];
    }
}
