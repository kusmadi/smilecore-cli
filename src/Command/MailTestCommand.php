<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Auth\Mail\MailerResetLinkSender;
use SmileCore\Cli\Project\Bootstrapper;
use SmileCore\Cli\Support\ExitCode;
use SmileCore\Foundation\Application;
use SmileCore\Notification\Mailer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

#[AsCommand(name: 'mail:test', description: 'Kirim satu email reset percobaan lewat mail()')]
final class MailTestCommand extends ProjectCommand
{
    protected function configure(): void
    {
        $this->addArgument('email', InputArgument::REQUIRED, 'Alamat tujuan pemeriksaan');

        $this->setHelp(<<<'HELP'
Mengirim satu email reset password percobaan lewat transport `mail()` (fungsi mail() PHP),
memakai template dan pengirim yang sama dengan reset password asli. Dipakai untuk memastikan
shared hosting benar-benar mengirim email.

Syarat: MAIL_TRANSPORT=mail dan MAIL_FROM yang valid di .env. Bila config cache aktif,
jalankan `php smile config:clear` lebih dulu.

Contoh:
  php smile mail:test budi@example.test

Exit: 0 terkirim ke MTA lokal, 1 mail() gagal, 2 email tidak valid, 3 config/proyek salah,
8 transport bukan "mail".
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
            $mailer = $application->container()->get(Mailer::class);
        } catch (Throwable $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::CONFIG;
        }

        if (!$mailer instanceof Mailer) {
            $this->error($output, 'Mailer tidak tersedia. Periksa config/notification.php.');

            return ExitCode::CONFIG;
        }

        $email = mb_strtolower(trim((string) $input->getArgument('email')));

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->error($output, 'Email tujuan tidak valid. Contoh: budi@example.test');

            return ExitCode::USAGE;
        }

        $transport = $application->config('notification.channels.mail.transport', 'log');

        if ($transport !== 'mail') {
            $this->error($output, sprintf(
                'Transport email saat ini "%s", bukan "mail". Set MAIL_TRANSPORT=mail dan MAIL_FROM di .env, jalankan php smile config:clear, lalu coba lagi.',
                is_string($transport) ? $transport : 'tidak dikenal',
            ));

            return ExitCode::PRECONDITION;
        }

        $url = $this->testUrl($application, $email);

        try {
            (new MailerResetLinkSender($mailer))->send($email, $url);
        } catch (Throwable $exception) {
            $this->error($output, $exception->getMessage());
            $this->error($output, 'Periksa MAIL_FROM, konfigurasi MTA, dan log server.');

            return ExitCode::FAILURE;
        }

        $output->writeln(sprintf('Email reset percobaan dikirim ke %s lewat mail().', $email));
        $output->writeln('Tautan di dalamnya sengaja tidak valid dan tidak mengubah akun apa pun.');
        $output->writeln('mail() = true berarti server menerima pesan untuk dikirim, bukan bukti sudah masuk kotak masuk.');
        $output->writeln('Periksa kotak masuk dan folder spam; bila tidak ada, periksa log MTA server.');

        return ExitCode::SUCCESS;
    }

    private function testUrl(Application $application, string $email): string
    {
        $base = rtrim((string) $application->config('app.url', ''), '/');

        if ($base === '') {
            $base = 'http://localhost';
        }

        return $base . '/reset-password/uji-' . bin2hex(random_bytes(8))
            . '?email=' . rawurlencode($email);
    }
}
