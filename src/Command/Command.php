<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use Symfony\Component\Console\Command\Command as SymfonyCommand;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Base command: data goes to stdout, diagnostics and errors go to stderr.
 */
abstract class Command extends SymfonyCommand
{
    protected function error(OutputInterface $output, string $message): void
    {
        $target = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;

        $target->writeln($message);
    }
}
