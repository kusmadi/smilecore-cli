<?php

declare(strict_types=1);

namespace SmileCore\Cli\Command;

use SmileCore\Cli\Support\ExitCode;
use SmileCore\Config\Loader;
use SmileCore\Env\Env;
use SmileCore\Exception\ConfigurationException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Writes every config/*.php file into bootstrap/cache/config.php.
 *
 * The cached file bakes in resolved environment values, so it must be rebuilt after a
 * deployment changes `.env`. It contains secrets, which is why it is written 0640 and lives
 * in bootstrap/cache (already outside the web root and git-ignored).
 */
#[AsCommand(name: 'config:cache', description: 'Gabungkan seluruh config menjadi satu file cache')]
final class ConfigCacheCommand extends ProjectCommand
{
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $basePath = $this->projectBasePath($output);

        if ($basePath === null) {
            return ExitCode::CONFIG;
        }

        try {
            Env::load($basePath . '/.env');

            $config = (new Loader())->load($basePath . '/config');
            $target = $basePath . '/bootstrap/cache/config.php';
            $directory = dirname($target);

            if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
                throw new ConfigurationException(sprintf('Direktori "%s" tidak dapat dibuat.', $directory));
            }

            $contents = "<?php\n\ndeclare(strict_types=1);\n\n// Dibuat oleh `smile config:cache`. Jangan diedit manual.\nreturn "
                . var_export($config, true) . ";\n";

            if (@file_put_contents($target, $contents, LOCK_EX) === false) {
                throw new ConfigurationException(sprintf('Config cache "%s" tidak dapat ditulis.', $target));
            }

            @chmod($target, 0640);
        } catch (Throwable $exception) {
            $this->error($output, sprintf('Config cache gagal dibuat: %s', $exception->getMessage()));

            return ExitCode::CONFIG;
        }

        $output->writeln(sprintf('Config cache dibuat: bootstrap/cache/config.php (%d file config).', count($config)));
        $output->writeln('Jalankan ulang command ini setiap kali .env atau config/ berubah.');

        return ExitCode::SUCCESS;
    }
}
