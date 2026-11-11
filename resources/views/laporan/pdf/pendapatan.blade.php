@extends('layouts.pdf')

@section('title', 'Laporan Pendapatan - ' . $startDate . ' s/d ' . $endDate)
@section('report-title', 'LAPORAN PENDAPATAN OPERASIONAL AGEN')
@section('page-size', 'A4 landscape')

@section('content')
<div class="section-header">1. Rekapitulasi Pendapatan Per Bulan-Tahun</div>
<table class="data-table">
    <thead>
        <tr>
            <th style="width: 35px;" class="text-center">No</th>
            <th>Bulan - Tahun</th>
            <th class="text-end" style="width: 200px;">{{ ($cfg['basis'] ?? '') === 'grand_total' ? 'Grand Total PL (Rp)' : 'Komisi PL (Discount Charge) (Rp)' }}</th>
            <th class="text-end" style="width: 200px;">Transfer Komisi Bulanan (Rp)</th>
            <th class="text-end" style="width: 200px;">Grand Pendapatan (Rp)</th>
        </tr>
    </thead>
    <tbody>
        @forelse($rekaps as $idx => $row)
        <tr>
            <td class="text-center">{{ $idx + 1 }}</td>
            <td class="fw-bold">{{ $row['bulan_tahun'] }}</td>
            <td class="text-end" style="white-space: nowrap;">Rp {{ number_format($row['komisi_pl'], 2, ',', '.') }}</td>
            <td class="text-end" style="white-space: nowrap;">Rp {{ number_format($row['transfer_komisi'], 2, ',', '.') }}</td>
            <td class="text-end fw-bold text-primary" style="white-space: nowrap;">Rp {{ number_format($row['grand_pendapatan'], 2, ',', '.') }}</td>
        </tr>
        @empty
        <tr>
            <td colspan="5" class="text-center" style="color: #5B6672; padding: 12px;">Tidak ada data pendapatan pada rentang tanggal ini.</td>
        </tr>
        @endforelse
    </tbody>
    <tfoot>
        <tr>
            <td colspan="2" class="text-end fw-bold">GRAND TOTAL:</td>
            <td class="text-end fw-bold" style="white-space: nowrap;">Rp {{ number_format($totals['total_komisi_pl'] ?? 0, 2, ',', '.') }}</td>
            <td class="text-end fw-bold" style="white-space: nowrap;">Rp {{ number_format($totals['total_transfer_komisi'] ?? 0, 2, ',', '.') }}</td>
            <td class="text-end fw-bold text-primary" style="white-space: nowrap;">Rp {{ number_format($totals['total_grand_pendapatan'] ?? 0, 2, ',', '.') }}</td>
        </tr>
    </tfoot>
</table>

<div style="background-color: #F8F9FA; border: 1px solid #D9DDE3; border-radius: 3px; padding: 6px 10px; margin-top: 10px; font-size: 8.5pt; color: #5B6672; line-height: 1.4;">
    <strong>Keterangan Rumus &amp; Konfigurasi:</strong><br>
    &bull; <strong>Formula:</strong> {{ $cfg['rumus_pendapatan'] ?? 'Grand Pendapatan = Komisi PL' }}<br>
    &bull; <strong>Status Opsi Komisi Bulanan:</strong> {{ !empty($cfg['include_komisi']) ? 'AKTIF (Transfer komisi bulanan ikut dijumlahkan ke Grand Pendapatan dan Laba Bersih).' : 'NONAKTIF (Transfer komisi bulanan dicatat sebagai arsip/informasi dan tidak menambah Grand Pendapatan).' }}<br>
    &bull; <strong>Catatan:</strong> Transaksi Cashless adalah arsip dokumen dan tidak dihitung ke dalam Grand Pendapatan maupun Laba Bersih.
</div>
@endsection
