# smilecore/cli

Binary `smile` untuk proyek SmileCore: generator kode, migration, database, route,
auth/RBAC, REST API, queue, cache, Landing Studio, dan diagnostik. Package ini hanya
berisi lapisan konsol; framework dan package fitur tetap bekerja tanpa CLI.

## Instalasi

```bash
composer require smilecore/cli
vendor/bin/smile version
```

Proyek hasil `smile new` sudah memuat shim `./smile`, sehingga perintah dapat ditulis
`php smile ...` dari folder proyek. Dari root monorepo gunakan
`php packages/cli/bin/smile ...`.

## Command

Command hanya didaftarkan bila sudah diimplementasikan dan diuji (blueprint §7.1), jadi
`smile list` tidak pernah menampilkan command palsu.

| Domain | Command |
|---|---|
| Proyek | `new`, `serve`, `version`, `doctor`, `route:list`, `benchmark` |
| Generator kelas | `make:controller`, `make:model`, `make:migration`, `make:middleware`, `make:request`, `make:seeder`, `make:factory`, `make:job` |
| Generator UI & situs | `make:admin`, `make:dashboard`, `make:landing`, `make:page` |
| Bake | `bake` (interaktif), `bake <mode> <Name>`, `bake scaffold` |
| Migration & database | `migrate`, `migrate:rollback`, `migrate:status`, `db:seed`, `db:show` |
| Auth & RBAC | `auth:install`, `make:role`, `make:permission`, `role:grant`, `role:assign`, `user:roles`, `two-factor:reset` |
| REST API | `api:docs`, `api:token`, `api:token:list`, `api:token:revoke` |
| Email | `mail:test` |
| Jaringan | `proxy:cloudflare` |
| Landing Studio | `landing:build`, `landing:preview`, `landing:export`, `landing:publish`, `landing:versions`, `landing:rollback` |
| Cache & config | `cache:clear`, `config:cache`, `config:clear` |
| Queue | `queue:work`, `queue:failed`, `queue:retry` |

Setiap command punya `--help` dengan contoh dan exit code. Flag global:
`--no-interaction` (`-n`), `--quiet`, `--ansi|--no-ansi`, `-v|-vv|-vvv`.

## Exit code

| Kode | Arti |
|---|---|
| 0 | Sukses |
| 1 | Error umum / exception tak tertangani |
| 2 | Kesalahan penggunaan (argumen/opsi salah) |
| 3 | Environment/config tidak valid (`.env`, `APP_KEY`, config hilang) |
| 4 | Database tidak tersedia / migration gagal |
| 5 | Validasi input gagal |
| 6 | Resource tidak ditemukan |
| 7 | Konflik file (target sudah ada, tanpa `--force`) |
| 8 | Prasyarat tidak terpenuhi (`doctor` FAIL, dependency hilang) |
| 130 | Dibatalkan pengguna (Ctrl-C) |

Konstanta tersedia di `SmileCore\Cli\Support\ExitCode`.

## Isi package

| Namespace | Peran |
|---|---|
| `SmileCore\Cli\Application` | Registrasi command dan entrypoint Symfony Console |
| `SmileCore\Cli\Command` | 50 command; `ProjectCommand` mem-boot aplikasi, `GeneratorCommand`/`MakeClassCommand` menulis file generator |
| `SmileCore\Cli\Generator` | `FileGenerator`, `FileExistsException` |
| `SmileCore\Cli\Project` | `Bootstrapper` (boot aplikasi dari proyek), `ProjectDetector` |
| `SmileCore\Cli\Skeleton` | `Skeleton` untuk `smile new` |
| `SmileCore\Cli\Support` | `ExitCode`, `RouteList` |

## Perilaku

- Data ke stdout, diagnostik/error ke stderr.
- Generator menolak menimpa file tanpa konfirmasi; `--dry-run` tidak menulis apa pun.
- `migrate:rollback` menolak `APP_ENV` selain `local` tanpa `--force` dan tidak meminta
  konfirmasi interaktif; `landing:rollback` tidak memeriksa environment dan juga tidak
  meminta konfirmasi.
- `serve` default-nya mengikat `127.0.0.1:8000`; `--host` dapat mengarahkan ke alamat lain.
- `db:backup` memakai `mysqldump` dengan `MYSQL_PWD`, menulis file `0600`, dan menolak
  menimpa tanpa `--force`; alur restore diuji di `tests/Integration/DbBackupCommandTest.php`.

## Test

```bash
SMILE_TEST_DB_PASSWORD=root vendor/bin/phpunit
```

Test integrasi mencakup `smile new`, `auth:install`, `bake crud`, `make:*`,
`migrate`, `queue:work`, dan pipeline Landing Studio.

## Dokumentasi

- API PHP publik: [`docs/api-php.md`](../../docs/api-php.md).
- Exit code dan daftar command lengkap: [`docs/architecture/blueprint.md`](../../docs/architecture/blueprint.md) §7.
