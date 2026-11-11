<?php

namespace App\Http\Controllers;

use App\Services\Ekstraksi\CashlessPdfParser;
use App\Services\Ekstraksi\HasilEkstraksi;
use App\Services\Ekstraksi\PackingListPdfParser;
use App\Services\Ekstraksi\PdfTextReader;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class EkstraksiPdfController extends Controller
{
    public function __construct(
        protected PdfTextReader $pdfReader,
        protected PackingListPdfParser $plParser,
        protected CashlessPdfParser $csParser
    ) {}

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

        return response()->json($hasil->toArray(), 200);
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

        return response()->json($hasil->toArray(), 200);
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
