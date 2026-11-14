<?php

namespace App\Services\Ekstraksi;

use App\Models\Cabang;
use App\Models\CashlessItem;
use App\Models\User;
use App\Support\NumberParser;

class CashlessPdfParser
{
    protected array $monthMap = [
        'JAN' => '01', 'FEB' => '02', 'MAR' => '03', 'APR' => '04',
        'MAY' => '05', 'JUN' => '06', 'JUL' => '07', 'AUG' => '08',
        'SEP' => '09', 'OCT' => '10', 'NOV' => '11', 'DEC' => '12',
    ];

    /**
     * Mengekstrak data Transaksi Cashless dari teks PDF.
     */
    public function parse(string $text, ?User $currentUser = null): HasilEkstraksi
    {
        $cleanText = str_replace(["\xc2\xa0", "\r"], [" ", ""], $text);

        // 1. Deteksi Dokumen
        if (!str_contains($cleanText, 'Laporan Cashless')) {
            return HasilEkstraksi::error("Dokumen tidak dikenali sebagai Laporan Cashless JNE.");
        }

        $peringatan = [];

        // 2. Ekstraksi Periode / Tanggal
        $tanggalCashless = null;
        if (preg_match('/Periode\s*:\s*(\d{1,2})-([A-Za-z]{3})-(\d{4})\s*s\/d\s*(\d{1,2})-([A-Za-z]{3})-(\d{4})/i', $cleanText, $m)) {
            $d1 = sprintf('%02d', (int) $m[1]);
            $m1 = $this->monthMap[strtoupper($m[2])] ?? '01';
            $y1 = $m[3];
            $tanggalAwal = "{$d1}-{$m1}-{$y1}";

            $d2 = sprintf('%02d', (int) $m[4]);
            $m2 = $this->monthMap[strtoupper($m[5])] ?? '01';
            $y2 = $m[6];
            $tanggalAkhir = "{$d2}-{$m2}-{$y2}";

            $tanggalCashless = $tanggalAwal;

            if ($tanggalAwal !== $tanggalAkhir) {
                $peringatan[] = "Periode lebih dari satu hari; tanggal diisi dengan tanggal awal.";
            }
        } elseif (preg_match('/Periode\s*:\s*(\d{1,2})-([A-Za-z]{3})-(\d{4})/i', $cleanText, $m)) {
            $d1 = sprintf('%02d', (int) $m[1]);
            $m1 = $this->monthMap[strtoupper($m[2])] ?? '01';
            $y1 = $m[3];
            $tanggalCashless = "{$d1}-{$m1}-{$y1}";
        } else {
            $tanggalCashless = date('d-m-Y');
            $peringatan[] = "Periode tanggal tidak ditemukan pada dokumen; menggunakan tanggal hari ini.";
        }

        // 3. Ekstraksi Agent Name dari Cust ID (BAGIAN B.2)
        // Format: "Cust ID : <angka> - <nama>"
        $agentName = null;
        if (preg_match('/Cust ID\s*:\s*\d+\s*-\s*([^\n\r]+)/i', $cleanText, $m)) {
            $agentName = trim($m[1]);
            if ($agentName === '') {
                $agentName = null;
            }
        }

        // 4. Deteksi Baris Total yang Dicetak di PDF
        $totalCnotePdf = null;
        $totalGoodsPdf = null;
        if (preg_match('/([\d,]+\.\d{2})\s+([\d,]+\.\d{2})\s*$/m', $cleanText, $m)) {
            $totalCnotePdf = NumberParser::parse($m[1]);
            $totalGoodsPdf = NumberParser::parse($m[2]);
        }

        // 5. Ekstraksi Baris Connote dengan Penanganan Baris Terpecah (Multi-line Unwrap)
        $lines = explode("\n", $cleanText);
        $records = [];
        $currentBuffer = '';
        $inTable = false;

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '') {
                continue;
            }

            if (str_contains($trimmed, 'No. Merchant')) {
                $inTable = true;
                continue;
            }

            if (!$inTable) {
                continue;
            }

            if (preg_match('/^[\d,]+\.\d{2}\s+[\d,]+\.\d{2}$/', $trimmed)) {
                if ($currentBuffer !== '') {
                    $records[] = $currentBuffer;
                    $currentBuffer = '';
                }
                continue;
            }

            if (str_contains($trimmed, 'HO-')) {
                if ($currentBuffer !== '') {
                    $currentBuffer .= ' ' . $trimmed;
                } else {
                    $currentBuffer = $trimmed;
                }
                $records[] = $currentBuffer;
                $currentBuffer = '';
            } else {
                if ($currentBuffer !== '') {
                    $currentBuffer .= ' ' . $trimmed;
                } else {
                    $currentBuffer = $trimmed;
                }
            }
        }

        if ($currentBuffer !== '') {
            $records[] = $currentBuffer;
        }

        $items = [];
        $unmatchedRows = [];
        $seenCnotesInPdf = [];
        $duplicateCnotesInDoc = [];
        $uniqueUserIds = [];
        $sumCnoteAmount = 0.0;
        $sumGoodsVal = 0.0;
        $rowNumbers = [];
        $expectedRow = 1;

        foreach ($records as $rec) {
            $pattern = '/^(?:(\d+)\s*)?(.*?)\s*(HO-\d+-\d+)\s+(\d{2}-\d{2}-\d{4}\s+\d{2}:\d{2})\s+([A-Za-z0-9_-]+)\s+([A-Za-z0-9]+)\s+([YN])\s*([\d,]+\.\d{2})\s*([A-Za-z0-9]{5,10})\s+([A-Za-z0-9]+)\s+(\d+)\s+([\d.]+)\s+([\d,]+\.\d{2})$/i';

            if (preg_match($pattern, $rec, $rm)) {
                $rowNo = !empty($rm[1]) ? (int) $rm[1] : $expectedRow;
                $merchant = trim($rm[2]);
                $hoNo = trim($rm[3]);
                $createdAt = trim($rm[4]);
                $userId = trim($rm[5]);
                $cnoteNo = trim($rm[6]);
                $approved = strtoupper(trim($rm[7]));
                $cnoteAmount = NumberParser::parse($rm[8]);
                $destination = trim($rm[9]);
                $services = trim($rm[10]);
                $goodsVal = NumberParser::parse($rm[13]);

                $isDuplicate = false;
                $duplicateReason = null;

                // Cek duplikasi di dalam file PDF yang sama
                $cnoteKey = strtoupper($cnoteNo);
                if (isset($seenCnotesInPdf[$cnoteKey])) {
                    $isDuplicate = true;
                    $duplicateReason = "Kembar di dalam dokumen PDF";
                    $duplicateCnotesInDoc[] = $cnoteNo;
                    $peringatan[] = "Terdapat Cnote No. {$cnoteNo} yang kembar di dalam dokumen PDF.";
                } else {
                    $seenCnotesInPdf[$cnoteKey] = true;
                }

                // Cek duplikasi di database
                if (CashlessItem::where('cnote_no', $cnoteNo)->exists()) {
                    $isDuplicate = true;
                    $duplicateReason = "Cnote No. sudah pernah diinput sebelumnya";
                    $peringatan[] = "Cnote No. {$cnoteNo} sudah pernah diinput sebelumnya.";
                }

                $rowNumbers[] = $rowNo;
                $items[] = [
                    'merchant' => $merchant,
                    'user_id_jne' => $userId,
                    'cnote_no' => $cnoteNo,
                    'approved' => $approved,
                    'cnote_amount' => number_format($cnoteAmount, 2, ',', '.'),
                    'cnote_amount_raw' => $cnoteAmount,
                    'destination' => $destination,
                    'services' => $services,
                    'goods_val' => number_format($goodsVal, 2, ',', '.'),
                    'goods_val_raw' => $goodsVal,
                    'is_duplicate' => $isDuplicate,
                    'duplicate_reason' => $duplicateReason,
                ];

                $sumCnoteAmount += $cnoteAmount;
                $sumGoodsVal += $goodsVal;
                $uniqueUserIds[$userId] = true;
                $expectedRow++;
            } elseif (str_contains($rec, 'HO-')) {
                $unmatchedRows[] = $rec;
                $peringatan[] = "Baris connote tidak cocok pola: \"{$rec}\".";
            }
        }

        $sumCnoteAmount = round($sumCnoteAmount, 2);
        $sumGoodsVal = round($sumGoodsVal, 2);

        if (empty($items)) {
            return HasilEkstraksi::error("Tidak ada baris connote yang dapat dikenali pada dokumen Cashless.");
        }

        // 6. Validasi Pengaman Urutan Baris (BAGIAN A.5.a)
        if (!empty($rowNumbers)) {
            $maxRow = max($rowNumbers);
            $expectedRange = range(1, $maxRow);
            $missingRows = array_diff($expectedRange, $rowNumbers);
            if (!empty($missingRows)) {
                $peringatan[] = "Terdapat celah nomor urut connote: nomor " . implode(', ', $missingRows) . " tidak ditemukan.";
            }
        }

        // 7. Validasi User Id & Pencocokan Cabang (BAGIAN C.1 & BAGIAN D.5.c)
        $userIdList = array_keys($uniqueUserIds);
        if (count($userIdList) > 1) {
            $peringatan[] = "User Id berbeda-beda di dalam satu dokumen (" . implode(', ', $userIdList) . ").";
        }

        $primaryUserId = $userIdList[0] ?? null;
        $idCab = null;
        $namaCabang = null;
        $cabangOwnerMilikLain = false;

        if ($primaryUserId) {
            $cabang = Cabang::where('user_name_jne', $primaryUserId)->first();
            if ($cabang) {
                $idCab = $cabang->id_cab;
                $namaCabang = $cabang->nama_cabang;
            } else {
                $peringatan[] = "User Name {$primaryUserId} belum terdaftar di Master Cabang. Pilih cabang secara manual.";
            }
        }

        if ($currentUser) {
            if ($currentUser->isAdmin()) {
                $adminCabang = $currentUser->cabang;
                if ($adminCabang) {
                    if ($idCab && $idCab !== $adminCabang->id_cab) {
                        $cabangOwnerMilikLain = true;
                        $peringatan[] = "Cabang pada PDF berbeda dengan cabang akun Anda. User Name JNE ({$primaryUserId}) terdaftar sebagai milik cabang lain ({$cabang->nama_cabang}).";
                    }
                    $idCab = $adminCabang->id_cab;
                    $namaCabang = $adminCabang->nama_cabang;
                }
            } elseif ($currentUser->isOwner()) {
                // BAGIAN C.1: Pada form Owner JANGAN memilih cabang otomatis
                $idCab = null;
                $namaCabang = null;
            }
        }

        // 8. Pengecekan Silang Total dengan Baris Total PDF (BAGIAN A.5.b)
        if ($totalCnotePdf !== null && abs($sumCnoteAmount - $totalCnotePdf) > 0.01) {
            $peringatan[] = sprintf(
                "Total Cnote Amount hasil akumulasi (Rp %s) berbeda dengan total tercetak pada PDF (Rp %s).",
                number_format($sumCnoteAmount, 2, ',', '.'),
                number_format($totalCnotePdf, 2, ',', '.')
            );
        }

        if ($totalGoodsPdf !== null && abs($sumGoodsVal - $totalGoodsPdf) > 0.01) {
            $peringatan[] = sprintf(
                "Total Goods Val hasil akumulasi (Rp %s) berbeda dengan total tercetak pada PDF (Rp %s).",
                number_format($sumGoodsVal, 2, ',', '.'),
                number_format($totalGoodsPdf, 2, ',', '.')
            );
        }

        $data = [
            'tanggal_cashless' => $tanggalCashless,
            'agent_name' => $agentName,
            'id_cab' => $idCab,
            'nama_cabang' => $namaCabang,
            'user_id_jne' => $primaryUserId,
            'has_other_branch_conflict' => $cabangOwnerMilikLain,
            'has_duplicate_in_doc' => !empty($duplicateCnotesInDoc),
            'items' => $items,
            'ringkasan' => [
                'jumlah_connote' => count($items),
                'total_cnote_amount' => number_format($sumCnoteAmount, 2, ',', '.'),
                'total_goods_val' => number_format($sumGoodsVal, 2, ',', '.'),
                'total_cnote_amount_raw' => $sumCnoteAmount,
                'total_goods_val_raw' => $sumGoodsVal,
                'total_cnote_pdf' => $totalCnotePdf,
                'total_goods_pdf' => $totalGoodsPdf,
            ],
        ];

        return HasilEkstraksi::success($data, $peringatan);
    }
}
