<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Native\Electron\Concerns\LocatesPhpBinary;
use Native\Electron\Facades\Updater;

class NativeWinCommand extends Command
{
    use LocatesPhpBinary;

    protected $signature = 'native:win
        {arch=x64 : Arsitektur Windows yang akan di-build (x64)}
        {--publish : Publish hasil build}
        {--skip-composer : Lewati langkah composer install --no-dev}
        {--npm-update : Jalankan npm update di direktori Electron sebelum build}
        {--sync-icons-only : Hanya sinkronisasi ikon ke NativePHP tanpa menjalankan build}';

    protected $description = 'Sinkronisasi logo/ikon aplikasi dan build installer desktop Windows (.exe) via NativePHP tanpa timeout';

    public function handle(): int
    {
        $this->info('Menyiapkan build aplikasi desktop Windows (NativePHP)...');

        if (!$this->syncNativeIcons()) {
            return Command::FAILURE;
        }

        if ($this->option('sync-icons-only')) {
            $this->info('Sinkronisasi ikon NativePHP selesai.');
            return Command::SUCCESS;
        }

        $electronJsPath = base_path('vendor/nativephp/electron/resources/js');
        if (!is_dir($electronJsPath)) {
            $this->error('Direktori vendor/nativephp/electron/resources/js tidak ditemukan. Jalankan php artisan native:install terlebih dahulu.');
            return Command::FAILURE;
        }

        $env = $this->getBuildEnvironmentVariables();

        if (!is_dir($electronJsPath . DIRECTORY_SEPARATOR . 'node_modules')) {
            $this->info('Menginstal dependensi Electron (npm install)...');
            $installResult = Process::path($electronJsPath)
                ->env($env)
                ->forever()
                ->run('npm install', function (string $type, string $output) {
                    echo $output;
                });

            if (!$installResult->successful()) {
                $this->error('Gagal menjalankan npm install di direktori NativePHP Electron.');
                return Command::FAILURE;
            }
        } elseif ($this->option('npm-update')) {
            $this->info('Memperbarui dependensi Electron (npm update)...');
            $updateResult = Process::path($electronJsPath)
                ->env($env)
                ->forever()
                ->run('npm update', function (string $type, string $output) {
                    echo $output;
                });

            if (!$updateResult->successful()) {
                $this->error('Gagal menjalankan npm update di direktori NativePHP Electron.');
                return Command::FAILURE;
            }
        }

        if (!$this->option('skip-composer')) {
            $this->info('Menjalankan composer install --no-dev (tanpa batas timeout)...');
            $composerResult = Process::path(base_path())
                ->forever()
                ->run('composer install --no-dev', function (string $type, string $output) {
                    echo $output;
                });

            if (!$composerResult->successful()) {
                $this->error('Gagal menjalankan composer install --no-dev.');
                return Command::FAILURE;
            }
        }

        // Pastikan ulang ikon terbaru tersinkron tepat sebelum Electron Builder berjalan
        $this->syncNativeIcons();

        $arch = strtolower((string) $this->argument('arch'));
        $buildCommand = $this->option('publish') ? 'publish' : 'build';
        $npmScript = $arch === 'x64' ? "{$buildCommand}:win-x64" : "{$buildCommand}:win-{$arch}";

        $this->info(($this->option('publish') ? 'Publishing' : 'Building') . " Windows installer ({$npmScript})...");

        $buildResult = Process::path($electronJsPath)
            ->env($env)
            ->forever()
            ->run("npm run {$npmScript}", function (string $type, string $output) {
                echo $output;
            });

        if (!$buildResult->successful()) {
            $this->error("Proses npm run {$npmScript} gagal (exit code: {$buildResult->exitCode()}).");
            return Command::FAILURE;
        }

        $this->info('Build installer Windows selesai! Cek hasil di folder dist/.');

        return Command::SUCCESS;
    }

    protected function syncNativeIcons(): bool
    {
        $iconPng = public_path('icon.png');
        $faviconIco = public_path('favicon.ico');

        if (!is_file($iconPng)) {
            $this->error('File public/icon.png tidak ditemukan.');
            return false;
        }

        $electronJsPath = base_path('vendor/nativephp/electron/resources/js');
        $buildDir = $electronJsPath . DIRECTORY_SEPARATOR . 'build';
        $resourcesDir = $electronJsPath . DIRECTORY_SEPARATOR . 'resources';

        if (!is_dir($electronJsPath)) {
            $this->warn('Direktori vendor/nativephp/electron/resources/js belum tersedia. Jalankan php artisan native:install terlebih dahulu jika belum.');
            return true;
        }

        if (is_dir($buildDir)) {
            File::copy($iconPng, $buildDir . DIRECTORY_SEPARATOR . 'icon.png');

            if (is_file($faviconIco) && filesize($faviconIco) > 0) {
                File::copy($faviconIco, $buildDir . DIRECTORY_SEPARATOR . 'icon.ico');
            }

            $staleFolderIco = $buildDir . DIRECTORY_SEPARATOR . 'folder.ico';
            if (is_file($staleFolderIco)) {
                @unlink($staleFolderIco);
            }
        }

        if (is_dir($resourcesDir)) {
            File::copy($iconPng, $resourcesDir . DIRECTORY_SEPARATOR . 'icon.png');
        }

        $cachedIconDir = base_path('dist/.icon-ico');
        if (is_dir($cachedIconDir)) {
            File::deleteDirectory($cachedIconDir);
        }

        $this->info('Ikon aplikasi berhasil disinkronkan ke NativePHP Electron (build/icon.png, build/icon.ico, resources/icon.png).');

        return true;
    }

    protected function getBuildEnvironmentVariables(): array
    {
        $appName = config('nativephp.app_name', config('app.name', 'Sistem Administrasi Keuangan'));

        return array_merge(
            [
                'APP_PATH' => base_path(),
                'APP_URL' => config('app.url'),
                'NATIVEPHP_BUILDING' => true,
                'NATIVEPHP_PHP_BINARY_VERSION' => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
                'NATIVEPHP_PHP_BINARY_PATH' => base_path($this->phpBinaryPath()),
                'NATIVEPHP_CERTIFICATE_FILE_PATH' => base_path($this->binaryPackageDirectory() . 'cacert.pem'),
                'NATIVEPHP_APP_NAME' => $appName,
                'NATIVEPHP_APP_ID' => config('nativephp.app_id'),
                'NATIVEPHP_APP_VERSION' => config('nativephp.version'),
                'NATIVEPHP_APP_FILENAME' => Str::slug($appName),
                'NATIVEPHP_APP_AUTHOR' => config('nativephp.author'),
                'NATIVEPHP_UPDATER_CONFIG' => json_encode(Updater::builderOptions()),
                'NATIVEPHP_DEEPLINK_SCHEME' => config('nativephp.deeplink_scheme'),
            ],
            Updater::environmentVariables(),
        );
    }
}
