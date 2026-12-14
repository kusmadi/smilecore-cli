<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Cli\Project\Bootstrapper;
use SmileCore\Cli\Project\ProjectDetector;
use SmileCore\Cli\Support\ExitCode;
use SmileCore\Cli\Support\RouteList;
use SmileCore\Exception\ConfigurationException;
use SmileCore\Routing\Router;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'route:list', description: 'Tampilkan route terdaftar beserta middleware dan action')]
final class RouteListCommand extends Command
{
    protected function configure(): void
    {
        $this->addOption('json', null, InputOption::VALUE_NONE, 'Keluarkan daftar route sebagai JSON');
        $this->setHelp(<<<'HELP'
Membaca route dari config/http.php → http.routes dan menampilkannya.

Contoh:
  php smile route:list
  php smile route:list --json
HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $projectPath = ProjectDetector::detect();

        if ($projectPath === null) {
            $this->error($output, 'Tidak berada di dalam proyek SmileCore (bootstrap/app.php + composer.json tidak ditemukan).');

            return ExitCode::CONFIG;
        }

        try {
            $application = (new Bootstrapper())->boot($projectPath);
            $router = $application->container()->get(Router::class);
        } catch (ConfigurationException $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::CONFIG;
        }

        $rows = RouteList::rows($router);

        if ($input->getOption('json') === true) {
            $output->writeln((string) json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return ExitCode::SUCCESS;
        }

        if ($rows === []) {
            $this->error($output, 'Belum ada route terdaftar di ' . $projectPath . '/routes.');

            return ExitCode::SUCCESS;
        }

        $table = new Table($output);
        $table->setHeaders(['Method', 'URI', 'Name', 'Middleware', 'Action']);

        foreach ($rows as $row) {
            $table->addRow([$row['method'], $row['uri'], $row['name'], $row['middleware'], $row['action']]);
        }

        $table->render();

        return ExitCode::SUCCESS;
    }
}
