<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Cli\Generator\FileExistsException;
use SmileCore\Cli\Support\ExitCode;
use SmileCore\Exception\SmileException;
use SmileCore\Support\Str;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Shared flow for class generators: name → class name → stub → conflict check → write → report.
 *
 * Stubs live in packages/cli/stubs and are rendered by FileGenerator, which refuses to
 * overwrite an existing file (exit code 7). Subclasses only describe where the class goes.
 */
abstract class MakeClassCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this->addArgument('name', InputArgument::REQUIRED, $this->argumentDescription());
        $this->setHelp($this->helpText());
        $this->configureOptions();
    }

    /**
     * Hook for generators that need extra options.
     */
    protected function configureOptions(): void
    {
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $basePath = $this->projectBasePath($output);

        if ($basePath === null) {
            return ExitCode::CONFIG;
        }

        $class = $this->className((string) $input->getArgument('name'));

        if (preg_match('/^[A-Z][A-Za-z0-9]*$/', $class) !== 1) {
            $this->error($output, 'Nama kelas tidak valid. Gunakan huruf/angka tanpa spasi, mis. Student.');

            return ExitCode::USAGE;
        }

        $path = $basePath . '/' . $this->directory() . '/' . $class . '.php';

        try {
            $this->generator()->write($path, $this->stub(), $this->replacements($class));
        } catch (FileExistsException $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::CONFLICT;
        } catch (SmileException $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::FAILURE;
        }

        $output->writeln(sprintf('%s dibuat: %s/%s.php', $this->label(), $this->directory(), $class));

        foreach ($this->hints($class) as $hint) {
            $output->writeln($hint);
        }

        return ExitCode::SUCCESS;
    }

    /**
     * Directory relative to the project root, e.g. `app/Models`.
     */
    abstract protected function directory(): string;

    /**
     * Stub file name inside packages/cli/stubs (without `.stub`).
     */
    abstract protected function stub(): string;

    /**
     * Normalises user input into a class name, including any conventional suffix.
     */
    abstract protected function className(string $name): string;

    /**
     * Human label for the report, e.g. `Model`.
     */
    abstract protected function label(): string;

    abstract protected function argumentDescription(): string;

    abstract protected function helpText(): string;

    /**
     * @return array<string, string>
     */
    protected function replacements(string $class): array
    {
        return [
            '{{CLASS}}' => $class,
            '{{LABEL}}' => $this->labelFor($class),
            '{{TABLE}}' => Str::tableName($class),
        ];
    }

    /**
     * Text used inside generated markup/annotations (class name without its suffix).
     */
    protected function labelFor(string $class): string
    {
        return $class;
    }

    /**
     * @return list<string>
     */
    protected function hints(string $class): array
    {
        return [];
    }

    protected static function withSuffix(string $class, string $suffix): string
    {
        return str_ends_with($class, $suffix) ? $class : $class . $suffix;
    }
}
