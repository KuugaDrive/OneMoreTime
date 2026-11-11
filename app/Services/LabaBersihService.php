<?php

namespace App\Services;

use App\Models\PackingList;
use App\Models\Operasional;
use App\Models\Komisi;
use App\Models\Cabang;
use Illuminate\Support\Facades\DB;

class LabaBersihService
{
    /**
     * Helper expression SQL untuk mengambil Tahun dan Bulan sesuai database driver
     */
    protected static function getDateExpressions(string $column): array
    {
        if (DB::getDriverName() === 'sqlite') {
            return [
                "strftime('%Y', {$column})",
                "CAST(strftime('%m', {$column}) AS INTEGER)"
            ];
        }

        return [
            "YEAR({$column})",
            "MONTH({$column})"
        ];
    }

    /**
     * Nama bulan Indonesia
     */
    public static function getIndonesianMonth(int $month): string
    {
        $months = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
        ];
        return $months[$month] ?? '';
    }

    /**
     * Ambil konfigurasi saat ini
     */
    public static function getConfig(?string $overrideBasis = null, ?bool $overrideIncludeKomisi = null): array
    {
        $basis = $overrideBasis ?? config('laporan.laba_basis', 'discount_charge');
        $includeKomisi = $overrideIncludeKomisi ?? config('laporan.laba_include_komisi_bulanan', false);

        $plColumnLabel = ($basis === 'grand_total') ? 'Grand Total PL' : 'Pendapatan Komisi (Disc Charge)';

        $rumusText = ($basis === 'grand_total')
            ? 'Laba Bersih = Grand Total PL - Biaya Operasional'
            : 'Laba Bersih = Komisi PL (Disc Charge) - Biaya Operasional';

        if ($includeKomisi) {
            $rumusText .= ' + Komisi Bulanan';
        }

        return [
            'basis' => $basis,
            'include_komisi' => (bool) $includeKomisi,
            'pl_column_label' => $plColumnLabel,
            'rumus_keterangan' => $rumusText,
        ];
    }

    /**
     * Hitung rekap bulanan laba bersih untuk laporan
     */
    public function calculateMonthly(
        string $startDate,
        string $endDate,
        ?string $idCab = null,
        ?string $overrideBasis = null,
        ?bool $overrideIncludeKomisi = null
    ): array {
        $cfg = self::getConfig($overrideBasis, $overrideIncludeKomisi);
        $basis = $cfg['basis'];
        $includeKomisi = $cfg['include_komisi'];

        // 1. Agregasi Packing List
        [$yearPlSql, $monthPlSql] = self::getDateExpressions('tanggal_pl');

        $plQuery = PackingList::select(
            DB::raw("{$yearPlSql} as year"),
            DB::raw("{$monthPlSql} as month"),
            DB::raw('SUM(discount_charge) as total_disc_charge'),
            DB::raw('SUM(grand_total) as total_grand_total')
        )->betweenTanggal('tanggal_pl', $startDate, $endDate);

        if (!empty($idCab) && $idCab !== 'all') {
            $plQuery->where('id_cab', $idCab);
        }

        $plMonthly = $plQuery
            ->groupBy(DB::raw($yearPlSql), DB::raw($monthPlSql))
            ->get()
            ->keyBy(function ($item) {
                return sprintf('%04d-%02d', $item->year, $item->month);
            });

        // 2. Agregasi Operasional
        [$yearOpsSql, $monthOpsSql] = self::getDateExpressions('tanggal_trx_ops');

        $opsQuery = Operasional::select(
            DB::raw("{$yearOpsSql} as year"),
            DB::raw("{$monthOpsSql} as month"),
            DB::raw('SUM(nominal) as total_ops')
        )->betweenTanggal('tanggal_trx_ops', $startDate, $endDate);

        if (!empty($idCab) && $idCab !== 'all') {
            $opsQuery->where('id_cab', $idCab);
        }

        $opsMonthly = $opsQuery
            ->groupBy(DB::raw($yearOpsSql), DB::raw($monthOpsSql))
            ->get()
            ->keyBy(function ($item) {
                return sprintf('%04d-%02d', $item->year, $item->month);
            });

        // 3. Agregasi Komisi Bulanan (jika diikutsertakan)
        $komisiMonthly = collect();
        if ($includeKomisi) {
            [$yearTfSql, $monthTfSql] = self::getDateExpressions('tanggal_tf');

            $komisiQuery = Komisi::select(
                DB::raw("{$yearTfSql} as year"),
                DB::raw("{$monthTfSql} as month"),
                DB::raw('SUM(nominal) as total_komisi')
            )->betweenTanggal('tanggal_tf', $startDate, $endDate);

            if (!empty($idCab) && $idCab !== 'all') {
                $komisiQuery->where('id_cab', $idCab);
            }

            $komisiMonthly = $komisiQuery
                ->groupBy(DB::raw($yearTfSql), DB::raw($monthTfSql))
                ->get()
                ->keyBy(function ($item) {
                    return sprintf('%04d-%02d', $item->year, $item->month);
                });
        }

        // Gabungkan seluruh bulan unik yang ada
        $allMonths = $plMonthly->keys()
            ->merge($opsMonthly->keys())
            ->merge($komisiMonthly->keys())
            ->unique()
            ->sort()
            ->values();

        $rekaps = [];
        $sumPl = 0.0;
        $sumDisc = 0.0;
        $sumGt = 0.0;
        $sumOps = 0.0;
        $sumKomisi = 0.0;
        $sumLaba = 0.0;

        foreach ($allMonths as $ym) {
            [$year, $month] = explode('-', $ym);
            $discCharge = (float) ($plMonthly->get($ym)->total_disc_charge ?? 0);
            $grandTotal = (float) ($plMonthly->get($ym)->total_grand_total ?? 0);
            $opsVal = (float) ($opsMonthly->get($ym)->total_ops ?? 0);
            $komisiVal = (float) ($komisiMonthly->get($ym)->total_komisi ?? 0);

            // Tentukan pendapatan PL berdasarkan konfigurasi laba_basis
            $plRevenue = ($basis === 'grand_total') ? $grandTotal : $discCharge;

            // Grand Pendapatan: Komisi PL + (Transfer Komisi Bulanan bila diikutsertakan)
            $grandPendapatan = $plRevenue + ($includeKomisi ? $komisiVal : 0.0);

            // Hitung laba bersih: Grand Pendapatan - Operasional
            $labaBersih = $grandPendapatan - $opsVal;

            $rekaps[] = [
                'year' => (int) $year,
                'month' => (int) $month,
                'bulan_tahun' => self::getIndonesianMonth((int) $month) . ' ' . $year,
                'total_pl' => $plRevenue,
                'total_disc_charge' => $discCharge,
                'total_grand_total' => $grandTotal,
                'total_ops' => $opsVal,
                'total_komisi' => $komisiVal,
                'grand_pendapatan' => $grandPendapatan,
                'laba_bersih' => $labaBersih,
                'status' => $labaBersih >= 0 ? 'Surplus' : 'Defisit',
            ];

            $sumPl += $plRevenue;
            $sumDisc += $discCharge;
            $sumGt += $grandTotal;
            $sumOps += $opsVal;
            $sumKomisi += $komisiVal;
            $sumLaba += $labaBersih;
        }

        $sumGrandPendapatan = $sumPl + ($includeKomisi ? $sumKomisi : 0.0);

        return [
            'rekaps' => $rekaps,
            'totals' => [
                'total_pl' => $sumPl,
                'total_disc_charge' => $sumDisc,
                'total_grand_total' => $sumGt,
                'total_ops' => $sumOps,
                'total_komisi' => $sumKomisi,
                'grand_pendapatan' => $sumGrandPendapatan,
                'laba_bersih' => $sumLaba,
                'status' => $sumLaba >= 0 ? 'Surplus' : 'Defisit',
            ],
            'config' => $cfg,
        ];
    }

    /**
     * Hitung rekap bulanan pendapatan untuk Laporan Pendapatan
     */
    public function calculatePendapatanMonthly(
        string $startDate,
        string $endDate,
        ?string $idCab = null,
        ?string $overrideBasis = null,
        ?bool $overrideIncludeKomisi = null
    ): array {
        $cfg = self::getConfig($overrideBasis, $overrideIncludeKomisi);
        $basis = $cfg['basis'];
        $includeKomisi = $cfg['include_komisi'];

        // 1. Agregasi Packing List (tanggal_pl inklusif)
        [$yearPlSql, $monthPlSql] = self::getDateExpressions('tanggal_pl');

        $plQuery = PackingList::select(
            DB::raw("{$yearPlSql} as year"),
            DB::raw("{$monthPlSql} as month"),
            DB::raw('SUM(discount_charge) as total_disc_charge'),
            DB::raw('SUM(grand_total) as total_grand_total')
        )->betweenTanggal('tanggal_pl', $startDate, $endDate);

        if (!empty($idCab) && $idCab !== 'all') {
            $plQuery->where('id_cab', $idCab);
        }

        $plMonthly = $plQuery
            ->groupBy(DB::raw($yearPlSql), DB::raw($monthPlSql))
            ->get()
            ->keyBy(function ($item) {
                return sprintf('%04d-%02d', $item->year, $item->month);
            });

        // 2. Agregasi Komisi Bulanan (tanggal_tf inklusif)
        [$yearTfSql, $monthTfSql] = self::getDateExpressions('tanggal_tf');

        $komisiQuery = Komisi::select(
            DB::raw("{$yearTfSql} as year"),
            DB::raw("{$monthTfSql} as month"),
            DB::raw('SUM(nominal) as total_komisi')
        )->betweenTanggal('tanggal_tf', $startDate, $endDate);

        if (!empty($idCab) && $idCab !== 'all') {
            $komisiQuery->where('id_cab', $idCab);
        }

        $komisiMonthly = $komisiQuery
            ->groupBy(DB::raw($yearTfSql), DB::raw($monthTfSql))
            ->get()
            ->keyBy(function ($item) {
                return sprintf('%04d-%02d', $item->year, $item->month);
            });

        // Gabungkan seluruh bulan unik dari PL dan Komisi
        $allMonths = $plMonthly->keys()
            ->merge($komisiMonthly->keys())
            ->unique()
            ->sort()
            ->values();

        $rekaps = [];
        $sumPl = 0.0;
        $sumKomisi = 0.0;
        $sumGrand = 0.0;

        foreach ($allMonths as $ym) {
            [$year, $month] = explode('-', $ym);
            $discCharge = (float) ($plMonthly->get($ym)->total_disc_charge ?? 0);
            $grandTotal = (float) ($plMonthly->get($ym)->total_grand_total ?? 0);
            $komisiVal = (float) ($komisiMonthly->get($ym)->total_komisi ?? 0);

            $plRevenue = ($basis === 'grand_total') ? $grandTotal : $discCharge;
            $grandPendapatan = $plRevenue + ($includeKomisi ? $komisiVal : 0.0);

            $rekaps[] = [
                'year' => (int) $year,
                'month' => (int) $month,
                'bulan_tahun' => self::getIndonesianMonth((int) $month) . ' ' . $year,
                'komisi_pl' => $plRevenue,
                'total_disc_charge' => $discCharge,
                'total_grand_total' => $grandTotal,
                'transfer_komisi' => $komisiVal,
                'grand_pendapatan' => $grandPendapatan,
            ];

            $sumPl += $plRevenue;
            $sumKomisi += $komisiVal;
            $sumGrand += $grandPendapatan;
        }

        $rumusPendapatan = ($basis === 'grand_total')
            ? 'Grand Pendapatan = Grand Total PL'
            : 'Grand Pendapatan = Komisi PL (Discount Charge)';

        if ($includeKomisi) {
            $rumusPendapatan .= ' + Transfer Komisi Bulanan (Opsi Komisi Bulanan: AKTIF)';
        } else {
            $rumusPendapatan .= ' (Opsi Komisi Bulanan: NONAKTIF; Transfer Komisi Bulanan tidak menambah pendapatan)';
        }

        return [
            'rekaps' => $rekaps,
            'totals' => [
                'total_komisi_pl' => $sumPl,
                'total_transfer_komisi' => $sumKomisi,
                'total_grand_pendapatan' => $sumGrand,
            ],
            'config' => array_merge($cfg, [
                'rumus_pendapatan' => $rumusPendapatan,
            ]),
        ];
    }

    /**
     * Hitung total ringkasan untuk Dashboard
     */
    public function calculateDashboardSummary(?string $idCab = null): array
    {
        $cfg = self::getConfig();
        $basis = $cfg['basis'];
        $includeKomisi = $cfg['include_komisi'];

        $plQuery = PackingList::query();
        $opsQuery = Operasional::query();
        $komisiQuery = Komisi::query();

        if (!empty($idCab) && $idCab !== 'all') {
            $plQuery->where('id_cab', $idCab);
            $opsQuery->where('id_cab', $idCab);
            $komisiQuery->where('id_cab', $idCab);
        }

        $totalDiscCharge = (float) (clone $plQuery)->sum('discount_charge');
        $totalGrandTotal = (float) (clone $plQuery)->sum('grand_total');
        $totalOps = (float) (clone $opsQuery)->sum('nominal');
        $totalKomisi = (float) (clone $komisiQuery)->sum('nominal');

        $plRevenue = ($basis === 'grand_total') ? $totalGrandTotal : $totalDiscCharge;
        $grandPendapatan = $plRevenue + ($includeKomisi ? $totalKomisi : 0.0);
        $labaBersih = $grandPendapatan - $totalOps;

        return [
            'total_komisi_pl' => $totalDiscCharge,
            'total_grand_total_pl' => $totalGrandTotal,
            'total_operasional' => $totalOps,
            'total_komisi' => $totalKomisi,
            'grand_pendapatan' => $grandPendapatan,
            'laba_bersih' => $labaBersih,
            'total_paket' => (int) (clone $plQuery)->sum('jumlah_paket'),
            'total_trx_pl' => (clone $plQuery)->count(),
            'total_trx_ops' => (clone $opsQuery)->count(),
            'config' => $cfg,
        ];
    }

    /**
     * Hitung ringkasan per cabang untuk Dashboard
     */
    public function calculateRingkasanCabang(): array
    {
        $cfg = self::getConfig();
        $basis = $cfg['basis'];
        $includeKomisi = $cfg['include_komisi'];

        $cabangs = Cabang::orderBy('id_cab')->get();

        return $cabangs->map(function ($cab) use ($basis, $includeKomisi) {
            $discCharge = (float) PackingList::where('id_cab', $cab->id_cab)->sum('discount_charge');
            $grandTotal = (float) PackingList::where('id_cab', $cab->id_cab)->sum('grand_total');
            $opsSum = (float) Operasional::where('id_cab', $cab->id_cab)->sum('nominal');
            $komisiSum = (float) Komisi::where('id_cab', $cab->id_cab)->sum('nominal');

            $plRevenue = ($basis === 'grand_total') ? $grandTotal : $discCharge;
            $grandPendapatan = $plRevenue + ($includeKomisi ? $komisiSum : 0.0);
            $labaBersih = $grandPendapatan - $opsSum;

            return [
                'id_cab' => $cab->id_cab,
                'nama_cabang' => $cab->nama_cabang,
                'total_komisi_pl' => $discCharge,
                'total_grand_total_pl' => $grandTotal,
                'total_pl' => $plRevenue,
                'grand_pendapatan' => $grandPendapatan,
                'total_ops' => $opsSum,
                'laba_bersih' => $labaBersih,
            ];
        })->toArray();
    }
}   