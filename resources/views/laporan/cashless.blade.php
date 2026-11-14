@extends('layouts.app')

@section('title', 'Laporan Cashless')

@section('content')
<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4 no-print">
    <div>
        <h1 class="page-title">Laporan Cashless (Arsip)</h1>
        <p class="page-subtitle">Arsip dokumen kiriman transaksi cashless JNE per connote. Tidak masuk dalam perhitungan laba bersih.</p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <button type="button" class="btn btn-outline-secondary btn-sm px-3" onclick="window.print()">
            <i class="bi bi-printer me-1"></i> Cetak
        </button>
        <a href="{{ route('laporan.cashless.pdf', ['tanggal_awal' => $startDate, 'tanggal_akhir' => $endDate, 'id_cab' => $selectedCabang]) }}" id="btnDownloadPdf" class="btn btn-primary btn-sm px-3">
            <i class="bi bi-download me-1"></i> Unduh PDF
        </a>
    </div>
</div>

<div class="alert alert-info py-2 px-3 mb-4 small no-print">
    <i class="bi bi-info-circle me-1"></i> <strong>Catatan:</strong> Laporan cashless hanya arsip dan tidak masuk perhitungan Laba Bersih. Kolom Approved hanya informasi dokumen.
</div>

<!-- =========================================================================
     FILTER RANGE TANGGAL & CABANG
     ========================================================================= -->
<div class="card-app mb-4 no-print">
    <div class="card-header py-2 px-3">
        <span class="fw-semibold text-dark" style="font-size: 13px;">Filter Periode &amp; Cabang</span>
    </div>
    <div class="card-body p-3">
        <form method="GET" action="{{ route('laporan.cashless') }}" id="filterCashlessForm" class="row g-2 align-items-end">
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
     TABEL RINCIAN TRANSAKSI CASHLESS PER CONNOTE
     ========================================================================= -->
<div class="card-app mb-4">
    <div class="card-header d-flex justify-content-between align-items-center py-2 px-3">
        <span class="fw-semibold text-dark" style="font-size: 13px;">1. Rincian Connote Cashless</span>
        <span class="text-secondary small">{{ count($details) }} baris connote</span>
    </div>
    <div class="table-responsive">
        <table class="table table-app align-middle mb-0" id="reportCashlessDetailTable">
            <thead>
                <tr>
                    <th style="width: 45px;">No</th>
                    <th>Tanggal</th>
                    <th>Cabang</th>
                    <th>Merchant</th>
                    <th>User Id</th>
                    <th>Cnote No.</th>
                    <th class="text-center">Approved</th>
                    <th class="text-end">Cnote Amount</th>
                    <th>Destination</th>
                    <th>Services</th>
                    <th class="text-end">Goods Val</th>
                    <th>Nama File PDF</th>
                    <th>Keterangan</th>
                </tr>
            </thead>
            <tbody>
                @forelse($details as $index => $row)
                <tr>
                    <td class="row-number text-secondary text-center">{{ $index + 1 }}</td>
                    <td class="tabular-nums">{{ $row['tanggal_cashless'] }}</td>
                    <td><span class="text-dark">{{ $row['nama_cabang'] }}</span></td>
                    <td>
                        @if(!empty($row['is_summary']))
                            <span class="text-secondary fst-italic">(ringkasan)</span>
                        @else
                            <span class="fw-medium text-dark">{{ $row['merchant'] }}</span>
                        @endif
                    </td>
                    <td><span class="text-secondary">{{ $row['user_id_jne'] }}</span></td>
                    <td>
                        @if(!empty($row['is_summary']))
                            <span class="text-secondary fst-italic">(ringkasan data lama)</span>
                        @else
                            <span class="font-monospace text-dark fw-medium">{{ $row['cnote_no'] }}</span>
                        @endif
                    </td>
                    <td class="text-center">
                        @if($row['approved'] === 'Y')
                            <span class="badge bg-success-subtle text-success border">Y</span>
                        @elseif($row['approved'] === 'N')
                            <span class="badge bg-secondary-subtle text-secondary border">N</span>
                        @else
                            <span class="text-secondary">-</span>
                        @endif
                    </td>
                    <td class="text-end tabular-nums fw-medium text-dark">Rp {{ number_format($row['cnote_amount'], 2, ',', '.') }}</td>
                    <td>{{ $row['destination'] }}</td>
                    <td>{{ $row['services'] }}</td>
                    <td class="text-end tabular-nums text-secondary">
                        {{ $row['goods_val'] > 0 ? 'Rp ' . number_format($row['goods_val'], 2, ',', '.') : '-' }}
                    </td>
                    <td>
                        @if(!empty($row['nama_file_pdf']))
                            <span class="font-monospace small text-truncate d-inline-block text-secondary" style="max-width: 130px;" title="{{ $row['nama_file_pdf'] }}" data-bs-toggle="tooltip">
                                <i class="bi bi-file-earmark-pdf me-1 text-danger"></i>{{ $row['nama_file_pdf'] }}
                            </span>
                        @else
                            <span class="text-muted small">-</span>
                        @endif
                    </td>
                    <td><span class="text-truncate d-inline-block text-secondary" style="max-width: 180px;">{{ $row['ket_cashless'] ?? '-' }}</span></td>
                </tr>
                @empty
                <tr>
                    <td colspan="13" class="text-center py-3 text-secondary">Tidak ada data connote cashless pada rentang filter ini.</td>
                </tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="7" class="text-end fw-semibold">GRAND TOTAL ({{ number_format($grandTotals['total_connote'] ?? 0, 0, ',', '.') }} CONNOTE):</td>
                    <td class="text-end tabular-nums fw-bold text-primary">Rp {{ number_format($grandTotals['total_cnote_amount'] ?? 0, 2, ',', '.') }}</td>
                    <td colspan="2"></td>
                    <td class="text-end tabular-nums fw-semibold text-secondary">Rp {{ number_format($grandTotals['total_goods_val'] ?? 0, 2, ',', '.') }}</td>
                    <td></td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<!-- =========================================================================
     TABEL REKAP PER BULAN - TAHUN
     ========================================================================= -->
<div class="card-app mb-4">
    <div class="card-header py-2 px-3">
        <span class="fw-semibold text-dark" style="font-size: 13px;">2. Rekapitulasi per Bulan-Tahun</span>
    </div>
    <div class="table-responsive">
        <table class="table table-app align-middle mb-0">
            <thead>
                <tr>
                    <th style="width: 45px;">No</th>
                    <th>Bulan - Tahun</th>
                    <th class="text-center">Jumlah Dokumen</th>
                    <th class="text-center">Total Connote</th>
                    <th class="text-end">Total Cnote Amount</th>
                    <th class="text-end">Total Goods Val</th>
                </tr>
            </thead>
            <tbody>
                @forelse($rekaps as $idx => $rk)
                <tr>
                    <td class="row-number text-secondary text-center">{{ $idx + 1 }}</td>
                    <td class="fw-semibold text-dark">{{ $rk['bulan_tahun'] }}</td>
                    <td class="text-center tabular-nums">{{ $rk['jumlah_trx'] }} dok</td>
                    <td class="text-center tabular-nums">{{ number_format($rk['sum_connote'], 0, ',', '.') }}</td>
                    <td class="text-end tabular-nums fw-medium text-dark">Rp {{ number_format($rk['sum_cnote_amount'], 2, ',', '.') }}</td>
                    <td class="text-end tabular-nums text-secondary">Rp {{ number_format($rk['sum_goods_val'], 2, ',', '.') }}</td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" class="text-center py-3 text-secondary">Tidak ada data rekapitulasi pada filter ini.</td>
                </tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="2" class="text-end fw-semibold">TOTAL REKAPITULASI:</td>
                    <td class="text-center tabular-nums fw-semibold">{{ array_sum(array_column($rekaps, 'jumlah_trx')) }} dok</td>
                    <td class="text-center tabular-nums fw-bold">{{ number_format(array_sum(array_column($rekaps, 'sum_connote')), 0, ',', '.') }}</td>
                    <td class="text-end tabular-nums fw-bold text-primary">Rp {{ number_format(array_sum(array_column($rekaps, 'sum_cnote_amount')), 2, ',', '.') }}</td>
                    <td class="text-end tabular-nums fw-semibold text-secondary">Rp {{ number_format(array_sum(array_column($rekaps, 'sum_goods_val')), 2, ',', '.') }}</td>
                </tr>
            </tfoot>
        </table>
    </div>
    <div class="card-footer bg-white border-top py-2 px-3 text-secondary small" style="font-size: 12px;">
        <div><strong>Catatan:</strong> Laporan cashless hanya arsip dan tidak masuk perhitungan Laba Bersih maupun Pendapatan.</div>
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
                btnPdf.href = `{{ route('laporan.cashless.pdf') }}?tanggal_awal=${encodeURIComponent(inputAwal.value)}&tanggal_akhir=${encodeURIComponent(inputAkhir.value)}&id_cab=${encodeURIComponent(cabVal)}`;
            }
        };
        if (inputAwal) inputAwal.addEventListener('change', updateLinks);
        if (inputAkhir) inputAkhir.addEventListener('change', updateLinks);
        if (selectCab) selectCab.addEventListener('change', updateLinks);
    });
</script>
@endpush
