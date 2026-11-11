<?php

namespace App\Services\Ekstraksi;

use Exception;
use Smalot\PdfParser\Parser;

class PdfTextReader
{
    protected Parser $parser;

    public function __construct(?Parser $parser = null)
    {
        $this->parser = $parser ?? new Parser();
    }

    /**
     * Memeriksa apakah file memiliki magic bytes '%PDF-' pada awal header file.
     */
    public function isValidPdfMagicBytes(string $filePath): bool
    {
        if (!file_exists($filePath) || !is_readable($filePath)) {
            return false;
        }

        $handle = fopen($filePath, 'rb');
        if (!$handle) {
            return false;
        }

        $header = fread($handle, 5);
        fclose($handle);

        return $header === '%PDF-';
    }

    /**
     * Membaca teks dari file PDF per halaman.
     *
     * @param string $filePath
     * @return array<int, string> Daftar teks per halaman (indeks 0 = halaman 1)
     * @throws Exception
     */
    public function readPages(string $filePath): array
    {
        if (!$this->isValidPdfMagicBytes($filePath)) {
            throw new Exception("File bukan PDF yang valid.");
        }

        try {
            $pdf = $this->parser->parseFile($filePath);
        } catch (Exception $e) {
            $msg = strtolower($e->getMessage());
            if (str_contains($msg, 'secured') || str_contains($msg, 'encrypt') || str_contains($msg, 'password')) {
                throw new Exception("PDF terkunci dan tidak dapat dibaca.");
            }
            throw new Exception("File bukan PDF yang valid.");
        }

        $pages = $pdf->getPages();
        $pagesText = [];

        foreach ($pages as $page) {
            $pagesText[] = $page->getText();
        }

        return $pagesText;
    }

    /**
     * Membaca seluruh teks dari file PDF yang digabungkan.
     *
     * @param string $filePath
     * @return string
     * @throws Exception
     */
    public function readAllText(string $filePath): string
    {
        $pages = $this->readPages($filePath);
        $fullText = implode("\n", $pages);

        if (trim($fullText) === '') {
            throw new Exception("PDF tidak berisi teks. Gunakan PDF asli dari sistem JNE, bukan hasil scan atau foto.");
        }

        return $fullText;
    }
}
