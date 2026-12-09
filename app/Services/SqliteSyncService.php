<?php

namespace App\Services;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDO;
use RuntimeException;

class SqliteSyncService
{
    /**
     * Urutan tabel aplikasi yang disinkronkan (parent -> child menghormati FK).
     */
    public const APP_TABLES = [
        'statuses',
        'cabangs',
        'beban_ops',
        'users',
        'packing_lists',
        'operasionals',
        'komisis',
        'cashlesses',
        'cashless_items',
    ];

    /**
     * Validasi magic bytes header file SQLite 3.
     */
    public function isValidSqliteFile(string $filePath): bool
    {
        if (!is_file($filePath) || !is_readable($filePath) || filesize($filePath) < 100) {
            return false;
        }

        $handle = fopen($filePath, 'rb');
        if (!$handle) {
            return false;
        }

        $header = fread($handle, 16);
        fclose($handle);

        return $header === "SQLite format 3\0";
    }

    /**
     * Memvalidasi isi file SQLite sumber agar dipastikan memuat tabel inti & minimal 1 Owner aktif.
     *
     * @return array<string, int> Ringkasan jumlah baris per tabel
     */
    public function validateSqliteSnapshot(string $sqlitePath): array
    {
        if (!$this->isValidSqliteFile($sqlitePath)) {
            throw new RuntimeException('File bukan database SQLite 3 yang valid.');
        }

        $pdo = new PDO('sqlite:' . $sqlitePath);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $existingTables = $pdo->query("SELECT name FROM sqlite_master WHERE type='table'")
            ->fetchAll(PDO::FETCH_COLUMN);

        foreach (self::APP_TABLES as $requiredTable) {
            if (!in_array($requiredTable, $existingTables, true)) {
                throw new RuntimeException("Struktur backup tidak valid: tabel '{$requiredTable}' tidak ditemukan.");
            }
        }

        // Pastikan minimal ada 1 Owner berstatus Aktif (level 1)
        $ownerAktifCount = (int) $pdo->query("
            SELECT COUNT(*) FROM users u
            INNER JOIN statuses s ON s.id_status = u.status_id
            WHERE u.role = 'owner' AND s.level = 1
        ")->fetchColumn();

        if ($ownerAktifCount < 1) {
            throw new RuntimeException('Backup ditolak: tidak ditemukan akun Owner berstatus Aktif di dalam file.');
        }

        $counts = [];
        foreach (self::APP_TABLES as $table) {
            $counts[$table] = (int) $pdo->query("SELECT COUNT(*) FROM \"{$table}\"")->fetchColumn();
        }

        return $counts;
    }

    /**
     * Membuat snapshot file SQLite dari database aktif saat ini (mendukung driver SQLite maupun MariaDB/MySQL).
     */
    public function exportCurrentDatabaseToSqlite(string $targetPath): array
    {
        $dir = dirname($targetPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        if (file_exists($targetPath)) {
            @unlink($targetPath);
        }

        $driver = DB::getDriverName();

        // Jika sudah di SQLite, gunakan VACUUM INTO untuk snapshot atomik yang bersih (WAL-safe)
        if ($driver === 'sqlite') {
            $escaped = str_replace("'", "''", $targetPath);
            try {
                DB::statement("VACUUM INTO '{$escaped}'");
                return $this->validateSqliteSnapshot($targetPath);
            } catch (\Throwable $e) {
                // Fallback checkpoint + copy
                @unlink($targetPath);
                DB::statement('PRAGMA wal_checkpoint(TRUNCATE)');
                $currentDb = DB::connection()->getDatabaseName();
                if (!copy($currentDb, $targetPath)) {
                    throw new RuntimeException('Gagal menyalin file database SQLite.');
                }
                return $this->validateSqliteSnapshot($targetPath);
            }
        }

        // Jika driver MariaDB/MySQL: buat file SQLite baru, jalankan seluruh migration, lalu salin semua baris
        touch($targetPath);

        $tempConnName = 'sqlite_export_temp';
        config([
            "database.connections.{$tempConnName}" => [
                'driver' => 'sqlite',
                'database' => $targetPath,
                'prefix' => '',
                'foreign_key_constraints' => false,
            ],
        ]);

        DB::purge($tempConnName);

        try {
            Artisan::call('migrate', [
                '--database' => $tempConnName,
                '--force' => true,
            ]);

            $targetDb = DB::connection($tempConnName);
            $targetDb->statement('PRAGMA foreign_keys = OFF');

            $counts = [];
            $targetDb->beginTransaction();

            try {
                // Kosongkan tabel aplikasi dari child ke parent bila ada data dari migration backfill
                foreach (array_reverse(self::APP_TABLES) as $table) {
                    $targetDb->table($table)->delete();
                }

                // Salin data dari database aktif (MariaDB) ke SQLite
                foreach (self::APP_TABLES as $table) {
                    $rows = DB::table($table)->get();
                    $count = 0;

                    if ($rows->isNotEmpty()) {
                        $targetColumns = Schema::connection($tempConnName)->getColumnListing($table);
                        $chunks = $rows->chunk(100);

                        foreach ($chunks as $chunk) {
                            $payload = [];
                            foreach ($chunk as $row) {
                                $arr = (array) $row;
                                $filtered = array_intersect_key($arr, array_flip($targetColumns));
                                $payload[] = $filtered;
                                $count++;
                            }
                            if (!empty($payload)) {
                                $targetDb->table($table)->insert($payload);
                            }
                        }
                    }

                    $counts[$table] = $count;
                }

                $targetDb->commit();
            } catch (\Throwable $e) {
                $targetDb->rollBack();
                throw $e;
            }

            $targetDb->statement('PRAGMA foreign_keys = ON');
            DB::disconnect($tempConnName);
            DB::purge($tempConnName);

            return $counts;
        } catch (\Throwable $e) {
            DB::disconnect($tempConnName);
            DB::purge($tempConnName);
            @unlink($targetPath);
            throw $e;
        }
    }

    /**
     * Memulihkan seluruh data aplikasi dari file SQLite ke database aktif saat ini (WAL-safe & bebas file-lock Windows).
     *
     * @return array<string, int> Jumlah baris yang dipulihkan per tabel
     */
    public function importFromSqliteFile(string $sourcePath): array
    {
        $this->validateSqliteSnapshot($sourcePath);

        $sourcePdo = new PDO('sqlite:' . $sourcePath);
        $sourcePdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $driver = DB::getDriverName();

        if ($driver === 'sqlite') {
            DB::statement('PRAGMA foreign_keys = OFF');
        } else {
            DB::statement('SET FOREIGN_KEY_CHECKS=0');
        }

        $counts = [];

        try {
            DB::beginTransaction();

            // Hapus isi lama dari child ke parent
            foreach (array_reverse(self::APP_TABLES) as $table) {
                if (Schema::hasTable($table)) {
                    DB::table($table)->delete();
                }
            }

            // Salin seluruh baris dari file SQLite sumber ke database aktif
            foreach (self::APP_TABLES as $table) {
                if (!Schema::hasTable($table)) {
                    continue;
                }

                $targetColumns = Schema::getColumnListing($table);
                $stmt = $sourcePdo->query("SELECT * FROM \"{$table}\"");
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

                $count = 0;
                foreach (array_chunk($rows, 100) as $chunk) {
                    $payload = [];
                    foreach ($chunk as $row) {
                        $filtered = array_intersect_key($row, array_flip($targetColumns));
                        $payload[] = $filtered;
                        $count++;
                    }
                    if (!empty($payload)) {
                        DB::table($table)->insert($payload);
                    }
                }

                $counts[$table] = $count;
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        } finally {
            if ($driver === 'sqlite') {
                DB::statement('PRAGMA foreign_keys = ON');
            } else {
                DB::statement('SET FOREIGN_KEY_CHECKS=1');
            }
        }

        return $counts;
    }
}
