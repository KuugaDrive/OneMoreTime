<?php

namespace App\Http\Controllers;

use App\Services\SqliteSyncService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class DatabaseBackupController extends Controller
{
    public function __construct(
        protected SqliteSyncService $syncService
    ) {}

    /**
     * Halaman Pengaturan Backup & Restore Database (Khusus Owner)
     */
    public function index()
    {
        $driver = DB::getDriverName();
        $dbName = DB::connection()->getDatabaseName();
        $dbSizeBytes = ($driver === 'sqlite' && is_string($dbName) && is_file($dbName))
            ? filesize($dbName)
            : null;

        $ringkasan = [
            'Pengguna' => DB::table('users')->count(),
            'Cabang (Aktif)' => DB::table('cabangs')->whereNull('deleted_at')->count(),
            'Kategori Beban Ops' => DB::table('beban_ops')->count(),
            'Transaksi Packing List' => DB::table('packing_lists')->count(),
            'Transaksi Cashless' => DB::table('cashlesses')->count(),
            'Detail Connote Cashless' => DB::table('cashless_items')->count(),
            'Transaksi Operasional' => DB::table('operasionals')->count(),
            'Transaksi Komisi Bulanan' => DB::table('komisis')->count(),
        ];

        $safetyBackups = [];
        $backupDir = storage_path('app/backups');
        if (is_dir($backupDir)) {
            $files = glob($backupDir . '/*.sqlite') ?: [];
            rsort($files);
            foreach (array_slice($files, 0, 5) as $f) {
                $safetyBackups[] = [
                    'name' => basename($f),
                    'size' => filesize($f),
                    'time' => Carbon::createFromTimestamp(filemtime($f))->timezone('Asia/Jakarta')->format('d-m-Y H:i'),
                ];
            }
        }

        return view('pengaturan.backup', [
            'driver' => $driver,
            'dbPathDisplay' => $driver === 'sqlite' ? basename((string) $dbName) : (string) $dbName,
            'dbSizeBytes' => $dbSizeBytes,
            'ringkasan' => $ringkasan,
            'safetyBackups' => $safetyBackups,
        ]);
    }

    /**
     * Mengunduh salinan database dalam format SQLite (.sqlite)
     */
    public function download()
    {
        $timestamp = Carbon::now('Asia/Jakarta')->format('Ymd-His');
        $downloadName = "backup-jne-{$timestamp}.sqlite";
        $tempDir = storage_path('app/temp_backup');
        $tempFile = $tempDir . DIRECTORY_SEPARATOR . $downloadName;

        try {
            $this->syncService->exportCurrentDatabaseToSqlite($tempFile);

            return response()->download($tempFile, $downloadName, [
                'Content-Type' => 'application/vnd.sqlite3',
            ])->deleteFileAfterSend(true);
        } catch (\Throwable $e) {
            @unlink($tempFile);
            Log::error('Gagal membuat backup database: ' . $e->getMessage());

            return redirect()
                ->route('pengaturan.backup')
                ->with('error', 'Gagal membuat file backup database: ' . $e->getMessage());
        }
    }

    /**
     * Memulihkan database dari file backup SQLite (.sqlite)
     */
    public function restore(Request $request)
    {
        $request->validate([
            'backup_file' => ['required', 'file', 'max:51200'],
            'konfirmasi_restore' => ['required', 'accepted'],
        ], [
            'backup_file.required' => 'Pilih file backup (.sqlite) terlebih dahulu.',
            'backup_file.file' => 'Berkas yang diunggah tidak valid.',
            'backup_file.max' => 'Ukuran file backup maksimal 50 MB.',
            'konfirmasi_restore.required' => 'Centang kotak konfirmasi sebelum memulihkan database.',
            'konfirmasi_restore.accepted' => 'Centang kotak konfirmasi sebelum memulihkan database.',
        ]);

        $uploadedFile = $request->file('backup_file');
        $tempPath = $uploadedFile->getRealPath();

        try {
            // 1. Validasi file SQLite sebelum mengubah data aktif
            $this->syncService->validateSqliteSnapshot($tempPath);

            // 2. Simpan backup pengaman otomatis dari database saat ini sebelum ditimpa
            $safetyDir = storage_path('app/backups');
            if (!is_dir($safetyDir)) {
                mkdir($safetyDir, 0755, true);
            }
            $safetyFile = $safetyDir . DIRECTORY_SEPARATOR . 'pre-restore-' . Carbon::now('Asia/Jakarta')->format('Ymd-His') . '.sqlite';
            $this->syncService->exportCurrentDatabaseToSqlite($safetyFile);

            // 3. Pulihkan seluruh data secara atomik
            $counts = $this->syncService->importFromSqliteFile($tempPath);

            $totalPl = $counts['packing_lists'] ?? 0;
            $totalCs = $counts['cashlesses'] ?? 0;

            return redirect()
                ->route('pengaturan.backup')
                ->with('success', "Database berhasil dipulihkan ({$totalPl} Packing List, {$totalCs} Cashless). Salinan pengaman otomatis disimpan sebelum pemulihan.");
        } catch (\Throwable $e) {
            Log::error('Gagal memulihkan database: ' . $e->getMessage());

            return redirect()
                ->route('pengaturan.backup')
                ->with('error', 'Pemulihan database gagal: ' . $e->getMessage());
        }
    }
}
