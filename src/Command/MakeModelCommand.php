<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Support\Str;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'make:model', description: 'Buat model ORM di app/Models')]
final class MakeModelCommand extends MakeClassCommand
{
    protected function directory(): string
    {
        return 'app/Models';
    }

    protected function stub(): string
    {
        return 'model';
    }

    protected function className(string $name): string
    {
        return Str::studly($name);
    }

    protected function label(): string
    {
        return 'Model';
    }

    protected function argumentDescription(): string
    {
        return 'Nama model, mis. Student';
    }

    protected function helpText(): string
    {
        return <<<'HELP'
Contoh:
  php smile make:model Student      → app/Models/Student.php (tabel `students`)
  php smile make:model ClassRoom    → app/Models/ClassRoom.php (tabel `class_rooms`)

Model yang dihasilkan extends SmileCore\Database\Orm\Model. Isi $fillable dan $casts
sesuai kolom tabel; nama tabel diturunkan dari nama kelas.
HELP;
    }

    protected function hints(string $class): array
    {
        return [
            sprintf('Tabel default: %s', Str::tableName($class)),
            'Isi $fillable dengan kolom yang boleh diisi massal.',
        ];
    }
}
