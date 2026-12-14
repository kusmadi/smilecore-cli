<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Cli\Support\ExitCode;
use SmileCore\Exception\SmileException;
use SmileCore\LandingStudio\Builder;
use SmileCore\LandingStudio\LandingProject;
use SmileCore\LandingStudio\PreviewServer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'landing:preview', description: 'Bangun dan sajikan pratinjau situs Landing Studio (opsional editor)')]
final class LandingPreviewCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this
            ->addOption('port', null, InputOption::VALUE_REQUIRED, 'Port server pratinjau', '8124')
            ->addOption('host', null, InputOption::VALUE_REQUIRED, 'Host loopback', '127.0.0.1')
            ->addOption('edit', null, InputOption::VALUE_NONE, 'Aktifkan editor section di / (token per-run)')
            ->setHelp(<<<'HELP'
Contoh:
  php smile landing:preview
  php smile landing:preview --edit
  php smile landing:preview --port=8125

Server hanya menerima koneksi loopback (127.0.0.1, localhost, ::1). Dengan --edit,
halaman / adalah editor section; simpan (Ctrl-S) menulis landing/site.json lalu
membangun ulang pratinjau. Tanpa --edit, server menyajikan hasil build apa adanya.

Exit code: 0 server berhenti normal, 2 pemakaian salah, 3 bukan proyek SmileCore,
5 situs tidak valid, 6 situs belum ada, 7 porta/host tidak boleh non-loopback.
HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $basePath = $this->projectBasePath($output);

        if ($basePath === null) {
            return ExitCode::CONFIG;
        }

        $project = new LandingProject($basePath);

        if (!$project->exists()) {
            $this->error($output, 'Situs belum ada. Jalankan: php smile make:landing <Nama>');

            return ExitCode::NOT_FOUND;
        }

        $host = (string) $input->getOption('host');
        $port = (string) $input->getOption('port');

        if (!in_array($host, ['127.0.0.1', 'localhost', '::1'], true)) {
            $this->error($output, 'Pratinjau hanya boleh di host loopback: 127.0.0.1, localhost, atau ::1.');

            return ExitCode::USAGE;
        }

        if (preg_match('/^\d{1,5}$/', $port) !== 1 || (int) $port < 1 || (int) $port > 65535) {
            $this->error($output, 'Port harus angka 1–65535.');

            return ExitCode::USAGE;
        }

        $editor = $input->getOption('edit') === true;
        $token = PreviewServer::generateToken();

        try {
            $site = $project->site();
            (new Builder($project))->build($site, $project->buildPath(), $site->baseUrl(), true);
            $server = new PreviewServer($project, $host, (int) $port, $editor, $token);
            $server->environment();
        } catch (SmileException $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::VALIDATION;
        }

        $output->writeln(sprintf('Landing preview: %s', $server->url()));

        if ($editor) {
            $output->writeln('Editor section aktif di / (simpan dengan Ctrl-S).');
        }

        $output->writeln('Tekan Ctrl-C untuk berhenti.');

        return $server->run();
    }
}
