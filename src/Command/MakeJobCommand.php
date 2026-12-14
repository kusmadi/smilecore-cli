<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Cli\Generator\FileExistsException;
use SmileCore\Cli\Support\ExitCode;
use SmileCore\Exception\SmileException;
use SmileCore\Support\Str;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'make:job', description: 'Buat kelas job antrean di app/Jobs')]
final class MakeJobCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this->addArgument('name', InputArgument::REQUIRED, 'Nama job, mis. SendWelcomeEmail');
        $this->setHelp(<<<'HELP'
Contoh:
  php smile make:job SendWelcomeEmail
  php smile queue:work --once
HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $basePath = $this->projectBasePath($output);

        if ($basePath === null) {
            return ExitCode::CONFIG;
        }

        $class = Str::studly((string) $input->getArgument('name'));

        if (!str_ends_with($class, 'Job')) {
            $class .= 'Job';
        }

        if (preg_match('/^[A-Z][A-Za-z0-9]*$/', $class) !== 1) {
            $this->error($output, 'Nama job tidak valid.');

            return ExitCode::USAGE;
        }

        $path = $basePath . '/app/Jobs/' . $class . '.php';

        try {
            $this->generator()->write($path, 'job', ['{{CLASS}}' => $class]);
        } catch (FileExistsException $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::CONFLICT;
        } catch (SmileException $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::FAILURE;
        }

        $output->writeln(sprintf('Job dibuat: app/Jobs/%s.php', $class));
        $output->writeln(sprintf('Kirim dengan: Queue::push(new App\\Jobs\\%s(...));', $class));

        return ExitCode::SUCCESS;
    }
}
