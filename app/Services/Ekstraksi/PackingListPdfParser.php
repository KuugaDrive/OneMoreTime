<?php

namespace App\Services\Ekstraksi;

use App\Models\Cabang;
use App\Models\PackingList;
use App\Models\User;
use App\Support\NumberParser;

class PackingListPdfParser
{
    protected array $monthMap = [
        'JAN' => '01', 'FEB' => '02', 'MAR' => '03', 'APR' => '04',
        'MAY' => '05', 'JUN' => '06', 'JUL' => '07', 'AUG' => '08',
        'SEP' => '09', 'OCT' => '10', 'NOV' => '11', 'DEC' => '12',
    ];

    /**
     * Mengekstrak data Packing List dari teks PDF.
     */
    public function parse(string $text, ?User $currentUser = null): HasilEkstraksi
    {
        $cleanText = str_replace(["\xc2\xa0", "\r"], [" ", ""], $text);

        // 1. Deteksi Dokumen
        if ((!str_contains($cleanText, 'PACKING LIST') && !str_contains($cleanText, 'BRANCH PACKING LIST'))
            || !preg_match('/Packing List\s*#/i', $cleanText)) {
            return HasilEkstraksi::error("Dokumen tidak dikenali sebagai Packing List JNE.");
        }

        $peringatan = [];
        $missingParts = [];

        // 2. Ekstraksi No. PL JNE
        $noPlJne = null;
        $kodePrefix = null;
        $nomorUrut = null;
        if (preg_match('/Packing List\s*#\s*:\s*(PL\/(\d{1,3})\/(\d{10}))/i', $cleanText, $m)) {
            $noPlJne = $m[1];
            $kodePrefix = $m[2];
            $nomorUrut = $m[3];
        } else {
            $missingParts[] = 'Nomor Packing List (No. PL JNE)';
        }

        // 3. Ekstraksi Tanggal
        $tanggalPl = null;
        if (preg_match('/Date\s*:\s*(\d{1,2})-([A-Za-z]{3})-(\d{4})/i', $cleanText, $m)) {
            $day = sprintf('%02d', (int) $m[1]);
            $monStr = strtoupper($m[2]);
            $month = $this->monthMap[$monStr] ?? '01';
            $year = $m[3];
            $tanggalPl = "{$day}-{$month}-{$year}";
        } else {
            $missingParts[] = 'Tanggal Packing List';
        }

        // 4. Ekstraksi Agent Name (BAGIAN B.2)
        $agentName = null;
        if (preg_match('/Agent Name\s*:\s*([^\n\r]+)/i', $cleanText, $m)) {
            $agentName = trim($m[1]);
            if ($agentName === '') {
                $agentName = null;
            }
        }

        // 5. Ekstraksi User Name JNE
        $userNameJne = null;
        if (preg_match('/User Name\s*:\s*([A-Za-z0-9_-]+)/i', $cleanText, $m)) {
            $userNameJne = trim($m[1]);
        }

        // 6. Ekstraksi Ringkasan Finansial di Akhir Dokumen
        $summarySection = $cleanText;
        if (preg_match('/(?:Freight Charge Before VAT|Connote International)(.*)$/si', $cleanText, $m)) {
            $summarySection = $m[1];
        }

        $totalRaw = null;
        $discChargeRaw = null;
        $eVoucherRaw = null;
        $grandTotalRaw = null;

        if (preg_match('/Total\s+([\d,]+\.\d{2})/i', $summarySection, $m)) {
            $totalRaw = NumberParser::parse($m[1]);
        } else {
            $missingParts[] = 'Total Penjualan';
        }

        if (preg_match('/Disc(?:\s*Charge)?\s+([\d,]+\.\d{2})/i', $summarySection, $m)) {
            $discChargeRaw = NumberParser::parse($m[1]);
        } else {
            $missingParts[] = 'Discount Charge';
        }

        if (preg_match('/e-Voucher\s+([\d,]+\.\d{2})/i', $summarySection, $m)) {
            $eVoucherRaw = NumberParser::parse($m[1]);
        } else {
            $eVoucherRaw = 0.0;
        }

        if (preg_match('/Grand\s*Total\s+([\d,]+\.\d{2})/i', $summarySection, $m)) {
            $grandTotalRaw = NumberParser::parse($m[1]);
        } else {
            $missingParts[] = 'Grand Total';
        }

        if (!empty($missingParts)) {
            return HasilEkstraksi::error("Bagian wajib dokumen tidak ditemukan: " . implode(', ', $missingParts) . ".");
        }

        // 7. Ekstraksi Baris Connote Tabel Utama Saja (Jangkar Kuat)
        // Batas awal: setelah No. Cnote No. Date / Freight Charge
        // Batas akhir: Connote Cancel / Connote COD / Cashier Collector Agent / Freight Charge Before VAT
        $tableSection = $cleanText;
        if (preg_match('/(?:No\.?\s+Cnote\s+No\.?|Freight\s*Charge\s*Surcharge).*?\n(.*)/si', $cleanText, $m)) {
            $tableSection = $m[1];
        }
        if (preg_match('/^(.*?)(?:Connote Cancel|Connote COD|Connote e-Payment|Cashier Collector Agent|Freight Charge Before VAT)/si', $tableSection, $m)) {
            $tableSection = $m[1];
        }

        $lines = explode("\n", $tableSection);
        $connotes = [];
        $sumFreight = 0.0;
        $sumLineTotal = 0.0;
        $sumComm = 0.0;
        $sumQty = 0;
        $rowNumbers = [];
        $seenCnoteNumbers = [];
        $duplicateCnotesInDoc = [];

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, 'Total') || str_starts_with($line, 'No.') || str_contains($line, 'Freight Charge') || str_contains($line, 'After VAT')) {
                continue;
            }

            // Setiap baris connote tabel utama WAJIB memiliki tanggal (dd-mm-yyyy)
            if (!preg_match('/^(.*?)\s*(\d{2}-\d{2}-\d{4})(.*)$/', $line, $dm)) {
                continue;
            }

            $prefix = trim($dm[1]);
            $cnoteDate = $dm[2];
            $rest = trim($dm[3]);

            // Ekstrak Nomor Urut Baris dan Nomor Connote dari $prefix
            $rowNo = null;
            $cnoteNo = null;

            if (preg_match('/^(\d+)\s+([A-Za-z0-9]+)$/', $prefix, $pm)) {
                // Ada spasi antara nomor urut dan nomor connote
                $rowNo = (int) $pm[1];
                $cnoteNo = $pm[2];
            } elseif (preg_match('/^(\d{1,3})(1[78]\d{10,18})$/', $prefix, $pm)) {
                // Menempel dengan pola connote JNE 17/18
                $rowNo = (int) $pm[1];
                $cnoteNo = $pm[2];
            } elseif (preg_match('/^(\d{1,3})([A-Za-z0-9]{10,25})$/', $prefix, $pm)) {
                // Menempel umum
                $rowNo = (int) $pm[1];
                $cnoteNo = $pm[2];
            }

            if (!$rowNo || !$cnoteNo) {
                continue;
            }

            // Ekstrak Services, Destination, Qty, Weight, dan komponen biaya dari $rest
            $service = null;
            $dest = null;
            $qty = 1;
            $weight = 1.0;
            $amountsPart = '';

            if (preg_match('/^([A-Za-z0-9]+)\s+([A-Za-z0-9]+)\s+(\d+)\s+([\d.]+)\s+(.*)$/', $rest, $rm)) {
                $service = $rm[1];
                $dest = $rm[2];
                $qty = (int) $rm[3];
                $weight = (float) $rm[4];
                $amountsPart = $rm[5];
            } elseif (preg_match('/^([A-Za-z0-9]+)\s+([A-Za-z0-9]+)\s+(\d)([\d]+\.[\d]{2})\s+(.*)$/', $rest, $rm)) {
                // Qty dan Weight menempel (misal: 129.80 -> Qty 1, Weight 29.80)
                $service = $rm[1];
                $dest = $rm[2];
                $qty = (int) $rm[3];
                $weight = (float) $rm[4];
                $amountsPart = $rm[5];
            }

            preg_match_all('/(?:[\d,]+\.\d{2})/', $amountsPart, $amtMatches);
            $amounts = $amtMatches[0] ?? [];

            $freight = isset($amounts[0]) ? NumberParser::parse($amounts[0]) : 0.0;
            $surcharge = isset($amounts[1]) ? NumberParser::parse($amounts[1]) : 0.0;
            $packing = isset($amounts[2]) ? NumberParser::parse($amounts[2]) : 0.0;
            $others = isset($amounts[3]) ? NumberParser::parse($amounts[3]) : 0.0;
            $insurance = isset($amounts[4]) ? NumberParser::parse($amounts[4]) : 0.0;
            $eVoucherLine = isset($amounts[5]) ? NumberParser::parse($amounts[5]) : 0.0;

            // Ekstrak Commission Amount:
            // Pada dokumen: [Comm %: 22.00 / 10.00] [Comm Amount] [Vat Rate] [Trailing Digit]
            $comm = 0.0;
            if (preg_match('/(?:22\.00|10\.00|\d{1,2}\.00)\s+([\d,]+\.\d{2})\s+[\d,]+\.\d{2}\s+\d+$/i', $amountsPart, $cm)) {
                $comm = NumberParser::parse($cm[1]);
            } elseif (isset($amounts[7])) {
                $comm = NumberParser::parse($amounts[7]);
            }

            // Total baris connote (termasuk komponen biaya lain & asuransi)
            $lineTotal = $freight + $surcharge + $packing + $others + $insurance - $eVoucherLine;

            // Cek connote duplikat di dalam dokumen PDF yang sama
            $cnoteKey = strtoupper($cnoteNo);
            if (isset($seenCnoteNumbers[$cnoteKey])) {
                $duplicateCnotesInDoc[] = $cnoteNo;
            } else {
                $seenCnoteNumbers[$cnoteKey] = true;
            }

            $rowNumbers[] = $rowNo;
            $connotes[] = [
                'row_no' => $rowNo,
                'cnote_no' => $cnoteNo,
                'date' => $cnoteDate,
                'service' => $service,
                'dest' => $dest,
                'qty' => $qty,
                'weight' => $weight,
                'freight' => $freight,
                'surcharge' => $surcharge,
                'packing' => $packing,
                'others' => $others,
                'insurance' => $insurance,
                'e_voucher' => $eVoucherLine,
                'line_total' => $lineTotal,
                'comm' => $comm,
            ];

            $sumFreight += $freight;
            $sumLineTotal += $lineTotal;
            $sumComm += $comm;
            $sumQty += $qty;
        }

        $sumFreight = round($sumFreight, 2);
        $sumLineTotal = round($sumLineTotal, 2);
        $sumComm = round($sumComm, 2);
        $jumlahPaket = count($connotes);

        // 8. Pengaman Validasi Urutan Baris (BAGIAN A.5.a)
        if ($jumlahPaket > 0) {
            $maxRow = max($rowNumbers);
            $expectedRange = range(1, $maxRow);
            $missingRows = array_diff($expectedRange, $rowNumbers);
            if (!empty($missingRows)) {
                $peringatan[] = "Terdapat celah nomor urut connote: nomor " . implode(', ', $missingRows) . " tidak ditemukan.";
            }
        }

        // Duplikat nomor connote internal dokumen
        if (!empty($duplicateCnotesInDoc)) {
            $peringatan[] = "Nomor connote duplikat di dalam dokumen: " . implode(', ', array_unique($duplicateCnotesInDoc)) . ".";
        }

        // 9. Deteksi Bagian Connote Cancel / COD / e-Payment
        $cancelCodSection = '';
        if (preg_match('/Connote Cancel(.*?)(?:Cashier Collector Agent|Freight Charge Before VAT)/si', $cleanText, $m)) {
            $cancelCodSection = $m[1];
        }

        if (preg_match('/\b\d{10,20}\b/', $cancelCodSection)) {
            $peringatan[] = "Dokumen memuat connote Cancel/COD yang tidak dihitung.";
        }

        // 10. Pengecekan Silang (Cross-Checks BAGIAN A.5.b)
        // a. Total - Disc Charge - e-Voucher == Grand Total
        $calculatedGrandTotal = $totalRaw - $discChargeRaw - $eVoucherRaw;
        if (abs($calculatedGrandTotal - $grandTotalRaw) > 0.01) {
            $peringatan[] = sprintf(
                "Perhitungan Grand Total ringkasan berbeda: Total (%s) - Disc Charge (%s) - e-Voucher (%s) = %s, tercetak %s.",
                number_format($totalRaw, 2, ',', '.'),
                number_format($discChargeRaw, 2, ',', '.'),
                number_format($eVoucherRaw, 2, ',', '.'),
                number_format($calculatedGrandTotal, 2, ',', '.'),
                number_format($grandTotalRaw, 2, ',', '.')
            );
        }

        // b. SUM Line Total connote == Total ringkasan
        if ($jumlahPaket > 0 && abs($sumLineTotal - $totalRaw) > 0.01) {
            $peringatan[] = sprintf(
                "Total biaya connote (Rp %s) berbeda dengan Total ringkasan (Rp %s).",
                number_format($sumLineTotal, 2, ',', '.'),
                number_format($totalRaw, 2, ',', '.')
            );
        }

        // c. SUM Commission Amount == Discount Charge
        if ($jumlahPaket > 0 && abs($sumComm - $discChargeRaw) > 0.01) {
            $peringatan[] = sprintf(
                "Total Commission Amount connote (Rp %s) berbeda dengan Discount Charge ringkasan (Rp %s).",
                number_format($sumComm, 2, ',', '.'),
                number_format($discChargeRaw, 2, ',', '.')
            );
        }

        // d. Peringatan Selisih Qty vs Jumlah Baris (BAGIAN A.6)
        if ($jumlahPaket > 0 && $jumlahPaket !== $sumQty) {
            $peringatan[] = "Jumlah Qty ({$sumQty}) berbeda dari jumlah baris ({$jumlahPaket}).";
        }

        // e. Cek apakah no_pl_jne sudah pernah diinput di database
        if ($noPlJne && PackingList::where('no_pl_jne', $noPlJne)->exists()) {
            $peringatan[] = "Nomor PL JNE ini sudah pernah diinput.";
        }

        // 11. Penanganan Cabang (BAGIAN C.1, C.4 & BAGIAN D.5.c)
        $idCab = null;
        $namaCabang = null;
        $cabangOwnerMilikLain = false;

        if ($userNameJne) {
            $cabang = Cabang::where('user_name_jne', $userNameJne)->first();
            if ($cabang) {
                $idCab = $cabang->id_cab;
                $namaCabang = $cabang->nama_cabang;
            } else {
                $peringatan[] = "User Name {$userNameJne} belum terdaftar di Master Cabang. Pilih cabang secara manual.";
            }
        }

        if ($currentUser) {
            if ($currentUser->isAdmin()) {
                $adminCabang = $currentUser->cabang;
                if ($adminCabang) {
                    if ($idCab && $idCab !== $adminCabang->id_cab) {
                        $cabangOwnerMilikLain = true;
                        $peringatan[] = "Cabang pada PDF berbeda dengan cabang akun Anda. User Name JNE ({$userNameJne}) terdaftar sebagai milik cabang lain ({$cabang->nama_cabang}).";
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

        $data = [
            'no_pl_jne' => $noPlJne,
            'kode_prefix' => $kodePrefix,
            'nomor_urut' => $nomorUrut,
            'tanggal_pl' => $tanggalPl,
            'agent_name' => $agentName,
            'id_cab' => $idCab,
            'nama_cabang' => $namaCabang,
            'user_name_jne' => $userNameJne,
            'total' => number_format($totalRaw, 2, ',', '.'),
            'discount_charge' => number_format($discChargeRaw, 2, ',', '.'),
            'e_voucher' => number_format($eVoucherRaw, 2, ',', '.'),
            'grand_total' => number_format($calculatedGrandTotal, 2, ',', '.'),
            'jumlah_paket' => $jumlahPaket,
            'has_other_branch_conflict' => $cabangOwnerMilikLain,
            'has_duplicate_in_doc' => !empty($duplicateCnotesInDoc),
            'connotes' => $connotes,
            'pembanding' => [
                'grand_total_pdf' => $grandTotalRaw,
                'sum_line_total' => $sumLineTotal,
                'sum_freight_charge' => $sumFreight,
                'sum_commission_amount' => $sumComm,
                'sum_qty' => $sumQty,
            ],
        ];

        return HasilEkstraksi::success($data, $peringatan);
    }
}
