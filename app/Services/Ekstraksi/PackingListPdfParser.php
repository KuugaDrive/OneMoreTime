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
        if (!str_contains($cleanText, 'PACKING LIST') || !preg_match('/Packing List\s*#/i', $cleanText)) {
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

        // 4. Ekstraksi User Name JNE
        $userNameJne = null;
        if (preg_match('/User Name\s*:\s*([A-Za-z0-9_-]+)/i', $cleanText, $m)) {
            $userNameJne = trim($m[1]);
        }

        // 5. Ekstraksi Ringkasan Finansial di Akhir Dokumen
        // Blok ringkasan muncul setelah bagian tabel / connote COD / international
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
            // e-Voucher default 0.0 jika tidak ditemukan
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

        // 6. Ekstraksi Baris Connote Tabel Utama Saja
        $tableSection = '';
        if (preg_match('/Freight ChargeSurcharge.*?\n(.*?)Connote Cancel/si', $cleanText, $m)) {
            $tableSection = $m[1];
        }

        $lines = explode("\n", $tableSection);
        $connotes = [];
        $sumFreight = 0.0;
        $sumComm = 0.0;
        $sumQty = 0;

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || preg_match('/^Total\s+/i', $line)) {
                continue;
            }

            // Pola baris tabel utama: nomor urut, nomor connote (10-20 digit), tanggal, services, dest, qty, weight, freight, ..., comm amount
            if (preg_match('/^(\d{1,3})\s*(\d{10,20})\s*(\d{2}-\d{2}-\d{4})\s*([A-Za-z0-9]+)\s+([A-Za-z0-9]+)\s+(\d+)\s+([\d.]+)\s+([\d,]+\.\d{2})/i', $line, $rm)) {
                $rowNo = (int) $rm[1];
                $cnoteNo = $rm[2];
                $qty = (int) $rm[6];
                $freight = NumberParser::parse($rm[8]);

                $comm = 0.0;
                if (preg_match('/22(?:\.00)?\s+([\d,]+\.\d{2})\s+([\d,]+\.\d{2})/i', $line, $cm)) {
                    $comm = NumberParser::parse($cm[1]);
                } elseif (preg_match('/([\d,]+\.\d{2})\s+([\d,]+\.\d{2})\s+\d+$/', $line, $cm)) {
                    $comm = NumberParser::parse($cm[1]);
                }

                $connotes[] = [
                    'row' => $rowNo,
                    'cnote' => $cnoteNo,
                    'qty' => $qty,
                    'freight' => $freight,
                    'comm' => $comm,
                ];

                $sumFreight += $freight;
                $sumComm += $comm;
                $sumQty += $qty;
            }
        }

        $sumFreight = round($sumFreight, 2);
        $sumComm = round($sumComm, 2);
        $jumlahPaket = count($connotes);

        // 7. Deteksi Bagian Connote Cancel / COD / e-Payment
        $cancelCodSection = '';
        if (preg_match('/Connote Cancel(.*?)(?:Cashier Collector Agent|Freight Charge Before VAT)/si', $cleanText, $m)) {
            $cancelCodSection = $m[1];
        }

        if (preg_match('/\b\d{10,20}\b/', $cancelCodSection)) {
            $peringatan[] = "Dokumen memuat connote Cancel/COD yang tidak dihitung.";
        }

        // 8. Pengecekan Silang (Cross-Checks)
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

        // b. SUM Freight Charge == Total
        if ($jumlahPaket > 0 && abs($sumFreight - $totalRaw) > 0.01) {
            $peringatan[] = sprintf(
                "Total Freight Charge connote (Rp %s) berbeda dengan Total ringkasan (Rp %s).",
                number_format($sumFreight, 2, ',', '.'),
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

        // d. Jumlah baris utama vs jumlah Qty
        if ($jumlahPaket > 0 && $jumlahPaket !== $sumQty) {
            $peringatan[] = "Jumlah baris connote ({$jumlahPaket}) berbeda dengan akumulasi Qty ({$sumQty}). Jumlah paket tetap menggunakan jumlah baris.";
        }

        // e. Cek apakah no_pl_jne sudah pernah diinput di database
        if ($noPlJne && PackingList::where('no_pl_jne', $noPlJne)->exists()) {
            $peringatan[] = "Nomor PL JNE ini sudah pernah diinput.";
        }

        // 9. Pencocokan Cabang (id_cab)
        $idCab = null;
        $namaCabang = null;

        if ($userNameJne) {
            $cabang = Cabang::where('user_name_jne', $userNameJne)->first();
            if ($cabang) {
                $idCab = $cabang->id_cab;
                $namaCabang = $cabang->nama_cabang;
            } else {
                $peringatan[] = "User Name {$userNameJne} belum terdaftar di Master Cabang. Pilih cabang secara manual.";
            }
        }

        // Aturan Cabang Khusus Admin:
        if ($currentUser && $currentUser->isAdmin()) {
            $adminCabang = $currentUser->cabang;
            if ($adminCabang) {
                if ($idCab && $idCab !== $adminCabang->id_cab) {
                    $peringatan[] = "Cabang pada PDF berbeda dengan cabang akun Anda; data akan disimpan ke cabang akun Anda.";
                }
                // Cabang dari PDF TIDAK PERNAH dipakai untuk menimpa cabang akun Admin
                $idCab = $adminCabang->id_cab;
                $namaCabang = $adminCabang->nama_cabang;
            }
        }

        $data = [
            'no_pl_jne' => $noPlJne,
            'kode_prefix' => $kodePrefix,
            'nomor_urut' => $nomorUrut,
            'tanggal_pl' => $tanggalPl,
            'id_cab' => $idCab,
            'nama_cabang' => $namaCabang,
            'user_name_jne' => $userNameJne,
            'total' => number_format($totalRaw, 2, ',', '.'),
            'discount_charge' => number_format($discChargeRaw, 2, ',', '.'),
            'e_voucher' => number_format($eVoucherRaw, 2, ',', '.'),
            'grand_total' => number_format($calculatedGrandTotal, 2, ',', '.'),
            'jumlah_paket' => $jumlahPaket,
            'pembanding' => [
                'grand_total_pdf' => $grandTotalRaw,
                'sum_freight_charge' => $sumFreight,
                'sum_commission_amount' => $sumComm,
                'sum_qty' => $sumQty,
            ],
        ];

        return HasilEkstraksi::success($data, $peringatan);
    }
}
