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

#[AsCommand(name: 'make:factory', description: 'Buat kelas factory di database/factories')]
final class MakeFactoryCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this->addArgument('name', InputArgument::REQUIRED, 'Nama factory, mis. GuestbookEntry');
        $this->setHelp(<<<'HELP'
Contoh:
  php smile make:factory GuestbookEntry
  → database/factories/GuestbookEntryFactory.php
HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $basePath = $this->projectBasePath($output);

        if ($basePath === null) {
            return ExitCode::CONFIG;
        }

        $class = Str::studly((string) $input->getArgument('name'));

        if (!str_ends_with($class, 'Factory')) {
            $class .= 'Factory';
        }

        if (preg_match('/^[A-Z][A-Za-z0-9]*$/', $class) !== 1) {
            $this->error($output, 'Nama factory tidak valid.');

            return ExitCode::USAGE;
        }

        $path = $basePath . '/database/factories/' . $class . '.php';

        try {
            $this->generator()->write($path, 'factory', ['{{CLASS}}' => $class]);
        } catch (FileExistsException $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::CONFLICT;
        } catch (SmileException $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::FAILURE;
        }

        $output->writeln(sprintf('Factory dibuat: database/factories/%s.php', $class));

        return ExitCode::SUCCESS;
    }
}
