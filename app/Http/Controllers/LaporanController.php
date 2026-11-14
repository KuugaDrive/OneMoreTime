<?php

namespace App\Http\Controllers;

use App\Models\PackingList;
use App\Models\Operasional;
use App\Models\Komisi;
use App\Models\Cashless;
use App\Models\Cabang;
use App\Services\LabaBersihService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LaporanController extends Controller
{
    /**
     * Helper expression SQL untuk mengambil Tahun dan Bulan sesuai database driver
     */
    protected function getDateExpressions(string $column): array
    {
        $driver = DB::getDriverName();

        if ($driver === 'sqlite') {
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

    protected function getIndonesianMonth(int $month): string
    {
        $months = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
        ];
        return $months[$month] ?? '';
    }

    protected function parseFilterDates(Request $request): array
    {
        $rawStart = $request->input('tanggal_awal') ?? $request->input('filterTanggalAwal');
        $rawEnd = $request->input('tanggal_akhir') ?? $request->input('filterTanggalAkhir');

        try {
            $start = $rawStart ? Carbon::createFromFormat('d-m-Y', trim($rawStart))->format('Y-m-d') : '2025-01-01';
        } catch (\Exception $e) {
            $start = $rawStart ? Carbon::parse($rawStart)->format('Y-m-d') : '2025-01-01';
        }

        try {
            $end = $rawEnd ? Carbon::createFromFormat('d-m-Y', trim($rawEnd))->format('Y-m-d') : Carbon::now()->format('Y-m-d');
        } catch (\Exception $e) {
            $end = $rawEnd ? Carbon::parse($rawEnd)->format('Y-m-d') : Carbon::now()->format('Y-m-d');
        }

        // Validasi filter tanggal_akhir >= tanggal_awal
        if ($end < $start) {
            throw ValidationException::withMessages([
                'tanggal_akhir' => ['Tanggal akhir harus lebih besar atau sama dengan tanggal awal.'],
            ]);
        }

        return [$start, $end];
    }

    protected function getCabangContext(?string $idCab): array
    {
        $cabangs = Cabang::orderBy('id_cab')->get();
        $selectedCabang = $idCab ?: 'all';
        $namaCabangKop = 'Semua Cabang';

        if ($selectedCabang !== 'all' && !empty($selectedCabang)) {
            $c = $cabangs->firstWhere('id_cab', $selectedCabang);
            if ($c) {
                $namaCabangKop = $c->nama_cabang . " ({$c->id_cab})";
            }
        }

        return [$cabangs, $selectedCabang, $namaCabangKop];
    }

    // ==========================================
    // 1. LAPORAN PACKING LIST
    // ==========================================
    protected function getPackingListData(string $start, string $end, ?string $idCab = null): array
    {
        $query = PackingList::with('cabang')->betweenTanggal('tanggal_pl', $start, $end);
        if (!empty($idCab) && $idCab !== 'all') {
            $query->where('id_cab', $idCab);
        }

        $details = $query
            ->orderBy('tanggal_pl', 'desc')
            ->orderBy('kode_trx_pl', 'desc')
            ->get()
            ->map(function ($item) {
                return [
                    'kode_trx_pl' => $item->kode_trx_pl,
                    'no_pl_jne' => $item->no_pl_jne,
                    'id_cab' => $item->id_cab,
                    'nama_cabang' => $item->cabang ? $item->cabang->nama_cabang : '-',
                    'tanggal_pl' => Carbon::parse($item->tanggal_pl)->format('d-m-Y'),
                    'total' => (float) $item->total,
                    'discount_charge' => (float) $item->discount_charge,
                    'e_voucher' => (float) $item->e_voucher,
                    'grand_total' => (float) $item->grand_total,
                    'jumlah_paket' => $item->jumlah_paket,
                    'nama_file_pdf' => $item->nama_file_pdf,
                    'ket_trx_pl' => $item->ket_trx_pl,
                ];
            })
            ->toArray();

        [$yearSql, $monthSql] = $this->getDateExpressions('tanggal_pl');

        $rekapQuery = PackingList::select(
                DB::raw("{$yearSql} as year"),
                DB::raw("{$monthSql} as month"),
                DB::raw('SUM(total) as total_bruto'),
                DB::raw('SUM(discount_charge) as total_discount_charge'),
                DB::raw('SUM(e_voucher) as total_e_voucher'),
                DB::raw('SUM(grand_total) as total_grand_total'),
                DB::raw('SUM(jumlah_paket) as total_paket'),
                DB::raw('COUNT(*) as jumlah_trx')
            )
            ->betweenTanggal('tanggal_pl', $start, $end);

        if (!empty($idCab) && $idCab !== 'all') {
            $rekapQuery->where('id_cab', $idCab);
        }

        $rekapsRaw = $rekapQuery
            ->groupBy(DB::raw($yearSql), DB::raw($monthSql))
            ->orderBy(DB::raw($yearSql), 'asc')
            ->orderBy(DB::raw($monthSql), 'asc')
            ->get();

        $rekaps = $rekapsRaw->map(function ($r) {
            return [
                'bulan_tahun' => $this->getIndonesianMonth((int)$r->month) . ' ' . $r->year,
                'total_bruto' => (float) $r->total_bruto,
                'total_discount_charge' => (float) $r->total_discount_charge,
                'total_e_voucher' => (float) $r->total_e_voucher,
                'total_grand_total' => (float) $r->total_grand_total,
                'total_paket' => (int) $r->total_paket,
                'jumlah_trx' => (int) $r->jumlah_trx,
            ];
        })->toArray();

        return [$details, $rekaps];
    }

    public function packingList(Request $request)
    {
        [$start, $end] = $this->parseFilterDates($request);
        [$cabangs, $selectedCabang, $namaCabangKop] = $this->getCabangContext($request->id_cab);
        [$details, $rekaps] = $this->getPackingListData($start, $end, $selectedCabang);

        $startDate = Carbon::parse($start)->format('d-m-Y');
        $endDate = Carbon::parse($end)->format('d-m-Y');

        return view('laporan.packing-list', compact(
            'details', 'rekaps', 'start', 'end', 'startDate', 'endDate',
            'cabangs', 'selectedCabang', 'namaCabangKop'
        ));
    }

    public function packingListPdf(Request $request)
    {
        [$start, $end] = $this->parseFilterDates($request);
        [$cabangs, $selectedCabang, $namaCabangKop] = $this->getCabangContext($request->id_cab);
        [$details, $rekaps] = $this->getPackingListData($start, $end, $selectedCabang);

        $startDate = Carbon::parse($start)->format('d-m-Y');
        $endDate = Carbon::parse($end)->format('d-m-Y');

        $pdf = Pdf::loadView('laporan.pdf.packing-list', compact(
            'details', 'rekaps', 'startDate', 'endDate', 'namaCabangKop'
        ))->setPaper('a4', 'landscape');

        $filename = "Laporan_Packing_List_{$startDate}_sd_{$endDate}.pdf";
        return $pdf->download($filename);
    }

    // ==========================================
    // 2. LAPORAN OPERASIONAL
    // ==========================================
    protected function getOperasionalData(string $start, string $end, ?string $idCab = null): array
    {
        $query = Operasional::with(['bebanOps', 'cabang'])->betweenTanggal('tanggal_trx_ops', $start, $end);
        if (!empty($idCab) && $idCab !== 'all') {
            $query->where('id_cab', $idCab);
        }

        $details = $query
            ->orderBy('tanggal_trx_ops', 'desc')
            ->orderBy('kode_trx_ops', 'desc')
            ->get()
            ->map(function ($item) {
                return [
                    'kode_trx_ops' => $item->kode_trx_ops,
                    'id_cab' => $item->id_cab,
                    'nama_cabang' => $item->cabang ? $item->cabang->nama_cabang : '-',
                    'tanggal_trx_ops' => Carbon::parse($item->tanggal_trx_ops)->format('d-m-Y'),
                    'beban_ops' => $item->bebanOps ? $item->bebanOps->beban_ops : '-',
                    'nominal' => (float) $item->nominal,
                    'ket_trx_ops' => $item->ket_trx_ops,
                ];
            })
            ->toArray();

        [$yearSql, $monthSql] = $this->getDateExpressions('tanggal_trx_ops');

        $rekapQuery = Operasional::select(
                DB::raw("{$yearSql} as year"),
                DB::raw("{$monthSql} as month"),
                DB::raw('SUM(nominal) as total_nominal'),
                DB::raw('COUNT(*) as jumlah_trx')
            )
            ->betweenTanggal('tanggal_trx_ops', $start, $end);

        if (!empty($idCab) && $idCab !== 'all') {
            $rekapQuery->where('id_cab', $idCab);
        }

        $rekapsRaw = $rekapQuery
            ->groupBy(DB::raw($yearSql), DB::raw($monthSql))
            ->orderBy(DB::raw($yearSql), 'asc')
            ->orderBy(DB::raw($monthSql), 'asc')
            ->get();

        $rekaps = $rekapsRaw->map(function ($r) {
            return [
                'bulan_tahun' => $this->getIndonesianMonth((int)$r->month) . ' ' . $r->year,
                'total_nominal' => (float) $r->total_nominal,
                'jumlah_trx' => (int) $r->jumlah_trx,
            ];
        })->toArray();

        return [$details, $rekaps];
    }

    public function operasional(Request $request)
    {
        [$start, $end] = $this->parseFilterDates($request);
        [$cabangs, $selectedCabang, $namaCabangKop] = $this->getCabangContext($request->id_cab);
        [$details, $rekaps] = $this->getOperasionalData($start, $end, $selectedCabang);

        $startDate = Carbon::parse($start)->format('d-m-Y');
        $endDate = Carbon::parse($end)->format('d-m-Y');

        return view('laporan.operasional', compact(
            'details', 'rekaps', 'start', 'end', 'startDate', 'endDate',
            'cabangs', 'selectedCabang', 'namaCabangKop'
        ));
    }

    public function operasionalPdf(Request $request)
    {
        [$start, $end] = $this->parseFilterDates($request);
        [$cabangs, $selectedCabang, $namaCabangKop] = $this->getCabangContext($request->id_cab);
        [$details, $rekaps] = $this->getOperasionalData($start, $end, $selectedCabang);

        $startDate = Carbon::parse($start)->format('d-m-Y');
        $endDate = Carbon::parse($end)->format('d-m-Y');

        $pdf = Pdf::loadView('laporan.pdf.operasional', compact(
            'details', 'rekaps', 'startDate', 'endDate', 'namaCabangKop'
        ))->setPaper('a4', 'landscape');

        $filename = "Laporan_Operasional_{$startDate}_sd_{$endDate}.pdf";
        return $pdf->download($filename);
    }

    // ==========================================
    // 3. LAPORAN LABA BERSIH
    // ==========================================
    public function labaBersih(Request $request)
    {
        [$start, $end] = $this->parseFilterDates($request);
        [$cabangs, $selectedCabang, $namaCabangKop] = $this->getCabangContext($request->id_cab);

        $service = new LabaBersihService();
        $labaResult = $service->calculateMonthly($start, $end, $selectedCabang);
        $rekaps = $labaResult['rekaps'];
        $totals = $labaResult['totals'];
        $cfg = $labaResult['config'];

        $startDate = Carbon::parse($start)->format('d-m-Y');
        $endDate = Carbon::parse($end)->format('d-m-Y');

        return view('laporan.laba-bersih', compact(
            'rekaps', 'totals', 'cfg', 'start', 'end', 'startDate', 'endDate',
            'cabangs', 'selectedCabang', 'namaCabangKop'
        ));
    }

    public function labaBersihPdf(Request $request)
    {
        [$start, $end] = $this->parseFilterDates($request);
        [$cabangs, $selectedCabang, $namaCabangKop] = $this->getCabangContext($request->id_cab);

        $service = new LabaBersihService();
        $labaResult = $service->calculateMonthly($start, $end, $selectedCabang);
        $rekaps = $labaResult['rekaps'];
        $totals = $labaResult['totals'];
        $cfg = $labaResult['config'];

        $startDate = Carbon::parse($start)->format('d-m-Y');
        $endDate = Carbon::parse($end)->format('d-m-Y');

        $pdf = Pdf::loadView('laporan.pdf.laba-bersih', compact(
            'rekaps', 'totals', 'cfg', 'startDate', 'endDate', 'namaCabangKop'
        ))->setPaper('a4', 'landscape');

        $filename = "Laporan_Laba_Bersih_{$startDate}_sd_{$endDate}.pdf";
        return $pdf->download($filename);
    }

    // ==========================================
    // 4. LAPORAN KOMISI BULANAN
    // ==========================================
    protected function getKomisiData(string $start, string $end, ?string $idCab = null): array
    {
        $query = Komisi::with('cabang')->betweenTanggal('tanggal_tf', $start, $end);
        if (!empty($idCab) && $idCab !== 'all') {
            $query->where('id_cab', $idCab);
        }

        $details = $query
            ->orderBy('tanggal_tf', 'desc')
            ->orderBy('kode_trx_cl', 'desc')
            ->get()
            ->map(function ($item) {
                return [
                    'kode_trx_cl' => $item->kode_trx_cl,
                    'id_cab' => $item->id_cab,
                    'nama_cabang' => $item->cabang ? $item->cabang->nama_cabang : '-',
                    'tanggal_tf' => Carbon::parse($item->tanggal_tf)->format('d-m-Y'),
                    'nominal' => (float) $item->nominal,
                    'ket_trx_cl' => $item->ket_trx_cl,
                ];
            })
            ->toArray();

        $lag = (int) config('laporan.komisi_transfer_lag_bulan', 0);

        [$yearTfSql, $monthTfSql] = $this->getDateExpressions('tanggal_tf');

        // 1. Ambil transfer masuk (Komisi) per bulan pada rentang tanggal_tf
        $komisiQuery = Komisi::select(
                DB::raw("{$yearTfSql} as year"),
                DB::raw("{$monthTfSql} as month"),
                DB::raw('SUM(nominal) as total_nominal'),
                DB::raw('COUNT(*) as jumlah_tf')
            )
            ->betweenTanggal('tanggal_tf', $start, $end);

        if (!empty($idCab) && $idCab !== 'all') {
            $komisiQuery->where('id_cab', $idCab);
        }

        $komisiMonthly = $komisiQuery
            ->groupBy(DB::raw($yearTfSql), DB::raw($monthTfSql))
            ->get()
            ->keyBy(function ($item) {
                return sprintf('%04d-%02d', $item->year, $item->month);
            });

        // 2. Ambil Packing List pasangannya pada rentang yang digeser sesuai lag
        $startCarbon = Carbon::parse($start);
        $endCarbon = Carbon::parse($end);

        $plStartDate = $startCarbon->copy()->subMonthsNoOverflow($lag)->format('Y-m-d');
        $plEndDate = $endCarbon->copy()->subMonthsNoOverflow($lag)->format('Y-m-d');

        [$yearPlSql, $monthPlSql] = $this->getDateExpressions('tanggal_pl');

        $plQuery = PackingList::select(
                DB::raw("{$yearPlSql} as year"),
                DB::raw("{$monthPlSql} as month"),
                DB::raw('SUM(discount_charge) as total_disc_charge')
            )
            ->betweenTanggal('tanggal_pl', $plStartDate, $plEndDate);

        if (!empty($idCab) && $idCab !== 'all') {
            $plQuery->where('id_cab', $idCab);
        }

        $plMonthlyRaw = $plQuery
            ->groupBy(DB::raw($yearPlSql), DB::raw($monthPlSql))
            ->get();

        // Petakan ke bulan transfer (digeser +lag bulan)
        $plShifted = [];
        foreach ($plMonthlyRaw as $plItem) {
            $transferYm = Carbon::createFromDate($plItem->year, $plItem->month, 1)
                ->addMonthsNoOverflow($lag)
                ->format('Y-m-d');
            $transferYm = substr($transferYm, 0, 7);
            $plShifted[$transferYm] = (float) $plItem->total_disc_charge;
        }

        // Gabungkan seluruh bulan transfer unik
        $allMonths = $komisiMonthly->keys()
            ->merge(array_keys($plShifted))
            ->unique()
            ->sort()
            ->values();

        $includeKomisi = (bool) config('laporan.laba_include_komisi_bulanan', false);

        $rekaps = [];
        foreach ($allMonths as $ym) {
            [$year, $month] = explode('-', $ym);
            $komisiSistem = (float) ($plShifted[$ym] ?? 0);
            $transferMasuk = (float) ($komisiMonthly->get($ym)->total_nominal ?? 0);
            $grandPendapatan = $komisiSistem + ($includeKomisi ? $transferMasuk : 0.0);

            $rekaps[] = [
                'year' => (int) $year,
                'month' => (int) $month,
                'bulan_tahun' => $this->getIndonesianMonth((int) $month) . ' ' . $year,
                'komisi_sistem' => $komisiSistem,
                'transfer_masuk' => $transferMasuk,
                'grand_pendapatan' => $grandPendapatan,
            ];
        }

        return [$details, $rekaps, $lag];
    }

    public function komisi(Request $request)
    {
        [$start, $end] = $this->parseFilterDates($request);
        [$cabangs, $selectedCabang, $namaCabangKop] = $this->getCabangContext($request->id_cab);
        [$details, $rekaps, $lag] = $this->getKomisiData($start, $end, $selectedCabang);

        $startDate = Carbon::parse($start)->format('d-m-Y');
        $endDate = Carbon::parse($end)->format('d-m-Y');

        return view('laporan.komisi', compact(
            'details', 'rekaps', 'lag', 'start', 'end', 'startDate', 'endDate',
            'cabangs', 'selectedCabang', 'namaCabangKop'
        ));
    }

    public function komisiPdf(Request $request)
    {
        [$start, $end] = $this->parseFilterDates($request);
        [$cabangs, $selectedCabang, $namaCabangKop] = $this->getCabangContext($request->id_cab);
        [$details, $rekaps, $lag] = $this->getKomisiData($start, $end, $selectedCabang);

        $startDate = Carbon::parse($start)->format('d-m-Y');
        $endDate = Carbon::parse($end)->format('d-m-Y');

        $pdf = Pdf::loadView('laporan.pdf.komisi', compact(
            'details', 'rekaps', 'lag', 'startDate', 'endDate', 'namaCabangKop'
        ))->setPaper('a4', 'landscape');

        $filename = "Laporan_Komisi_{$startDate}_sd_{$endDate}.pdf";
        return $pdf->download($filename);
    }

    // ==========================================
    // 5. LAPORAN CASHLESS (ARSIP SAJA)
    // ==========================================
    protected function getCashlessData(string $start, string $end, ?string $idCab = null): array
    {
        $query = Cashless::with(['cabang', 'items'])->betweenTanggal('tanggal_cashless', $start, $end);
        if (!empty($idCab) && $idCab !== 'all') {
            $query->where('id_cab', $idCab);
        }

        $cashlessList = $query
            ->orderBy('tanggal_cashless', 'desc')
            ->orderBy('kode_trx_cs', 'desc')
            ->get();

        $details = [];
        $totalConnoteCount = 0;
        $totalCnoteAmount = 0.0;
        $totalGoodsVal = 0.0;

        foreach ($cashlessList as $cs) {
            $tglStr = Carbon::parse($cs->tanggal_cashless)->format('d-m-Y');
            $cabangName = $cs->cabang ? $cs->cabang->nama_cabang : '-';

            if ($cs->items->count() > 0) {
                foreach ($cs->items as $it) {
                    $amt = (float) $it->cnote_amount;
                    $gds = (float) $it->goods_val;

                    $totalConnoteCount += 1;
                    $totalCnoteAmount += $amt;
                    $totalGoodsVal += $gds;

                    $details[] = [
                        'kode_trx_cs' => $cs->kode_trx_cs,
                        'tanggal_cashless' => $tglStr,
                        'id_cab' => $cs->id_cab,
                        'nama_cabang' => $cabangName,
                        'merchant' => $it->merchant,
                        'user_id_jne' => $it->user_id_jne,
                        'cnote_no' => $it->cnote_no,
                        'approved' => $it->approved,
                        'cnote_amount' => $amt,
                        'destination' => $it->destination,
                        'services' => $it->services,
                        'goods_val' => $gds,
                        'nama_file_pdf' => $cs->nama_file_pdf,
                        'ket_cashless' => $cs->ket_cashless,
                        'is_summary' => false,
                    ];
                }
            } else {
                // Data lama tanpa item (ringkasan)
                $amt = (float) $cs->total_cnote_amount;
                $gds = $cs->total_goods_val !== null ? (float) $cs->total_goods_val : 0.0;
                $cnt = (int) $cs->jumlah_connote;

                $totalConnoteCount += $cnt;
                $totalCnoteAmount += $amt;
                $totalGoodsVal += $gds;

                $details[] = [
                    'kode_trx_cs' => $cs->kode_trx_cs,
                    'tanggal_cashless' => $tglStr,
                    'id_cab' => $cs->id_cab,
                    'nama_cabang' => $cabangName,
                    'merchant' => '(ringkasan)',
                    'user_id_jne' => '-',
                    'cnote_no' => '(ringkasan)',
                    'approved' => '-',
                    'cnote_amount' => $amt,
                    'destination' => '-',
                    'services' => '-',
                    'goods_val' => $gds,
                    'nama_file_pdf' => $cs->nama_file_pdf,
                    'ket_cashless' => ($cs->ket_cashless ? $cs->ket_cashless . ' ' : '') . '(ringkasan: ' . $cnt . ' connote)',
                    'is_summary' => true,
                    'jumlah_connote_summary' => $cnt,
                ];
            }
        }

        [$yearSql, $monthSql] = $this->getDateExpressions('tanggal_cashless');

        $rekapQuery = Cashless::select(
                DB::raw("{$yearSql} as year"),
                DB::raw("{$monthSql} as month"),
                DB::raw('SUM(jumlah_connote) as sum_connote'),
                DB::raw('SUM(total_cnote_amount) as sum_cnote_amount'),
                DB::raw('SUM(total_goods_val) as sum_goods_val'),
                DB::raw('COUNT(*) as jumlah_trx')
            )
            ->betweenTanggal('tanggal_cashless', $start, $end);

        if (!empty($idCab) && $idCab !== 'all') {
            $rekapQuery->where('id_cab', $idCab);
        }

        $rekapsRaw = $rekapQuery
            ->groupBy(DB::raw($yearSql), DB::raw($monthSql))
            ->orderBy(DB::raw($yearSql), 'asc')
            ->orderBy(DB::raw($monthSql), 'asc')
            ->get();

        $rekaps = $rekapsRaw->map(function ($r) {
            return [
                'bulan_tahun' => $this->getIndonesianMonth((int)$r->month) . ' ' . $r->year,
                'sum_connote' => (int) $r->sum_connote,
                'sum_cnote_amount' => (float) $r->sum_cnote_amount,
                'sum_goods_val' => (float) $r->sum_goods_val,
                'jumlah_trx' => (int) $r->jumlah_trx,
            ];
        })->toArray();

        $grandTotals = [
            'total_connote' => $totalConnoteCount,
            'total_cnote_amount' => $totalCnoteAmount,
            'total_goods_val' => $totalGoodsVal,
        ];

        return [$details, $rekaps, $grandTotals];
    }

    public function cashless(Request $request)
    {
        [$start, $end] = $this->parseFilterDates($request);
        [$cabangs, $selectedCabang, $namaCabangKop] = $this->getCabangContext($request->id_cab);
        [$details, $rekaps, $grandTotals] = $this->getCashlessData($start, $end, $selectedCabang);

        $startDate = Carbon::parse($start)->format('d-m-Y');
        $endDate = Carbon::parse($end)->format('d-m-Y');

        return view('laporan.cashless', compact(
            'details', 'rekaps', 'grandTotals', 'start', 'end', 'startDate', 'endDate',
            'cabangs', 'selectedCabang', 'namaCabangKop'
        ));
    }

    public function cashlessPdf(Request $request)
    {
        [$start, $end] = $this->parseFilterDates($request);
        [$cabangs, $selectedCabang, $namaCabangKop] = $this->getCabangContext($request->id_cab);
        [$details, $rekaps, $grandTotals] = $this->getCashlessData($start, $end, $selectedCabang);

        $startDate = Carbon::parse($start)->format('d-m-Y');
        $endDate = Carbon::parse($end)->format('d-m-Y');

        $pdf = Pdf::loadView('laporan.pdf.cashless', compact(
            'details', 'rekaps', 'grandTotals', 'startDate', 'endDate', 'namaCabangKop'
        ))->setPaper('a4', 'landscape');

        $filename = "Laporan_Cashless_{$startDate}_sd_{$endDate}.pdf";
        return $pdf->download($filename);
    }

    // ==========================================
    // 6. LAPORAN PENDAPATAN (KHUSUS OWNER)
    // ==========================================
    public function pendapatan(Request $request)
    {
        [$start, $end] = $this->parseFilterDates($request);
        [$cabangs, $selectedCabang, $namaCabangKop] = $this->getCabangContext($request->id_cab);

        $service = new LabaBersihService();
        $pendapatanResult = $service->calculatePendapatanMonthly($start, $end, $selectedCabang);
        $rekaps = $pendapatanResult['rekaps'];
        $totals = $pendapatanResult['totals'];
        $cfg = $pendapatanResult['config'];

        $startDate = Carbon::parse($start)->format('d-m-Y');
        $endDate = Carbon::parse($end)->format('d-m-Y');

        return view('laporan.pendapatan', compact(
            'rekaps', 'totals', 'cfg', 'start', 'end', 'startDate', 'endDate',
            'cabangs', 'selectedCabang', 'namaCabangKop'
        ));
    }

    public function pendapatanPdf(Request $request)
    {
        [$start, $end] = $this->parseFilterDates($request);
        [$cabangs, $selectedCabang, $namaCabangKop] = $this->getCabangContext($request->id_cab);

        $service = new LabaBersihService();
        $pendapatanResult = $service->calculatePendapatanMonthly($start, $end, $selectedCabang);
        $rekaps = $pendapatanResult['rekaps'];
        $totals = $pendapatanResult['totals'];
        $cfg = $pendapatanResult['config'];

        $startDate = Carbon::parse($start)->format('d-m-Y');
        $endDate = Carbon::parse($end)->format('d-m-Y');

        $pdf = Pdf::loadView('laporan.pdf.pendapatan', compact(
            'rekaps', 'totals', 'cfg', 'startDate', 'endDate', 'namaCabangKop'
        ))->setPaper('a4', 'landscape');

        $filename = "Laporan_Pendapatan_{$startDate}_sd_{$endDate}.pdf";
        return $pdf->download($filename);
    }
}