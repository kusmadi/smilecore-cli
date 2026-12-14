<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Cli\Support\ExitCode;
use SmileCore\Http\CloudflareRanges;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

#[AsCommand(name: 'proxy:cloudflare', description: 'Perbarui daftar rentang IP Cloudflare untuk TRUSTED_PROXIES')]
final class ProxyCloudflareCommand extends ProjectCommand
{
    private const TARGET = 'config/cloudflare-proxies.txt';

    protected function configure(): void
    {
        $this->addOption('write', null, InputOption::VALUE_NONE, 'Simpan hasil ke ' . self::TARGET);
        $this->addOption('file', null, InputOption::VALUE_REQUIRED, 'Baca daftar dari file lokal, bukan dari cloudflare.com');

        $this->setHelp(<<<'HELP'
Mengambil daftar rentang IP resmi Cloudflare (ips-v4 dan ips-v6), memeriksa bahwa setiap
baris adalah blok CIDR yang valid, lalu menampilkan hasilnya. Dengan --write, file
config/cloudflare-proxies.txt diganti seluruhnya, sehingga rentang lama yang sudah ditarik
Cloudflare tidak tertinggal. config/http.php membaca file itu dan tetap menggabungkannya
dengan TRUSTED_PROXIES dari .env.

Semua atau tidak sama sekali: bila unduhan gagal, satu baris tidak valid, atau salah satu
famili IP hilang, command berhenti tanpa mengubah file lama. Tidak ada alamat di luar
daftar resmi yang ditambahkan.

--file memakai salinan yang sudah diunduh sendiri (mis. server tanpa akses keluar); path
relatif dihitung dari root proyek.

Contoh:
  php smile proxy:cloudflare
  php smile proxy:cloudflare --write
  php smile proxy:cloudflare --file=ips.txt --write
  php smile config:clear   # bila config cache aktif

Jalankan berkala, mis. cron harian, agar daftar mengikuti Cloudflare.

Exit: 0 berhasil, 1 unduhan/isi/gagal tulis, 3 bukan proyek atau file --file tidak ada.
HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $basePath = $this->projectBasePath($output);

        if ($basePath === null) {
            return ExitCode::CONFIG;
        }

        try {
            $ranges = $this->ranges($basePath, $input, $output);
        } catch (Throwable $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::FAILURE;
        }

        if ($ranges === null) {
            return ExitCode::CONFIG;
        }

        if ($input->getOption('write') !== true) {
            foreach ($ranges as $range) {
                $output->writeln($range);
            }

            $this->error($output, sprintf(
                '%d rentang. Tambahkan --write untuk menyimpan ke %s.',
                count($ranges),
                self::TARGET,
            ));

            return ExitCode::SUCCESS;
        }

        try {
            CloudflareRanges::write($basePath . '/' . self::TARGET, $ranges);
        } catch (Throwable $exception) {
            $this->error($output, $exception->getMessage());

            return ExitCode::FAILURE;
        }

        $output->writeln(sprintf('%d rentang Cloudflare ditulis ke %s.', count($ranges), self::TARGET));
        $output->writeln('File lama diganti seluruhnya; rentang yang sudah ditarik Cloudflare hilang dari daftar.');
        $output->writeln('Jalankan php smile config:clear (atau config:cache) bila config cache aktif.');

        return ExitCode::SUCCESS;
    }

    /**
     * @return list<string>|null null bila file --file tidak dapat dibaca (sudah dilaporkan)
     */
    private function ranges(string $basePath, InputInterface $input, OutputInterface $output): ?array
    {
        $file = $input->getOption('file');

        if (!is_string($file) || $file === '') {
            return CloudflareRanges::fetch();
        }

        $path = is_file($file) ? $file : $basePath . '/' . ltrim($file, '/');
        $body = is_file($path) ? file_get_contents($path) : false;

        if (!is_string($body)) {
            $this->error($output, sprintf('File "%s" tidak dapat dibaca.', $file));

            return null;
        }

        return CloudflareRanges::parse($body);
    }
}
