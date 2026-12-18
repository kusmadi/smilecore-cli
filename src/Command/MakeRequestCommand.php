<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Support\Str;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'make:request', description: 'Buat kelas aturan validasi di app/Requests')]
final class MakeRequestCommand extends MakeClassCommand
{
    protected function directory(): string
    {
        return 'app/Requests';
    }

    protected function stub(): string
    {
        return 'request';
    }

    protected function className(string $name): string
    {
        return self::withSuffix(Str::studly($name), 'Request');
    }

    protected function label(): string
    {
        return 'Request';
    }

    protected function argumentDescription(): string
    {
        return 'Nama request, mis. StoreStudent';
    }

    protected function helpText(): string
    {
        return <<<'HELP'
Contoh:
  php smile make:request StoreStudent          → app/Requests/StoreStudentRequest.php
  php smile make:request StoreStudentRequest   → nama yang sama, tanpa suffix ganda

Kelas memperluas SmileCore\Validation\FormRequest dan berisi rules() serta messages().
Panggil $request->validate($data) dari controller atau service; input tidak valid
melempar SmileCore\Validation\ValidationException (HTTP 422).
HELP;
    }

    protected function labelFor(string $class): string
    {
        return str_ends_with($class, 'Request') ? substr($class, 0, -7) : $class;
    }

    protected function hints(string $class): array
    {
        return [
            'Isi rules() dengan aturan seperti \'name\' => \'required|string|max:150\'.',
            'Panggil validate($data) di controller/service untuk memvalidasi input.',
        ];
    }
}
