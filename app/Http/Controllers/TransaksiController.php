<?php

namespace App\Http\Controllers;

use App\Models\PackingList;
use App\Models\Operasional;
use App\Models\Komisi;
use App\Models\Cashless;
use App\Models\CashlessItem;
use App\Models\BebanOps;
use App\Models\Cabang;
use App\Http\Requests\StorePackingListRequest;
use App\Http\Requests\StoreOperasionalRequest;
use App\Http\Requests\StoreKomisiRequest;
use App\Http\Requests\StoreCashlessRequest;
use App\Support\CodeGenerator;
use App\Support\NumberParser;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class TransaksiController extends Controller
{
    /**
     * Helper konversi format tanggal dd-mm-yyyy ke Y-m-d
     */
    protected function parseDate($val): string
    {
        try {
            return Carbon::createFromFormat('d-m-Y', trim($val))->format('Y-m-d');
        } catch (\Exception $e) {
            return Carbon::parse($val)->format('Y-m-d');
        }
    }

    // ==========================================
    // 1. TRANSAKSI PACKING LIST
    // ==========================================
    public function packingList(Request $request)
    {
        $user = auth()->user();
        if ($user && $user->isAdmin()) {
            if (empty($user->id_cab)) {
                abort(403, 'Akun Anda belum terikat ke cabang. Hubungi Owner.');
            }
        }

        $query = PackingList::with('cabang');
        if ($user && $user->isAdmin()) {
            $query->where('id_cab', $user->id_cab);
        }

        $packingLists = $query
            ->orderBy('tanggal_pl', 'desc')
            ->orderBy('kode_trx_pl', 'desc')
            ->get();

        $namaBulan = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        $daftarBulan = [];
        foreach ($packingLists as $pl) {
            if (!empty($pl->tanggal_pl)) {
                $dt = Carbon::parse($pl->tanggal_pl);
                $ym = $dt->format('Y-m');
                if (!isset($daftarBulan[$ym])) {
                    $daftarBulan[$ym] = ($namaBulan[(int) $dt->format('n')] ?? $dt->format('F')) . ' ' . $dt->format('Y');
                }
            }
        }

        $selectedBulan = trim((string) $request->query('bulan', ''));
        if ($selectedBulan !== '' && !isset($daftarBulan[$selectedBulan])) {
            $selectedBulan = '';
        }

        $cabangs = Cabang::orderBy('id_cab')->get();
        $nextCode = CodeGenerator::nextPackingListCode();

        return view('transaksi.packing-list', compact('packingLists', 'nextCode', 'cabangs', 'daftarBulan', 'selectedBulan'));
    }

    public function storePackingList(StorePackingListRequest $request)
    {
        $user = auth()->user();
        if ($user && $user->isAdmin()) {
            abort(403, 'Admin hanya dapat menginput transaksi melalui PDF.');
        }

        $idCab = $request->id_cab;
        $tanggalPl = $this->parseDate($request->tanggal_pl);
        $total = NumberParser::parse($request->total);
        $discountCharge = NumberParser::parse($request->discount_charge);
        $eVoucher = $request->filled('e_voucher') ? NumberParser::parse($request->e_voucher) : 0.0;

        // BAGIAN B.2: grand_total = total - discount_charge - e_voucher dihitung ulang di backend
        $grandTotal = $total - $discountCharge - $eVoucher;

        $kodeTrx = $request->kode_trx_pl ?: CodeGenerator::nextPackingListCode($tanggalPl);
        $createdBy = auth()->id() ?? 'USR-001';

        $noPlJne = $request->no_pl_jne ? strtoupper(trim($request->no_pl_jne)) : null;

        $pl = PackingList::create([
            'kode_trx_pl' => $kodeTrx,
            'no_pl_jne' => $noPlJne,
            'id_cab' => $idCab,
            'tanggal_pl' => $tanggalPl,
            'total' => $total,
            'discount_charge' => $discountCharge,
            'e_voucher' => $eVoucher,
            'grand_total' => $grandTotal,
            'jumlah_paket' => (int) $request->jumlah_paket,
            'agent_name' => $request->agent_name,
            'nama_file_pdf' => $request->nama_file_pdf,
            'ket_trx_pl' => $request->ket_trx_pl,
            'created_by' => $createdBy,
        ]);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Transaksi Packing List berhasil disimpan.',
                'data' => $pl,
            ]);
        }

        return redirect()->route('transaksi.packing-list')->with('success', 'Transaksi Packing List berhasil disimpan.');
    }

    /**
     * Simpan Packing List khusus dari hasil ekstraksi PDF (Jalur Admin, BAGIAN D.2-D.5)
     */
    public function simpanPackingListDariPdf(Request $request)
    {
        $user = auth()->user();
        if ($user && $user->isAdmin() && empty($user->id_cab)) {
            abort(403, 'Akun Anda belum terikat ke cabang. Hubungi Owner.');
        }

        $token = $request->input('token');
        if (empty($token)) {
            return response()->json(['success' => false, 'message' => 'Token sesi ekstraksi wajib disertakan.'], 422);
        }

        $cacheKey = "ekstraksi_token_{$token}";
        $cached = Cache::get($cacheKey);
        if (!$cached) {
            return response()->json(['success' => false, 'message' => 'Sesi ekstraksi kedaluwarsa. Unggah ulang PDF.'], 422);
        }

        // Token terikat ke user pembuat dan jenisnya
        if (($cached['user_id'] ?? null) !== $user->id_user || ($cached['doc_type'] ?? null) !== 'packing_list') {
            return response()->json(['success' => false, 'message' => 'Token ekstraksi tidak valid untuk sesi Anda.'], 403);
        }

        // Token sekali pakai
        Cache::forget($cacheKey);

        $cachedData = $cached['data'] ?? [];
        $noPlJne = !empty($cachedData['no_pl_jne']) ? strtoupper(trim($cachedData['no_pl_jne'])) : null;

        // D.5 Kondisi BLOKIR Admin:
        // (a) Galat ekstraksi
        if (empty($cachedData) || empty($cachedData['jumlah_paket']) || (int) $cachedData['jumlah_paket'] <= 0) {
            return response()->json([
                'success' => false,
                'message' => 'Dokumen tidak dapat disimpan oleh Admin karena: tidak ada data connote yang dapat dipakai. Hubungi Owner.'
            ], 422);
        }

        // (b) no_pl_jne duplikat di database maupun kembar di dalam PDF
        if ($noPlJne && PackingList::where('no_pl_jne', $noPlJne)->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Dokumen tidak dapat disimpan oleh Admin karena: nomor PL JNE duplikat sudah pernah diinput. Hubungi Owner.'
            ], 422);
        }

        if (!empty($cachedData['has_duplicate_in_doc'])) {
            return response()->json([
                'success' => false,
                'message' => 'Dokumen tidak dapat disimpan oleh Admin karena: terdapat nomor connote kembar di dalam dokumen PDF. Hubungi Owner.'
            ], 422);
        }

        // (c) User Name JNE pada PDF terdaftar sebagai milik cabang LAIN dari cabang akun Admin
        if (!empty($cachedData['user_name_jne'])) {
            $cabangDoc = Cabang::where('user_name_jne', $cachedData['user_name_jne'])->first();
            if ($cabangDoc && $user->isAdmin() && $cabangDoc->id_cab !== $user->id_cab) {
                return response()->json([
                    'success' => false,
                    'message' => "Dokumen tidak dapat disimpan oleh Admin karena: User Name JNE ({$cachedData['user_name_jne']}) terdaftar sebagai milik cabang lain ({$cabangDoc->nama_cabang}). Hubungi Owner."
                ], 422);
            }
        }

        // Backend IGNORES semua nilai lain dari request! Nilai diambil dari cache & sistem:
        $idCab = $user->isAdmin() ? $user->id_cab : ($cached['id_cab'] ?? $user->id_cab);
        $tanggalPl = $this->parseDate($cachedData['tanggal_pl']);
        $total = NumberParser::parse($cachedData['total']);
        $discountCharge = NumberParser::parse($cachedData['discount_charge']);
        $eVoucher = isset($cachedData['e_voucher']) ? NumberParser::parse($cachedData['e_voucher']) : 0.0;
        $grandTotal = $total - $discountCharge - $eVoucher;
        $jumlahPaket = (int) $cachedData['jumlah_paket'];

        $kodeTrx = CodeGenerator::nextPackingListCode($tanggalPl);
        $createdBy = $user->id_user;

        $catatan = !empty($cached['peringatan']) ? implode("\n", $cached['peringatan']) : null;

        $pl = PackingList::create([
            'kode_trx_pl' => $kodeTrx,
            'no_pl_jne' => $noPlJne,
            'id_cab' => $idCab,
            'tanggal_pl' => $tanggalPl,
            'total' => $total,
            'discount_charge' => $discountCharge,
            'e_voucher' => $eVoucher,
            'grand_total' => $grandTotal,
            'jumlah_paket' => $jumlahPaket,
            'agent_name' => $cached['agent_name'] ?? null,
            'nama_file_pdf' => $cached['nama_file_pdf'] ?? null,
            'catatan_ekstraksi' => $catatan,
            'ket_trx_pl' => null,
            'created_by' => $createdBy,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Transaksi Packing List berhasil disimpan dari PDF.',
            'data' => $pl,
        ]);
    }

    public function updatePackingList(StorePackingListRequest $request, string $kode)
    {
        $pl = PackingList::findOrFail($kode);
        $this->authorize('update', $pl);

        $user = auth()->user();
        if ($user && $user->isAdmin()) {
            if (empty($user->id_cab)) {
                abort(403, 'Akun Anda belum terikat ke cabang. Hubungi Owner.');
            }
            $idCab = $user->id_cab;
        } else {
            $idCab = $request->id_cab;
        }

        $tanggalPl = $this->parseDate($request->tanggal_pl);
        $total = NumberParser::parse($request->total);
        $discountCharge = NumberParser::parse($request->discount_charge);
        $eVoucher = $request->filled('e_voucher') ? NumberParser::parse($request->e_voucher) : 0.0;
        $grandTotal = $total - $discountCharge - $eVoucher;

        $noPlJne = $request->filled('no_pl_jne') ? strtoupper(trim($request->no_pl_jne)) : $pl->no_pl_jne;

        $pl->update([
            'no_pl_jne' => $noPlJne,
            'id_cab' => $idCab,
            'tanggal_pl' => $tanggalPl,
            'total' => $total,
            'discount_charge' => $discountCharge,
            'e_voucher' => $eVoucher,
            'grand_total' => $grandTotal,
            'jumlah_paket' => (int) $request->jumlah_paket,
            'agent_name' => $request->agent_name,
            'nama_file_pdf' => $request->nama_file_pdf,
            'ket_trx_pl' => $request->ket_trx_pl,
        ]);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Transaksi Packing List berhasil diperbarui.',
                'data' => $pl,
            ]);
        }

        return redirect()->route('transaksi.packing-list')->with('success', 'Transaksi Packing List berhasil diperbarui.');
    }

    public function destroyPackingList(Request $request, string $kode)
    {
        $pl = PackingList::findOrFail($kode);
        $this->authorize('delete', $pl);
        $pl->delete();

        $msg = "Transaksi PL {$kode} berhasil dihapus.";
        return $request->wantsJson() ? response()->json(['success' => true, 'message' => $msg]) : back()->with('success', $msg);
    }

    // ==========================================
    // 2. TRANSAKSI OPERASIONAL
    // ==========================================
    public function operasional()
    {
        $operasionals = Operasional::with(['bebanOps', 'cabang'])
            ->orderBy('tanggal_trx_ops', 'desc')
            ->orderBy('kode_trx_ops', 'desc')
            ->get();

        $opsList = BebanOps::orderBy('id_ops')->get()->toArray();
        $cabangs = Cabang::orderBy('id_cab')->get();
        $nextCode = CodeGenerator::nextOperasionalCode();

        return view('transaksi.operasional', compact('operasionals', 'opsList', 'nextCode', 'cabangs'));
    }

    public function storeOperasional(StoreOperasionalRequest $request)
    {
        $tanggalOps = $this->parseDate($request->tanggal_trx_ops);
        $nominal = NumberParser::parse($request->nominal);

        // BAGIAN F.2: BebanOps sengaja enabled; menyimpang dari diagram yang menulis 'disable', demi fleksibilitas input
        $bebanInput = $request->beban_ops ?? $request->beban_ops_id;
        $bebanObj = BebanOps::where('beban_ops', $bebanInput)
            ->orWhere('id_ops', $bebanInput)
            ->first();

        $bebanOpsId = $bebanObj ? $bebanObj->id_ops : (BebanOps::first()->id_ops ?? 'OP-001');
        $kodeTrx = $request->kode_trx_ops ?: CodeGenerator::nextOperasionalCode($tanggalOps);
        $createdBy = auth()->id() ?? 'USR-001';

        $ops = Operasional::create([
            'kode_trx_ops' => $kodeTrx,
            'id_cab' => $request->id_cab,
            'tanggal_trx_ops' => $tanggalOps,
            'beban_ops_id' => $bebanOpsId,
            'nominal' => $nominal,
            'ket_trx_ops' => $request->ket_trx_ops,
            'created_by' => $createdBy,
        ]);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Transaksi Biaya Operasional berhasil disimpan.',
                'data' => $ops,
            ]);
        }

        return redirect()->route('transaksi.operasional')->with('success', 'Transaksi Biaya Operasional berhasil disimpan.');
    }

    public function updateOperasional(StoreOperasionalRequest $request, string $kode)
    {
        $ops = Operasional::findOrFail($kode);
        $this->authorize('update', $ops);

        $tanggalOps = $this->parseDate($request->tanggal_trx_ops);
        $nominal = NumberParser::parse($request->nominal);

        $bebanInput = $request->beban_ops ?? $request->beban_ops_id;
        $bebanObj = BebanOps::where('beban_ops', $bebanInput)
            ->orWhere('id_ops', $bebanInput)
            ->first();

        $bebanOpsId = $bebanObj ? $bebanObj->id_ops : $ops->beban_ops_id;

        $ops->update([
            'id_cab' => $request->id_cab,
            'tanggal_trx_ops' => $tanggalOps,
            'beban_ops_id' => $bebanOpsId,
            'nominal' => $nominal,
            'ket_trx_ops' => $request->ket_trx_ops,
        ]);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Transaksi Biaya Operasional berhasil diperbarui.',
                'data' => $ops,
            ]);
        }

        return redirect()->route('transaksi.operasional')->with('success', 'Transaksi Biaya Operasional berhasil diperbarui.');
    }

    public function destroyOperasional(Request $request, string $kode)
    {
        $ops = Operasional::findOrFail($kode);
        $this->authorize('delete', $ops);
        $ops->delete();

        $msg = "Transaksi operasional {$kode} berhasil dihapus.";
        return $request->wantsJson() ? response()->json(['success' => true, 'message' => $msg]) : back()->with('success', $msg);
    }

    // ==========================================
    // 3. TRANSAKSI KOMISI BULANAN
    // ==========================================
    public function komisi()
    {
        $komisis = Komisi::with('cabang')
            ->orderBy('tanggal_tf', 'desc')
            ->orderBy('kode_trx_cl', 'desc')
            ->get();

        $cabangs = Cabang::orderBy('id_cab')->get();
        $nextCode = CodeGenerator::nextKomisiCode();

        return view('transaksi.komisi', compact('komisis', 'nextCode', 'cabangs'));
    }

    public function storeKomisi(StoreKomisiRequest $request)
    {
        $tanggalTf = $this->parseDate($request->tanggal_tf);
        $nominal = NumberParser::parse($request->nominal);
        $kodeTrx = $request->kode_trx_cl ?: CodeGenerator::nextKomisiCode($tanggalTf);
        $createdBy = auth()->id() ?? 'USR-001';

        $komisi = Komisi::create([
            'kode_trx_cl' => $kodeTrx,
            'id_cab' => $request->id_cab,
            'tanggal_tf' => $tanggalTf,
            'nominal' => $nominal,
            'ket_trx_cl' => $request->ket_trx_cl,
            'created_by' => $createdBy,
        ]);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Transaksi Komisi Bulanan berhasil disimpan.',
                'data' => $komisi,
            ]);
        }

        return redirect()->route('transaksi.komisi')->with('success', 'Transaksi Komisi Bulanan berhasil disimpan.');
    }

    public function updateKomisi(StoreKomisiRequest $request, string $kode)
    {
        $komisi = Komisi::findOrFail($kode);
        $this->authorize('update', $komisi);

        $tanggalTf = $this->parseDate($request->tanggal_tf);
        $nominal = NumberParser::parse($request->nominal);

        $komisi->update([
            'id_cab' => $request->id_cab,
            'tanggal_tf' => $tanggalTf,
            'nominal' => $nominal,
            'ket_trx_cl' => $request->ket_trx_cl,
        ]);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Transaksi Komisi Bulanan berhasil diperbarui.',
                'data' => $komisi,
            ]);
        }

        return redirect()->route('transaksi.komisi')->with('success', 'Transaksi Komisi Bulanan berhasil diperbarui.');
    }

    public function destroyKomisi(Request $request, string $kode)
    {
        $komisi = Komisi::findOrFail($kode);
        $this->authorize('delete', $komisi);
        $komisi->delete();

        $msg = "Transaksi komisi {$kode} berhasil dihapus.";
        return $request->wantsJson() ? response()->json(['success' => true, 'message' => $msg]) : back()->with('success', $msg);
    }

    // ==========================================
    // 4. TRANSAKSI CASHLESS (ARSIP SAJA)
    // ==========================================
    public function cashless()
    {
        $user = auth()->user();
        if ($user && $user->isAdmin()) {
            if (empty($user->id_cab)) {
                abort(403, 'Akun Anda belum terikat ke cabang. Hubungi Owner.');
            }
        }

        $query = Cashless::with(['cabang', 'items']);
        if ($user && $user->isAdmin()) {
            $query->where('id_cab', $user->id_cab);
        }

        $cashlesses = $query
            ->orderBy('tanggal_cashless', 'desc')
            ->orderBy('kode_trx_cs', 'desc')
            ->get();

        $cabangs = Cabang::orderBy('id_cab')->get();
        $nextCode = CodeGenerator::nextCashlessCode();

        return view('transaksi.cashless', compact('cashlesses', 'nextCode', 'cabangs'));
    }

    public function storeCashless(StoreCashlessRequest $request)
    {
        $user = auth()->user();
        if ($user && $user->isAdmin()) {
            abort(403, 'Admin hanya dapat menginput transaksi melalui PDF.');
        }

        $idCab = $request->id_cab;
        $tanggalCashless = $this->parseDate($request->tanggal_cashless);
        $kodeTrx = $request->kode_trx_cs ?: CodeGenerator::nextCashlessCode($tanggalCashless);
        $createdBy = auth()->id() ?? 'USR-001';

        // Parse items dari request
        $rawItems = $request->input('items', []);
        $parsedItems = [];
        $totalCnote = 0.0;
        $totalGoods = 0.0;

        foreach ($rawItems as $item) {
            $cnoteAmt = NumberParser::parse($item['cnote_amount'] ?? 0);
            $goodsVal = isset($item['goods_val']) && $item['goods_val'] !== '' && $item['goods_val'] !== null
                ? NumberParser::parse($item['goods_val'])
                : 0.0;

            $totalCnote += $cnoteAmt;
            $totalGoods += $goodsVal;

            $parsedItems[] = [
                'merchant' => trim($item['merchant'] ?? ''),
                'user_id_jne' => trim($item['user_id_jne'] ?? ''),
                'cnote_no' => trim($item['cnote_no'] ?? ''),
                'approved' => strtoupper(trim($item['approved'] ?? 'Y')),
                'cnote_amount' => $cnoteAmt,
                'destination' => trim($item['destination'] ?? ''),
                'services' => trim($item['services'] ?? ''),
                'goods_val' => $goodsVal,
            ];
        }

        $jumlahConnote = count($parsedItems);

        $cashless = DB::transaction(function () use ($kodeTrx, $tanggalCashless, $idCab, $jumlahConnote, $totalCnote, $totalGoods, $request, $createdBy, $parsedItems) {
            $record = Cashless::create([
                'kode_trx_cs' => $kodeTrx,
                'tanggal_cashless' => $tanggalCashless,
                'id_cab' => $idCab,
                'jumlah_connote' => $jumlahConnote,
                'total_cnote_amount' => $totalCnote,
                'total_goods_val' => $totalGoods,
                'agent_name' => $request->agent_name,
                'nama_file_pdf' => $request->nama_file_pdf,
                'ket_cashless' => $request->ket_cashless,
                'created_by' => $createdBy,
            ]);

            foreach ($parsedItems as $pItem) {
                $record->items()->create($pItem);
            }

            return $record;
        });

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Transaksi Cashless berhasil disimpan.',
                'data' => $cashless->load('items'),
            ]);
        }

        return redirect()->route('transaksi.cashless')->with('success', 'Transaksi Cashless berhasil disimpan.');
    }

    /**
     * Simpan Cashless khusus dari hasil ekstraksi PDF (Jalur Admin, BAGIAN D.2-D.5)
     */
    public function simpanCashlessDariPdf(Request $request)
    {
        $user = auth()->user();
        if ($user && $user->isAdmin() && empty($user->id_cab)) {
            abort(403, 'Akun Anda belum terikat ke cabang. Hubungi Owner.');
        }

        $token = $request->input('token');
        if (empty($token)) {
            return response()->json(['success' => false, 'message' => 'Token sesi ekstraksi wajib disertakan.'], 422);
        }

        $cacheKey = "ekstraksi_token_{$token}";
        $cached = Cache::get($cacheKey);
        if (!$cached) {
            return response()->json(['success' => false, 'message' => 'Sesi ekstraksi kedaluwarsa. Unggah ulang PDF.'], 422);
        }

        if (($cached['user_id'] ?? null) !== $user->id_user || ($cached['doc_type'] ?? null) !== 'cashless') {
            return response()->json(['success' => false, 'message' => 'Token ekstraksi tidak valid untuk sesi Anda.'], 403);
        }

        Cache::forget($cacheKey);

        $cachedData = $cached['data'] ?? [];
        $rawItems = $cachedData['items'] ?? [];

        // D.5 Kondisi BLOKIR Admin:
        // (a) Galat ekstraksi
        if (empty($rawItems)) {
            return response()->json([
                'success' => false,
                'message' => 'Dokumen tidak dapat disimpan oleh Admin karena: tidak ada data connote yang dapat dipakai. Hubungi Owner.'
            ], 422);
        }

        // (b) Duplikasi cnote_no
        $cnoteList = array_filter(array_map(fn($it) => trim($it['cnote_no'] ?? ''), $rawItems));
        $existingCnotes = CashlessItem::whereIn('cnote_no', $cnoteList)->pluck('cnote_no')->toArray();
        if (!empty($existingCnotes)) {
            return response()->json([
                'success' => false,
                'message' => 'Dokumen tidak dapat disimpan oleh Admin karena: nomor connote duplikat sudah pernah diinput (' . implode(', ', array_unique($existingCnotes)) . '). Hubungi Owner.'
            ], 422);
        }

        if (!empty($cachedData['has_duplicate_in_doc'])) {
            return response()->json([
                'success' => false,
                'message' => 'Dokumen tidak dapat disimpan oleh Admin karena: terdapat nomor connote kembar di dalam dokumen PDF. Hubungi Owner.'
            ], 422);
        }

        // (c) User Name JNE pada PDF terdaftar sebagai milik cabang LAIN dari cabang akun Admin
        if (!empty($cachedData['user_id_jne'])) {
            $cabangDoc = Cabang::where('user_name_jne', $cachedData['user_id_jne'])->first();
            if ($cabangDoc && $user->isAdmin() && $cabangDoc->id_cab !== $user->id_cab) {
                return response()->json([
                    'success' => false,
                    'message' => "Dokumen tidak dapat disimpan oleh Admin karena: User Name JNE ({$cachedData['user_id_jne']}) terdaftar sebagai milik cabang lain ({$cabangDoc->nama_cabang}). Hubungi Owner."
                ], 422);
            }
        }

        // Simpan data murni dari cache & backend (IGNORE semua nilai manipulasi request)
        $idCab = $user->isAdmin() ? $user->id_cab : ($cached['id_cab'] ?? $user->id_cab);
        $tanggalCashless = $this->parseDate($cachedData['tanggal_cashless']);
        $kodeTrx = CodeGenerator::nextCashlessCode($tanggalCashless);
        $createdBy = $user->id_user;

        $parsedItems = [];
        $totalCnote = 0.0;
        $totalGoods = 0.0;

        foreach ($rawItems as $item) {
            $cnoteAmt = isset($item['cnote_amount_raw']) ? (float)$item['cnote_amount_raw'] : NumberParser::parse($item['cnote_amount'] ?? 0);
            $goodsVal = isset($item['goods_val_raw']) ? (float)$item['goods_val_raw'] : (isset($item['goods_val']) && $item['goods_val'] !== '' ? NumberParser::parse($item['goods_val']) : 0.0);

            $totalCnote += $cnoteAmt;
            $totalGoods += $goodsVal;

            $parsedItems[] = [
                'merchant' => trim($item['merchant'] ?? ''),
                'user_id_jne' => trim($item['user_id_jne'] ?? ''),
                'cnote_no' => trim($item['cnote_no'] ?? ''),
                'approved' => strtoupper(trim($item['approved'] ?? 'Y')),
                'cnote_amount' => $cnoteAmt,
                'destination' => trim($item['destination'] ?? ''),
                'services' => trim($item['services'] ?? ''),
                'goods_val' => $goodsVal,
            ];
        }

        $jumlahConnote = count($parsedItems);
        $catatan = !empty($cached['peringatan']) ? implode("\n", $cached['peringatan']) : null;

        $cashless = DB::transaction(function () use ($kodeTrx, $tanggalCashless, $idCab, $jumlahConnote, $totalCnote, $totalGoods, $cached, $catatan, $createdBy, $parsedItems) {
            $record = Cashless::create([
                'kode_trx_cs' => $kodeTrx,
                'tanggal_cashless' => $tanggalCashless,
                'id_cab' => $idCab,
                'jumlah_connote' => $jumlahConnote,
                'total_cnote_amount' => $totalCnote,
                'total_goods_val' => $totalGoods,
                'agent_name' => $cached['agent_name'] ?? null,
                'nama_file_pdf' => $cached['nama_file_pdf'] ?? null,
                'catatan_ekstraksi' => $catatan,
                'ket_cashless' => null,
                'created_by' => $createdBy,
            ]);

            foreach ($parsedItems as $pItem) {
                $record->items()->create($pItem);
            }

            return $record;
        });

        return response()->json([
            'success' => true,
            'message' => 'Transaksi Cashless berhasil disimpan dari PDF.',
            'data' => $cashless->load('items'),
        ]);
    }

    public function updateCashless(StoreCashlessRequest $request, string $kode)
    {
        $cashless = Cashless::findOrFail($kode);
        $this->authorize('update', $cashless);

        $user = auth()->user();
        if ($user && $user->isAdmin()) {
            if (empty($user->id_cab)) {
                abort(403, 'Akun Anda belum terikat ke cabang. Hubungi Owner.');
            }
            $idCab = $user->id_cab;
        } else {
            $idCab = $request->id_cab;
        }

        $tanggalCashless = $this->parseDate($request->tanggal_cashless);

        // Parse items dari request
        $rawItems = $request->input('items', []);
        $parsedItems = [];
        $totalCnote = 0.0;
        $totalGoods = 0.0;

        foreach ($rawItems as $item) {
            $cnoteAmt = NumberParser::parse($item['cnote_amount'] ?? 0);
            $goodsVal = isset($item['goods_val']) && $item['goods_val'] !== '' && $item['goods_val'] !== null
                ? NumberParser::parse($item['goods_val'])
                : 0.0;

            $totalCnote += $cnoteAmt;
            $totalGoods += $goodsVal;

            $parsedItems[] = [
                'merchant' => trim($item['merchant'] ?? ''),
                'user_id_jne' => trim($item['user_id_jne'] ?? ''),
                'cnote_no' => trim($item['cnote_no'] ?? ''),
                'approved' => strtoupper(trim($item['approved'] ?? 'Y')),
                'cnote_amount' => $cnoteAmt,
                'destination' => trim($item['destination'] ?? ''),
                'services' => trim($item['services'] ?? ''),
                'goods_val' => $goodsVal,
            ];
        }

        $jumlahConnote = count($parsedItems);

        DB::transaction(function () use ($cashless, $tanggalCashless, $idCab, $jumlahConnote, $totalCnote, $totalGoods, $request, $parsedItems) {
            $cashless->update([
                'tanggal_cashless' => $tanggalCashless,
                'id_cab' => $idCab,
                'jumlah_connote' => $jumlahConnote,
                'total_cnote_amount' => $totalCnote,
                'total_goods_val' => $totalGoods,
                'agent_name' => $request->agent_name,
                'nama_file_pdf' => $request->nama_file_pdf,
                'ket_cashless' => $request->ket_cashless,
            ]);

            $cashless->items()->delete();
            foreach ($parsedItems as $pItem) {
                $cashless->items()->create($pItem);
            }
        });

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Transaksi Cashless berhasil diperbarui.',
                'data' => $cashless->load('items'),
            ]);
        }

        return redirect()->route('transaksi.cashless')->with('success', 'Transaksi Cashless berhasil diperbarui.');
    }

    public function destroyCashless(Request $request, string $kode)
    {
        $cashless = Cashless::findOrFail($kode);
        $this->authorize('delete', $cashless);

        DB::transaction(function () use ($cashless) {
            $cashless->items()->delete();
            $cashless->delete();
        });

        $msg = "Transaksi Cashless berhasil dihapus.";
        return $request->wantsJson() ? response()->json(['success' => true, 'message' => $msg]) : back()->with('success', $msg);
    }
}
