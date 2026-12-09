<?php

namespace App\Console\Commands;

use App\Services\SqliteSyncService;
use Illuminate\Console\Command;

class ExportSqliteSnapshot extends Command
{
    protected $signature = 'app:export-sqlite
        {--output= : Path file output SQLite (default: database/initial_data.sqlite)}
        {--with-nativephp : Salin juga ke database/nativephp.sqlite untuk mode native:serve}';

    protected $description = 'Mengekspor seluruh data aktif dari database saat ini ke file SQLite offline siap pakai untuk build Electron/NativePHP';

    public function handle(SqliteSyncService $syncService): int
    {
        $target = $this->option('output') ?: database_path('initial_data.sqlite');

        $this->info("Mengekspor database aktif ke: {$target}");

        try {
            $counts = $syncService->exportCurrentDatabaseToSqlite($target);
        } catch (\Throwable $e) {
            $this->error('Ekspor gagal: ' . $e->getMessage());
            return self::FAILURE;
        }

        $rows = [];
        foreach ($counts as $table => $count) {
            $rows[] = [$table, $count];
        }
        $this->table(['Tabel', 'Jumlah Baris'], $rows);

        if ($this->option('with-nativephp')) {
            $nativeDb = database_path('nativephp.sqlite');
            if (!copy($target, $nativeDb)) {
                $this->error("Gagal menyalin ke {$nativeDb}");
                return self::FAILURE;
            }
            $this->info("Disalin juga ke: {$nativeDb}");
        }

        $sizeKb = number_format(filesize($target) / 1024, 1, ',', '.');
        $this->info("Selesai. Ukuran file SQLite: {$sizeKb} KB.");

        return self::SUCCESS;
    }
}
