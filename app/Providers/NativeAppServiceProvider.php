<?php

namespace App\Providers;

use App\Models\Cabang;
use App\Models\Status;
use App\Models\User;
use App\Services\SqliteSyncService;
use Database\Seeders\BebanOpsSeeder;
use Database\Seeders\StatusSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Native\Laravel\Contracts\ProvidesPhpIni;
use Native\Laravel\Facades\Window;

class NativeAppServiceProvider implements ProvidesPhpIni
{
    public function boot(): void
    {
        $this->ensureInitialDatabaseReady();

        $isDebug = (bool) config('app.debug', false);

        Window::open()
            ->title(config('app.name', 'Sistem Administrasi Keuangan'))
            ->width(1280)
            ->height(800)
            ->minWidth(1024)
            ->minHeight(680)
            ->showDevTools($isDebug);
    }

    /**
     * Memastikan database SQLite lokal pada mode desktop offline terinisialisasi
     * saat aplikasi pertama kali dijalankan di komputer Windows.
     */
    protected function ensureInitialDatabaseReady(): void
    {
        try {
            if (!Schema::hasTable('users')) {
                Artisan::call('migrate', ['--force' => true]);
            }

            if (Schema::hasTable('users') && User::count() === 0) {
                $initialSnapshot = database_path('initial_data.sqlite');

                if (is_file($initialSnapshot)) {
                    $sync = new SqliteSyncService();
                    $sync->importFromSqliteFile($initialSnapshot);
                    Log::info('NativePHP first-run: data awal berhasil dimuat dari database/initial_data.sqlite.');
                    return;
                }

                // Fallback jika file snapshot data awal tidak ditemukan
                if (Status::count() === 0) {
                    (new StatusSeeder())->run();
                }

                (new BebanOpsSeeder())->run();

                if (Cabang::withTrashed()->count() === 0) {
                    Cabang::create([
                        'id_cab' => 'CB-001',
                        'nama_cabang' => 'Gorda Raya',
                        'user_name_jne' => 'BASECLG',
                        'alamat' => 'Jl. Raya Gorda, Banten',
                        'nama_pic' => 'PIC Gorda Raya',
                        'no_hp' => '081234567890',
                    ]);
                }

                User::create([
                    'id_user' => 'USR-001',
                    'username' => 'owner_utama',
                    'no_hp' => '081234567890',
                    'alamat' => 'Jl. Raya Gorda, Banten',
                    'status_id' => 'ST-001',
                    'role' => 'owner',
                    'id_cab' => null,
                    'password' => Hash::make('password'),
                ]);

                Log::info('NativePHP first-run: data master dasar berhasil diinisialisasi.');
            }
        } catch (\Throwable $e) {
            Log::error('NativePHP first-run gagal menginisialisasi database: ' . $e->getMessage());
        }
    }

    public function phpIni(): array
    {
        $isDebug = (bool) config('app.debug', false);

        return [
            'memory_limit' => '512M',
            'display_errors' => $isDebug ? '1' : '0',
            'error_reporting' => $isDebug ? 'E_ALL' : 'E_ALL & ~E_DEPRECATED & ~E_STRICT',
            'upload_max_filesize' => '64M',
            'post_max_size' => '64M',
        ];
    }
}
