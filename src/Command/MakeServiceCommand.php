<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Support\Str;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'make:service', description: 'Buat kelas service di app/Services')]
final class MakeServiceCommand extends MakeClassCommand
{
    protected function directory(): string
    {
        return 'app/Services';
    }

    protected function stub(): string
    {
        return 'service';
    }

    protected function className(string $name): string
    {
        return self::withSuffix(Str::studly($name), 'Service');
    }

    protected function label(): string
    {
        return 'Service';
    }

    protected function argumentDescription(): string
    {
        return 'Nama service, mis. Student';
    }

    protected function helpText(): string
    {
        return <<<'HELP'
Contoh:
  php smile make:service Student          → app/Services/StudentService.php
  php smile make:service StudentService   → nama yang sama, tanpa suffix ganda

Kelas service untuk logika bisnis. Daftarkan dependensinya lewat constructor;
container menyelesaikan kelas secara otomatis saat controller membutuhkannya.
HELP;
    }

    protected function labelFor(string $class): string
    {
        return str_ends_with($class, 'Service') ? substr($class, 0, -7) : $class;
    }

    protected function hints(string $class): array
    {
        return ['Tambahkan method logika bisnis dan validasi input di dalam ' . $class . '.'];
    }
}
