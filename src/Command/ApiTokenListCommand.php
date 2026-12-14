<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Auth\Api\ApiTokenStore;
use SmileCore\Auth\Auth;
use SmileCore\Auth\User;
use SmileCore\Cli\Project\Bootstrapper;
use SmileCore\Cli\Support\ExitCode;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

#[AsCommand(name: 'api:token:list', description: 'Tampilkan token API milik satu pengguna')]
final class ApiTokenListCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'Email pengguna pemilik token')
            ->addOption('json', null, InputOption::VALUE_NONE, 'Keluarkan sebagai JSON');

        $this->setHelp(<<<'HELP'
Menampilkan token milik satu pengguna: ID, nama, ability, kedaluwarsa, dan pemakaian
terakhir. Token plaintext tidak pernah ditampilkan.

Contoh:
  php smile api:token:list budi@example.test
  php smile api:token:list budi@example.test --json

Cabut token dengan ID dari daftar ini:
  php smile api:token:revoke budi@example.test 12
HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $basePath = $this->projectBasePath($output);

        if ($basePath === null) {
            return ExitCode::CONFIG;
        }

        try {
            $application = (new Bootstrapper())->boot($basePath);
            $store = $application->container()->get(ApiTokenStore::class);
            $auth = $application->container()->get(Auth::class);
        } catch (Throwable $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::CONFIG;
        }

        if (!$store instanceof ApiTokenStore || !$auth instanceof Auth) {
            $this->error($output, 'Autentikasi belum terpasang. Jalankan: php smile auth:install');

            return ExitCode::CONFIG;
        }

        $email = mb_strtolower(trim((string) $input->getArgument('email')));

        if ($email === '') {
            $this->error($output, 'Email pengguna wajib diisi.');

            return ExitCode::USAGE;
        }

        $class = $auth->userModel();

        try {
            $user = $class::query()->where('email', $email)->first();
        } catch (Throwable $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::DATABASE;
        }

        if (!$user instanceof User) {
            $this->error($output, sprintf('Pengguna dengan email "%s" tidak ditemukan.', $email));

            return ExitCode::FAILURE;
        }

        try {
            $tokens = $store->forUser((int) $user->getKey());
        } catch (Throwable $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::DATABASE;
        }

        if ($input->getOption('json') === true) {
            $rows = [];

            foreach ($tokens as $token) {
                $rows[] = [
                    'id' => $token->id,
                    'name' => $token->name,
                    'abilities' => $token->abilities,
                    'expires_at' => $token->expiresAt,
                    'last_used_at' => $token->lastUsedAt,
                ];
            }

            $output->writeln((string) json_encode(
                $rows,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
            ));

            return ExitCode::SUCCESS;
        }

        if ($tokens === []) {
            $output->writeln(sprintf('Belum ada token API untuk %s.', $email));

            return ExitCode::SUCCESS;
        }

        $table = new Table($output);
        $table->setHeaders(['ID', 'Nama', 'Ability', 'Kedaluwarsa', 'Terakhir dipakai']);

        foreach ($tokens as $token) {
            $table->addRow([
                $token->id,
                $token->name,
                implode(', ', $token->abilities),
                $token->expiresAt ?? 'tidak ada',
                $token->lastUsedAt ?? 'belum dipakai',
            ]);
        }

        $table->render();

        return ExitCode::SUCCESS;
    }
}
