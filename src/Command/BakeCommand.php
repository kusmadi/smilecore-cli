<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Cli\Project\Bootstrapper;
use SmileCore\Cli\Support\ExitCode;
use SmileCore\Database\Connection\Connection;
use SmileCore\Exception\ConfigurationException;
use SmileCore\Exception\SmileException;
use SmileCore\Smile\Bake;
use SmileCore\Smile\Exception\FileNotFoundException;
use SmileCore\Smile\Exception\TableNotFoundException;
use SmileCore\Smile\FieldSet;
use SmileCore\Smile\GenerationPlan;
use SmileCore\Smile\Introspector;
use SmileCore\Smile\SchemaFile;
use SmileCore\Support\Str;
use SmileCore\UiGenerator\UiGenerator;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ChoiceQuestion;
use Symfony\Component\Console\Question\Question;

/**
 * `smile bake` — generators driven by a schema definition or database introspection
 * (blueprint §8).
 *
 * Every mode builds a GenerationPlan first, so `--dry-run` prints exactly what would be
 * written and a conflict aborts before any file changes.
 */
#[AsCommand(name: 'bake', description: 'Generator CRUD/API/relasi dari schema atau database')]
final class BakeCommand extends ProjectCommand
{
    private const TYPES = ['model', 'controller', 'migration', 'crud', 'api', 'relation', 'scaffold'];

    protected function configure(): void
    {
        $this
            ->addArgument('type', InputArgument::OPTIONAL, 'Jenis generator: ' . implode(', ', self::TYPES))
            ->addArgument('name', InputArgument::OPTIONAL, 'Nama model/tabel (atau nama relasi untuk type=relation)')
            ->addArgument('related', InputArgument::OPTIONAL, 'Untuk relation: belongsTo|hasMany|hasOne')
            ->addArgument('relatedName', InputArgument::OPTIONAL, 'Untuk relation: nama model terkait, mis. ClassRoom')
            ->addOption('from-db', null, InputOption::VALUE_NONE, 'Baca field dari information_schema, bukan database/schema')
            ->addOption('api', null, InputOption::VALUE_NONE, 'Untuk crud: sekaligus hasilkan JSON API + OpenAPI')
            ->addOption('ui', null, InputOption::VALUE_NONE, 'Untuk crud: sekaligus hasilkan halaman admin Svelte (butuh Auth)')
            ->addOption('table', null, InputOption::VALUE_REQUIRED, 'Nama tabel eksplisit (berguna bersama --from-db)')
            ->addOption('foreign-key', null, InputOption::VALUE_REQUIRED, 'Kolom foreign key untuk generator relation')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Cetak rencana file tanpa menulis apa pun')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Timpa file hasil Bake yang sudah berubah (dibuat .bak)')
            ->setHelp(<<<'HELP'
Contoh:
  php smile bake                                  # menu interaktif
  php smile bake model Student                    # model + factory + schema + migration
  php smile bake crud Student                     # CRUD web lengkap (list/detail/create/edit/delete)
  php smile bake crud Student --api               # CRUD web + JSON API /api/v1
  php smile bake crud Student --ui                # CRUD web + API admin + halaman Svelte
  php smile bake api Student                      # JSON API + OpenAPI saja
  php smile bake relation Student belongsTo ClassRoom
  php smile bake scaffold                         # pilih tabel dari database, hasilkan CRUD + API
  php smile bake crud Student --from-db           # field dari information_schema
  php smile bake crud Student --dry-run           # lihat rencana tanpa menulis

Field dibaca dari database/schema/<tabel>.php. Bila file itu belum ada, generator memakai
field default `name` dan menulis file schema agar bisa Anda sesuaikan.

Exit code: 0 sukses, 2 pemakaian salah, 3 proyek/konfigurasi tidak valid, 4 database gagal,
6 tabel/file tidak ditemukan, 7 konflik file (gunakan --force untuk backup + timpa).
HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $basePath = $this->projectBasePath($output);

        if ($basePath === null) {
            return ExitCode::CONFIG;
        }

        $type = $input->getArgument('type');

        if (!is_string($type) || $type === '') {
            return $this->interactive($input, $output, $basePath);
        }

        $type = strtolower($type);

        if (!in_array($type, self::TYPES, true)) {
            $this->error($output, sprintf('Jenis generator "%s" tidak dikenal. Pilihan: %s.', $type, implode(', ', self::TYPES)));

            return ExitCode::USAGE;
        }

        try {
            $plan = $this->plan($type, $input, $output, $basePath);
        } catch (ConfigurationException $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::CONFIG;
        } catch (TableNotFoundException|FileNotFoundException $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::NOT_FOUND;
        } catch (SmileException $exception) {
            $this->error($output, $exception->getMessage());

            return $input->getOption('from-db') === true ? ExitCode::DATABASE : ExitCode::FAILURE;
        }

        if ($plan instanceof GenerationPlan) {
            return $this->finish($plan, $input, $output, $basePath);
        }

        return $plan;
    }

    private function plan(string $type, InputInterface $input, OutputInterface $output, string $basePath): GenerationPlan|int
    {
        $name = $input->getArgument('name');
        $name = is_string($name) ? trim($name) : '';
        $bake = new Bake($basePath);

        if ($type === 'scaffold') {
            return $this->scaffoldPlan($bake, $input, $output, $basePath, $name);
        }

        if ($name === '') {
            $this->error($output, sprintf('php smile bake %s membutuhkan nama.', $type));

            return ExitCode::USAGE;
        }

        if ($type === 'relation') {
            $related = $input->getArgument('related');
            $related = is_string($related) ? trim($related) : '';
            $relatedName = $input->getArgument('relatedName');
            $relatedName = is_string($relatedName) ? trim($relatedName) : '';
            $parts = preg_split('/\s+/', $related) ?: [];

            if ($relatedName === '' && count($parts) === 2) {
                $relatedName = (string) $parts[1];
                $related = (string) $parts[0];
            }

            if ($related === '' || $relatedName === '') {
                $this->error($output, 'Format relation: php smile bake relation Student belongsTo ClassRoom');

                return ExitCode::USAGE;
            }

            $foreignKey = $input->getOption('foreign-key');

            return $bake->relation(
                $this->modelName($name),
                strtolower($related),
                $this->modelName($relatedName),
                is_string($foreignKey) ? $foreignKey : null,
            );
        }

        if ($type === 'migration') {
            return $bake->migration($name);
        }

        if ($type === 'controller') {
            return $bake->controller($this->modelName($name));
        }

        $fields = $this->fields($input, $output, $basePath, $name);
        $ui = $input->getOption('ui') === true;

        if ($ui && !is_file($basePath . '/config/auth.php')) {
            $this->error($output, 'Opsi --ui membutuhkan Auth. Jalankan: php smile auth:install');

            return ExitCode::PRECONDITION;
        }

        return match ($type) {
            'model' => $bake->model($fields),
            'api' => $bake->api($fields),
            default => $this->crudPlan($bake, $fields, $input->getOption('api') === true || $ui, $ui, $basePath),
        };
    }

    private function crudPlan(Bake $bake, FieldSet $fields, bool $withApi, bool $withUi, string $basePath): GenerationPlan
    {
        $plan = $bake->crud($fields, $withApi);

        if (!$withUi) {
            return $plan;
        }

        return (new UiGenerator($basePath))->crud($fields, $plan);
    }

    private function scaffoldPlan(Bake $bake, InputInterface $input, OutputInterface $output, string $basePath, string $name): GenerationPlan
    {
        $introspector = new Introspector($this->connection($basePath));

        if ($name === '') {
            $tables = $introspector->tables();

            if ($tables === []) {
                throw new TableNotFoundException('Belum ada tabel di database. Jalankan migration lebih dulu.');
            }

            if (!$input->isInteractive()) {
                throw new TableNotFoundException(sprintf(
                    'Pilih tabel: php smile bake scaffold <tabel>. Tabel tersedia: %s.',
                    implode(', ', $tables),
                ));
            }

            $helper = $this->getHelper('question');

            if (!$helper instanceof QuestionHelper) {
                throw new TableNotFoundException('Prompt tidak tersedia pada terminal ini.');
            }

            $question = new ChoiceQuestion('Pilih tabel yang di-generate:', $tables, $tables[0]);
            $selected = $helper->ask($input, $output, $question);
            $name = is_string($selected) ? $selected : $tables[0];
        }

        $table = $input->getOption('table');
        $table = is_string($table) && $table !== '' ? $table : Str::tableName($this->modelName($name));

        if (!in_array($table, $introspector->tables(), true)) {
            $table = $name;
        }

        return $bake->crud($introspector->table($table), true);
    }

    private function fields(InputInterface $input, OutputInterface $output, string $basePath, string $name): FieldSet
    {
        $model = $this->modelName($name);
        $tableOption = $input->getOption('table');
        $table = is_string($tableOption) && $tableOption !== '' ? $tableOption : Str::tableName($model);

        if ($input->getOption('from-db') === true) {
            return (new Introspector($this->connection($basePath)))->table($table);
        }

        $fields = (new SchemaFile($basePath))->load($table);

        if ($fields !== null) {
            return $fields;
        }

        $output->writeln(sprintf(
            '<comment>Schema database/schema/%s.php belum ada; memakai field default `name`. Sesuaikan file schema lalu jalankan ulang.</comment>',
            $table,
        ));

        return FieldSet::defaultFor($model, $table);
    }

    private function connection(string $basePath): Connection
    {
        return (new Bootstrapper())->boot($basePath)->container()->get(Connection::class);
    }

    private function finish(GenerationPlan $plan, InputInterface $input, OutputInterface $output, string $basePath): int
    {
        if ($plan->isEmpty()) {
            $output->writeln('Tidak ada file yang perlu diubah.');

            return ExitCode::SUCCESS;
        }

        if ($input->getOption('dry-run') === true) {
            $output->writeln('Rencana (tidak ada file ditulis):');

            foreach ($plan->files() as $file) {
                $exists = is_file($basePath . '/' . $file->path);
                $marker = $exists ? ($file->optional ? '=' : '~') : '+';
                $suffix = $exists && $file->optional ? ' (sudah ada, dilewati)' : '';
                $output->writeln(sprintf('  %s %s%s', $marker, $file->path, $suffix));
            }

            foreach ($plan->blockPaths() as $path) {
                $output->writeln(sprintf('  ~ %s (blok bertanda @bake)', $path));
            }

            return ExitCode::SUCCESS;
        }

        $result = $plan->write($basePath, $input->getOption('force') === true);

        if (!$result->successful()) {
            $this->error($output, 'Konflik: file berikut sudah ada dan bukan hasil Bake yang belum diubah:');

            foreach ($result->conflicts as $conflict) {
                $output->writeln('  - ' . $conflict);
            }

            $output->writeln('Tidak ada file yang ditulis. Gunakan --force untuk membuat .bak lalu menimpa.');

            return ExitCode::CONFLICT;
        }

        foreach ($result->written as $path) {
            $output->writeln('Dibuat/diperbarui: ' . $path);
        }

        foreach ($result->skipped as $path) {
            $output->writeln('Dilewati (sudah ada): ' . $path);
        }

        foreach ($result->backups as $path) {
            $output->writeln('Backup: ' . $path);
        }

        foreach ($result->notes as $note) {
            $output->writeln('Catatan: ' . $note);
        }

        $output->writeln('');
        $output->writeln('Jalankan: php smile migrate && php smile route:list');

        return ExitCode::SUCCESS;
    }

    private function interactive(InputInterface $input, OutputInterface $output, string $basePath): int
    {
        if (!$input->isInteractive()) {
            $this->error($output, 'Mode non-interaktif membutuhkan jenis generator, mis. php smile bake crud Student.');

            return ExitCode::USAGE;
        }

        $helper = $this->getHelper('question');

        if (!$helper instanceof QuestionHelper) {
            return ExitCode::PRECONDITION;
        }

        $types = ['model', 'controller', 'migration', 'crud', 'api', 'relation', 'scaffold'];
        $type = $helper->ask($input, $output, new ChoiceQuestion('Jenis generator:', $types, 'crud'));

        if (!is_string($type)) {
            return ExitCode::CANCELLED;
        }

        if ($type === 'scaffold') {
            return $this->executeWithArguments($input, $output, $basePath, $type, null, null);
        }

        $name = $helper->ask($input, $output, new Question('Nama model/tabel: '));

        if (!is_string($name) || trim($name) === '') {
            return ExitCode::CANCELLED;
        }

        $related = null;
        $relatedName = null;

        if ($type === 'relation') {
            $related = $helper->ask($input, $output, new Question('Relasi (belongsTo|hasMany|hasOne): '));
            $relatedName = $helper->ask($input, $output, new Question('Model terkait, mis. ClassRoom: '));
        }

        return $this->executeWithArguments(
            $input,
            $output,
            $basePath,
            $type,
            trim($name),
            is_string($related) ? $related : null,
            is_string($relatedName) ? $relatedName : null,
        );
    }

    private function executeWithArguments(
        InputInterface $input,
        OutputInterface $output,
        string $basePath,
        string $type,
        ?string $name,
        ?string $related,
        ?string $relatedName = null,
    ): int {
        // Re-run the same plan builder with the answers from the prompt.
        $input->setArgument('type', $type);
        $input->setArgument('name', $name);
        $input->setArgument('related', $related);
        $input->setArgument('relatedName', $relatedName);

        return $this->execute($input, $output);
    }

    private function modelName(string $name): string
    {
        return Str::studly($name);
    }
}
