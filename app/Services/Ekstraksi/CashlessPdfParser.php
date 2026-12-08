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

        // 5. Ekstraksi Tabel dan Pemecahan Record Berdasarkan Jangkar HO-<angka>-<angka>
        // Ambil bagian tabel teks (setelah header No. Merchant atau HO No.)
        $tableText = $cleanText;
        if (preg_match('/(?:No\.?\s*Merchant|HO\s*No\.).*?\n(.*)/si', $cleanText, $m)) {
            $tableText = $m[1];
        }

        // Potong baris total PDF di ujung akhir jika ada
        if (preg_match('/^(.*?)(?:[\d,]+\.\d{2}\s+[\d,]+\.\d{2}\s*)$/s', trim($tableText), $m)) {
            $tableText = $m[1];
        }

        // Sambungkan seluruh teks tabel dan normalisasi whitespace (menghilangkan pemisahan baris rapuh)
        $normalizedText = preg_replace('/\s+/', ' ', $tableText);
        $normalizedText = trim($normalizedText);

        // Cari seluruh jangkar HO-\d+-\d+
        if (!preg_match_all('/HO-\d+-\d+/', $normalizedText, $matches, PREG_OFFSET_CAPTURE) || empty($matches[0])) {
            return HasilEkstraksi::error("Tidak ada baris connote yang dapat dikenali pada dokumen Cashless.");
        }

        $numAnchors = count($matches[0]);
        $items = [];
        $unmatchedRows = [];
        $seenCnotesInPdf = [];
        $duplicateCnotesInDoc = [];
        $uniqueUserIds = [];
        $sumCnoteAmount = 0.0;
        $sumGoodsVal = 0.0;
        $rowNumbers = [];
        $expectedRow = 1;

        // Prefix awal: teks antara awal tabel dan jangkar HO pertama
        $currentPrefix = trim(substr($normalizedText, 0, $matches[0][0][1]));

        for ($i = 0; $i < $numAnchors; $i++) {
            $anchorOffset = $matches[0][$i][1];
            if ($i < $numAnchors - 1) {
                $nextAnchorOffset = $matches[0][$i + 1][1];
                $segment = trim(substr($normalizedText, $anchorOffset, $nextAnchorOffset - $anchorOffset));
            } else {
                $segment = trim(substr($normalizedText, $anchorOffset));
            }

            // Pisahkan nomor urut dari merchant pada $currentPrefix
            // Gunakan angka di awal sebagai nomor urut, toleran jika nomor urut dan merchant menempel (misal "1ANA")
            $rowNo = $expectedRow;
            $merchant = $currentPrefix;

            if (str_starts_with($currentPrefix, (string) $expectedRow)) {
                $rowNo = $expectedRow;
                $merchant = trim(substr($currentPrefix, strlen((string) $expectedRow)));
            } elseif (preg_match('/^(\d+)\s*(.*)$/', $currentPrefix, $pm)) {
                $rowNo = (int) $pm[1];
                $merchant = trim($pm[2]);
            }

            if ($merchant === '') {
                $merchant = '-';
            }

            // Parsing isi record pada $segment
            $parsed = $this->parseSegment($segment, $i === $numAnchors - 1);

            if ($parsed !== null) {
                $userId = $parsed['user_id'];
                $cnoteNo = $parsed['cnote_no'];
                $approved = $parsed['approved'];
                $cnoteAmount = $parsed['cnote_amount'];
                $destination = $parsed['destination'];
                $services = $parsed['services'];
                $goodsVal = $parsed['goods_val'];
                $nextPrefix = $parsed['next_prefix'];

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
                $currentPrefix = $nextPrefix;
                $expectedRow = $rowNo + 1;
            } else {
                $unmatchedRows[] = "{$currentPrefix} {$segment}";
                $peringatan[] = "Baris connote tidak cocok pola: \"{$currentPrefix} {$segment}\".";
                $currentPrefix = '';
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

    /**
     * Memparsing segmen record cashless (mulai dari jangkar HO-).
     */
    protected function parseSegment(string $segment, bool $isLast = false): ?array
    {
        $trimmed = trim($segment);
        if ($trimmed === '') {
            return null;
        }

        // TIER 1: Pola Utama Lengkap Berbasis Jangkar HO-
        // Mendukung:
        // - Cnote No dengan karakter huruf, angka, tanda hubung sebelum flag [YN]
        // - Cnote amount menempel ke Destination (e.g. "26,000.00SRG22216", "40,000.00CGK10404")
        // - Services dengan huruf, angka, garis bawah (e.g. "REG23", "JTR5_23")
        // - Tiga angka terakhir: Qty, Weight, Goods Val (format ##,###.##)
        // - Sisa teks setelah Goods Val sebagai next_prefix (untuk record berikutnya)
        $pattern1 = '/^(HO-\d+-\d+)\s+(\d{2}-\d{2}-\d{4}\s+\d{2}:\d{2}(?::\d{2})?)\s+([A-Za-z0-9_-]+)\s+([A-Za-z0-9_-]+)\s+([YN])\s*([\d,]+\.\d{2})\s*([A-Za-z0-9_-]+)\s+([A-Za-z0-9_-]+)\s+([\d.]+)\s+([\d.]+)\s+([\d,]+\.\d{2}|-)(?:\s+(.*))?$/i';

        if (preg_match($pattern1, $trimmed, $m)) {
            return [
                'ho_no' => $m[1],
                'created_at' => $m[2],
                'user_id' => $m[3],
                'cnote_no' => $m[4],
                'approved' => strtoupper($m[5]),
                'cnote_amount' => NumberParser::parse($m[6]),
                'destination' => $m[7],
                'services' => $m[8],
                'qty' => (int) $m[9],
                'weight' => (float) $m[10],
                'goods_val' => ($m[11] !== '-' && $m[11] !== '') ? NumberParser::parse($m[11]) : 0.0,
                'next_prefix' => isset($m[12]) ? trim($m[12]) : '',
            ];
        }

        // TIER 2: Fallback Toleran Berbasis Pemisahan Tail
        $patternAnchor = '/^(HO-\d+-\d+)\s+(\d{2}-\d{2}-\d{4}\s+\d{2}:\d{2}(?::\d{2})?)\s+([A-Za-z0-9_-]+)\s+([A-Za-z0-9_-]+)\s+([YN])\s*([\d,]+(?:\.\d{1,2})?)\s*(.*)$/i';

        if (preg_match($patternAnchor, $trimmed, $m)) {
            $hoNo = $m[1];
            $createdAt = $m[2];
            $userId = $m[3];
            $cnoteNo = $m[4];
            $approved = strtoupper($m[5]);
            $cnoteAmount = NumberParser::parse($m[6]);
            $tail = trim($m[7]);

            if (preg_match('/^([A-Za-z0-9_-]+)\s+([A-Za-z0-9_.\-\/]+)\s+([\d.]+)\s+([\d.]+)\s+([\d,]+(?:\.\d{1,2})?|-)(?:\s+(.*))?$/i', $tail, $tm)) {
                return [
                    'ho_no' => $hoNo,
                    'created_at' => $createdAt,
                    'user_id' => $userId,
                    'cnote_no' => $cnoteNo,
                    'approved' => $approved,
                    'cnote_amount' => $cnoteAmount,
                    'destination' => $tm[1],
                    'services' => $tm[2],
                    'qty' => (int) $tm[3],
                    'weight' => (float) $tm[4],
                    'goods_val' => ($tm[5] !== '-' && $tm[5] !== '') ? NumberParser::parse($tm[5]) : 0.0,
                    'next_prefix' => isset($tm[6]) ? trim($tm[6]) : '',
                ];
            }
        }

        return null;
    }

    /**
     * Memparsing satu baris rekam connote Cashless dengan toleransi tinggi.
     */
    public function parseRecordLine(string $rec, int $expectedRow): ?array
    {
        $trimmed = trim($rec);
        if ($trimmed === '') {
            return null;
        }

        $pattern1 = '/^(?:(\d+)\s*)?(.*?)\s*(HO-\d+-\d+)\s+(\d{2}-\d{2}-\d{4}\s+\d{2}:\d{2}(?::\d{2})?)\s+([A-Za-z0-9_-]+)\s+([A-Za-z0-9_-]+)\s+([YN])\s*([\d,]+(?:\.\d{1,2})?)\s*([A-Za-z0-9]{3,12})\s+([A-Za-z0-9_.\-\/]+)\s+([\d.]+)\s+([\d,.]+)\s+([\d,]+(?:\.\d{1,2})?|-)?$/i';

        if (preg_match($pattern1, $trimmed, $m)) {
            return [
                'row_no' => !empty($m[1]) ? (int) $m[1] : $expectedRow,
                'merchant' => trim($m[2]),
                'ho_no' => trim($m[3]),
                'created_at' => trim($m[4]),
                'user_id' => trim($m[5]),
                'cnote_no' => trim($m[6]),
                'approved' => strtoupper(trim($m[7])),
                'cnote_amount' => NumberParser::parse($m[8]),
                'destination' => trim($m[9]),
                'services' => trim($m[10]),
                'goods_val' => isset($m[13]) && $m[13] !== '' && $m[13] !== '-' ? NumberParser::parse($m[13]) : 0.0,
            ];
        }

        $patternAnchor = '/^(?:(\d+)\s*)?(.*?)\s*(HO-\d+-\d+)\s+(\d{2}-\d{2}-\d{4}\s+\d{2}:\d{2}(?::\d{2})?)\s+([A-Za-z0-9_-]+)\s+([A-Za-z0-9_-]+)\s+([YN])\s*([\d,]+(?:\.\d{1,2})?)\s*(.*)$/i';

        if (preg_match($patternAnchor, $trimmed, $m)) {
            $rowNo = !empty($m[1]) ? (int) $m[1] : $expectedRow;
            $merchant = trim($m[2]);
            $hoNo = trim($m[3]);
            $createdAt = trim($m[4]);
            $userId = trim($m[5]);
            $cnoteNo = trim($m[6]);
            $approved = strtoupper(trim($m[7]));
            $cnoteAmount = NumberParser::parse($m[8]);
            $tail = trim($m[9]);

            $tokens = preg_split('/\s+/', $tail);
            $destination = $tokens[0] ?? 'N/A';
            $services = $tokens[1] ?? 'N/A';
            $goodsVal = 0.0;
            if (count($tokens) >= 3) {
                $lastToken = end($tokens);
                if (preg_match('/^[\d,]+(?:\.\d{1,2})?$/', $lastToken)) {
                    $goodsVal = NumberParser::parse($lastToken);
                }
            }

            return [
                'row_no' => $rowNo,
                'merchant' => $merchant,
                'ho_no' => $hoNo,
                'created_at' => $createdAt,
                'user_id' => $userId,
                'cnote_no' => $cnoteNo,
                'approved' => $approved,
                'cnote_amount' => $cnoteAmount,
                'destination' => $destination,
                'services' => $services,
                'goods_val' => $goodsVal,
            ];
        }

        return null;
    }
}
