<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Auth\Api\ApiTokenStore;
use SmileCore\Auth\Auth;
use SmileCore\Auth\User;
use SmileCore\Cli\Project\Bootstrapper;
use SmileCore\Cli\Support\ExitCode;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

#[AsCommand(name: 'api:token:revoke', description: 'Cabut token API milik satu pengguna')]
final class ApiTokenRevokeCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'Email pengguna pemilik token')
            ->addArgument('id', InputArgument::REQUIRED, 'ID token yang dicabut');

        $this->setHelp(<<<'HELP'
Mencabut token Bearer milik pengguna tertentu. Pencabutan dibatasi pada pemilik, sehingga
email yang salah tidak dapat menghapus token pengguna lain.

Contoh:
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
        $rawId = trim((string) $input->getArgument('id'));

        if ($email === '') {
            $this->error($output, 'Email pengguna wajib diisi.');

            return ExitCode::USAGE;
        }

        if (preg_match('/^[1-9]\d{0,17}$/', $rawId) !== 1) {
            $this->error($output, 'ID token harus bilangan bulat positif.');

            return ExitCode::USAGE;
        }

        $id = (int) $rawId;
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
            $revoked = $store->revoke($id, (int) $user->getKey());
        } catch (Throwable $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::DATABASE;
        }

        if (!$revoked) {
            $this->error($output, sprintf('Token #%d tidak ditemukan untuk %s.', $id, $email));

            return ExitCode::FAILURE;
        }

        $output->writeln(sprintf('Token #%d milik %s dicabut.', $id, $email));

        return ExitCode::SUCCESS;
    }
}
