<?php

namespace App\Http\Controllers;

use App\Models\Cashless;
use App\Models\PackingList;
use App\Services\Ekstraksi\CashlessPdfParser;
use App\Services\Ekstraksi\HasilEkstraksi;
use App\Services\Ekstraksi\PackingListPdfParser;
use App\Services\Ekstraksi\PdfTextReader;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class EkstraksiPdfController extends Controller
{
    public function __construct(
        protected PdfTextReader $pdfReader,
        protected PackingListPdfParser $plParser,
        protected CashlessPdfParser $csParser
    ) {}

    /**
     * Sanitasi nama file PDF asli (BAGIAN B.3)
     */
    public static function sanitizeFileName(string $filename): string
    {
        // 1. Ambil basename (buang direktori / path traversal)
        $clean = basename(str_replace(['\\', '/'], '/', $filename));

        // 2. Buang karakter aneh/berbahaya (hanya izinkan huruf, angka, spasi, titik, strip, garis bawah, kurung)
        $clean = preg_replace('/[^a-zA-Z0-9\s\.\-_()]/u', '_', $clean);
        $clean = preg_replace('/[\x00-\x1F\x7F]/u', '', $clean);
        $clean = trim($clean);

        // 3. Batasi panjang maksimal 255 karakter dengan mempertahankan ekstensi .pdf jika ada
        if (mb_strlen($clean) > 255) {
            $ext = pathinfo($clean, PATHINFO_EXTENSION);
            if (!empty($ext)) {
                $extWithDot = '.' . $ext;
                $maxBaseLen = 255 - mb_strlen($extWithDot);
                $clean = mb_substr($clean, 0, $maxBaseLen) . $extWithDot;
            } else {
                $clean = mb_substr($clean, 0, 255);
            }
        }

        return $clean;
    }

    /**
     * Ekstraksi PDF untuk Transaksi Packing List
     */
    public function ekstrakPackingList(Request $request): JsonResponse
    {
        $this->authorizeAdminAccess();

        $validationError = $this->validateUpload($request);
        if ($validationError) {
            return $validationError;
        }

        $file = $request->file('file');
        $namaFilePdf = self::sanitizeFileName($file->getClientOriginalName());

        try {
            $text = $this->pdfReader->readAllText($file->getRealPath());
        } catch (Exception $e) {
            return response()->json(HasilEkstraksi::error($e->getMessage())->toArray(), 422);
        }

        $user = auth()->user();
        $hasil = $this->plParser->parse($text, $user);

        if (!$hasil->isSuccess()) {
            return response()->json($hasil->toArray(), 422);
        }

        // Peringatan nama file sudah pernah dipakai (BAGIAN B.3)
        if (PackingList::where('nama_file_pdf', $namaFilePdf)->exists()) {
            $hasil->addPeringatan("Nama file ini sudah pernah dipakai pada transaksi lain.");
        }

        $data = $hasil->data;
        $data['nama_file_pdf'] = $namaFilePdf;

        // BAGIAN C.1: Form Owner JANGAN memilih cabang otomatis (dibiarkan null)
        if ($user && $user->isOwner()) {
            $data['id_cab'] = null;
            $data['nama_cabang'] = null;
        }

        $token = null;
        // BAGIAN D.1: Admin menyimpan hasil di cache dengan token sekali pakai
        if ($user && $user->isAdmin()) {
            $token = Str::random(64);
            $ttlMinutes = (int) config('ekstraksi.token_ttl_menit', 30);
            Cache::put("ekstraksi_token_{$token}", [
                'token' => $token,
                'user_id' => $user->id_user,
                'id_cab' => $user->id_cab,
                'doc_type' => 'packing_list',
                'data' => $data,
                'peringatan' => $hasil->peringatan,
                'nama_file_pdf' => $namaFilePdf,
                'agent_name' => $data['agent_name'] ?? null,
            ], now()->addMinutes($ttlMinutes));
        }

        $responseArray = [
            'data' => $data,
            'peringatan' => $hasil->peringatan,
            'galat' => $hasil->galat,
        ];
        if ($token !== null) {
            $responseArray['token'] = $token;
        }

        return response()->json($responseArray, 200);
    }

    /**
     * Ekstraksi PDF untuk Transaksi Cashless
     */
    public function ekstrakCashless(Request $request): JsonResponse
    {
        $this->authorizeAdminAccess();

        $validationError = $this->validateUpload($request);
        if ($validationError) {
            return $validationError;
        }

        $file = $request->file('file');
        $namaFilePdf = self::sanitizeFileName($file->getClientOriginalName());

        try {
            $text = $this->pdfReader->readAllText($file->getRealPath());
        } catch (Exception $e) {
            return response()->json(HasilEkstraksi::error($e->getMessage())->toArray(), 422);
        }

        $user = auth()->user();
        $hasil = $this->csParser->parse($text, $user);

        if (!$hasil->isSuccess()) {
            return response()->json($hasil->toArray(), 422);
        }

        // Peringatan nama file sudah pernah dipakai (BAGIAN B.3)
        if (Cashless::where('nama_file_pdf', $namaFilePdf)->exists()) {
            $hasil->addPeringatan("Nama file ini sudah pernah dipakai pada transaksi lain.");
        }

        $data = $hasil->data;
        $data['nama_file_pdf'] = $namaFilePdf;

        // BAGIAN C.1: Form Owner JANGAN memilih cabang otomatis (dibiarkan null)
        if ($user && $user->isOwner()) {
            $data['id_cab'] = null;
            $data['nama_cabang'] = null;
        }

        $token = null;
        // BAGIAN D.1: Admin menyimpan hasil di cache dengan token sekali pakai
        if ($user && $user->isAdmin()) {
            $token = Str::random(64);
            $ttlMinutes = (int) config('ekstraksi.token_ttl_menit', 30);
            Cache::put("ekstraksi_token_{$token}", [
                'token' => $token,
                'user_id' => $user->id_user,
                'id_cab' => $user->id_cab,
                'doc_type' => 'cashless',
                'data' => $data,
                'peringatan' => $hasil->peringatan,
                'nama_file_pdf' => $namaFilePdf,
                'agent_name' => $data['agent_name'] ?? null,
            ], now()->addMinutes($ttlMinutes));
        }

        $responseArray = [
            'data' => $data,
            'peringatan' => $hasil->peringatan,
            'galat' => $hasil->galat,
        ];
        if ($token !== null) {
            $responseArray['token'] = $token;
        }

        return response()->json($responseArray, 200);
    }

    /**
     * Memeriksa otorisasi khusus Admin.
     */
    protected function authorizeAdminAccess(): void
    {
        $user = auth()->user();
        if ($user && $user->isAdmin() && empty($user->id_cab)) {
            abort(403, 'Akun Anda belum terikat ke cabang. Hubungi Owner.');
        }
    }

    /**
     * Validasi file upload PDF.
     */
    protected function validateUpload(Request $request): ?JsonResponse
    {
        $maxKb = (int) config('ekstraksi.max_kb', 2048);

        if (!$request->hasFile('file')) {
            return response()->json(HasilEkstraksi::error("File PDF wajib diunggah.")->toArray(), 422);
        }

        $file = $request->file('file');
        if (!$file->isValid()) {
            return response()->json(HasilEkstraksi::error("File bukan PDF yang valid.")->toArray(), 422);
        }

        // Cek ukuran file
        $fileSizeKb = $file->getSize() / 1024;
        if ($fileSizeKb > $maxKb) {
            return response()->json(HasilEkstraksi::error("Ukuran file melebihi {$maxKb} KB.")->toArray(), 422);
        }

        // Cek ekstensi & MIME type
        $allowedMimes = config('ekstraksi.allowed_mime_types', ['application/pdf', 'application/x-pdf']);
        $clientMime = $file->getClientMimeType();
        $mime = $file->getMimeType();

        if (!in_array($mime, $allowedMimes) && !in_array($clientMime, $allowedMimes)) {
            return response()->json(HasilEkstraksi::error("File bukan PDF yang valid.")->toArray(), 422);
        }

        // Cek Magic Bytes "%PDF-"
        if (!$this->pdfReader->isValidPdfMagicBytes($file->getRealPath())) {
            return response()->json(HasilEkstraksi::error("File bukan PDF yang valid.")->toArray(), 422);
        }

        return null;
    }
}
