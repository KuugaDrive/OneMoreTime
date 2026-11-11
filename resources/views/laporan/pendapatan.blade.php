@extends('layouts.app')

@section('title', 'Laporan Pendapatan')

@section('content')
<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4 no-print">
    <div>
        <h1 class="page-title">Laporan Pendapatan</h1>
        <p class="page-subtitle">Rekapitulasi total uang masuk operasional agen (Komisi Packing List dan Transfer Komisi Bulanan).</p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <button type="button" class="btn btn-outline-secondary btn-sm px-3" onclick="window.print()">
            <i class="bi bi-printer me-1"></i> Cetak
        </button>
        <a href="{{ route('laporan.pendapatan.pdf', ['tanggal_awal' => $startDate, 'tanggal_akhir' => $endDate, 'id_cab' => $selectedCabang]) }}" id="btnDownloadPdf" class="btn btn-primary btn-sm px-3">
            <i class="bi bi-download me-1"></i> Unduh PDF
        </a>
    </div>
</div>

<!-- =========================================================================
     FILTER RANGE TANGGAL & CABANG
     ========================================================================= -->
<div class="card-app mb-4 no-print">
    <div class="card-header py-2 px-3">
        <span class="fw-semibold text-dark" style="font-size: 13px;">Filter Periode &amp; Cabang</span>
    </div>
    <div class="card-body p-3">
        <form method="GET" action="{{ route('laporan.pendapatan') }}" id="filterPendapatanForm" class="row g-2 align-items-end">
            <div class="col-12 col-md-3">
                <label for="filterCabang" class="form-label small fw-semibold text-dark">Cabang</label>
                <select class="form-select form-select-sm" name="id_cab" id="filterCabang">
                    <option value="all" {{ ($selectedCabang ?? 'all') === 'all' ? 'selected' : '' }}>Semua Cabang</option>
                    @foreach($cabangs as $cab)
                    <option value="{{ $cab->id_cab }}" {{ ($selectedCabang ?? '') === $cab->id_cab ? 'selected' : '' }}>
                        {{ $cab->nama_cabang }} ({{ $cab->id_cab }})
                    </option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-md-3">
                <label for="filterTanggalAwal" class="form-label small fw-semibold text-dark">Tanggal Awal <span class="text-danger">*</span></label>
                <input type="text" class="form-control form-control-sm datepicker" name="tanggal_awal" id="filterTanggalAwal" value="{{ $startDate }}" placeholder="dd-mm-yyyy" required>
            </div>
            <div class="col-12 col-md-3">
                <label for="filterTanggalAkhir" class="form-label small fw-semibold text-dark">Tanggal Akhir <span class="text-danger">*</span></label>
                <input type="text" class="form-control form-control-sm datepicker" name="tanggal_akhir" id="filterTanggalAkhir" value="{{ $endDate }}" placeholder="dd-mm-yyyy" required>
            </div>
            <div class="col-12 col-md-3">
                <button type="submit" class="btn btn-primary btn-sm w-100">
                    Tampilkan Laporan
                </button>
            </div>
        </form>
    </div>
</div>

<!-- =========================================================================
     TABEL REKAP PENDAPATAN PER BULAN-TAHUN
     ========================================================================= -->
<div class="card-app mb-4">
    <div class="card-header d-flex justify-content-between align-items-center py-2 px-3">
        <span class="fw-semibold text-dark" style="font-size: 13px;">Rekapitulasi Pendapatan per Bulan-Tahun</span>
        <span class="text-secondary small">{{ count($rekaps) }} periode</span>
    </div>
    <div class="table-responsive">
        <table class="table table-app align-middle mb-0" id="reportPendapatanTable">
            <thead>
                <tr>
                    <th style="width: 45px;" class="text-center">No</th>
                    <th>Bulan-Tahun</th>
                    <th class="text-end">{{ ($cfg['basis'] ?? '') === 'grand_total' ? 'Grand Total PL (Rp)' : 'Komisi PL (Discount Charge) (Rp)' }}</th>
                    <th class="text-end">Transfer Komisi Bulanan (Rp)</th>
                    <th class="text-end">Grand Pendapatan (Rp)</th>
                </tr>
            </thead>
            <tbody>
                @forelse($rekaps as $index => $row)
                <tr>
                    <td class="row-number text-secondary text-center">{{ $index + 1 }}</td>
                    <td class="fw-semibold text-dark">{{ $row['bulan_tahun'] }}</td>
                    <td class="text-end tabular-nums">Rp {{ number_format($row['komisi_pl'], 2, ',', '.') }}</td>
                    <td class="text-end tabular-nums text-secondary">Rp {{ number_format($row['transfer_komisi'], 2, ',', '.') }}</td>
                    <td class="text-end tabular-nums fw-bold text-primary">Rp {{ number_format($row['grand_pendapatan'], 2, ',', '.') }}</td>
                </tr>
                @empty
                <tr>
                    <td colspan="5" class="text-center py-3 text-secondary">Tidak ada data pendapatan pada rentang filter ini.</td>
                </tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="2" class="text-end fw-semibold">GRAND TOTAL:</td>
                    <td class="text-end tabular-nums fw-semibold">Rp {{ number_format($totals['total_komisi_pl'] ?? 0, 2, ',', '.') }}</td>
                    <td class="text-end tabular-nums fw-semibold text-secondary">Rp {{ number_format($totals['total_transfer_komisi'] ?? 0, 2, ',', '.') }}</td>
                    <td class="text-end tabular-nums fw-bold text-primary">Rp {{ number_format($totals['total_grand_pendapatan'] ?? 0, 2, ',', '.') }}</td>
                </tr>
            </tfoot>
        </table>
    </div>
    <div class="card-footer bg-white border-top py-2 px-3 text-secondary small" style="font-size: 12px; line-height: 1.5;">
        <div><strong>Rumus Aktif:</strong> {{ $cfg['rumus_pendapatan'] ?? 'Grand Pendapatan = Komisi PL' }}</div>
        <div class="mt-1">
            <strong>Keterangan Opsi:</strong>
            Status opsi transfer komisi bulanan: <strong>{{ !empty($cfg['include_komisi']) ? 'AKTIF (ikut dijumlahkan ke Grand Pendapatan & Laba Bersih)' : 'NONAKTIF (tidak dijumlahkan ke Grand Pendapatan)' }}</strong>.
            Cashless tidak masuk ke dalam perhitungan Grand Pendapatan.
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const inputAwal = document.getElementById('filterTanggalAwal');
        const inputAkhir = document.getElementById('filterTanggalAkhir');
        const selectCab = document.getElementById('filterCabang');
        const btnPdf = document.getElementById('btnDownloadPdf');

        const updateLinks = () => {
            if (inputAwal && inputAkhir && btnPdf) {
                const cabVal = selectCab ? selectCab.value : 'all';
                btnPdf.href = `{{ route('laporan.pendapatan.pdf') }}?tanggal_awal=${encodeURIComponent(inputAwal.value)}&tanggal_akhir=${encodeURIComponent(inputAkhir.value)}&id_cab=${encodeURIComponent(cabVal)}`;
            }
        };
        if (inputAwal) inputAwal.addEventListener('change', updateLinks);
        if (inputAkhir) inputAkhir.addEventListener('change', updateLinks);
        if (selectCab) selectCab.addEventListener('change', updateLinks);
    });
</script>
@endpush
