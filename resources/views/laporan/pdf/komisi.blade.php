@extends('layouts.pdf')

@section('title', 'Laporan Komisi Bulanan - ' . $startDate . ' s/d ' . $endDate)
@section('report-title', 'LAPORAN KOMISI BULANAN')
@section('page-size', 'A4 landscape')

@section('content')
@php
    $sumNominal = array_sum(array_column($details, 'nominal'));
@endphp

<div class="section-header">1. Rincian Riwayat Transfer Komisi</div>
<table class="data-table">
    <thead>
        <tr>
            <th style="width: 25px;" class="text-center">No</th>
            <th style="width: 100px;">Kode Trx CL</th>
            <th style="width: 90px;">Cabang</th>
            <th style="width: 75px;">Tanggal Transfer</th>
            <th class="text-end" style="width: 110px;">Nominal (Rp)</th>
            <th>Keterangan Transfer</th>
        </tr>
    </thead>
    <tbody>
        @forelse($details as $idx => $row)
        <tr>
            <td class="text-center">{{ $idx + 1 }}</td>
            <td><span class="badge-code">{{ $row['kode_trx_cl'] }}</span></td>
            <td>{{ $row['nama_cabang'] }}</td>
            <td>{{ $row['tanggal_tf'] }}</td>
            <td class="text-end fw-medium">Rp {{ number_format($row['nominal'], 2, ',', '.') }}</td>
            <td>{{ $row['ket_trx_cl'] ?? '-' }}</td>
        </tr>
        @empty
        <tr>
            <td colspan="6" class="text-center" style="color: #5B6672; padding: 12px;">Tidak ada riwayat transfer komisi pada rentang tanggal ini.</td>
        </tr>
        @endforelse
    </tbody>
    <tfoot>
        <tr>
            <td colspan="4" class="text-end fw-bold">TOTAL DETAIL:</td>
            <td class="text-end fw-bold">Rp {{ number_format($sumNominal, 2, ',', '.') }}</td>
            <td></td>
        </tr>
    </tfoot>
</table>

<div class="section-header">2. Rekapitulasi Komisi Bulanan Per Tahun</div>
<table class="data-table">
    <thead>
        <tr>
            <th style="width: 140px;">Bulan-Tahun</th>
            <th class="text-end" style="width: 130px;">Komisi menurut sistem (Rp)</th>
            <th class="text-end" style="width: 130px;">Transfer masuk (Rp)</th>
            <th class="text-end" style="width: 140px;">Grand Pendapatan (Rp)</th>
        </tr>
    </thead>
    <tbody>
        @forelse($rekaps as $rk)
        <tr>
            <td class="fw-bold">{{ $rk['bulan_tahun'] }}</td>
            <td class="text-end" style="white-space: nowrap;">Rp {{ number_format($rk['komisi_sistem'], 2, ',', '.') }}</td>
            <td class="text-end" style="white-space: nowrap;">Rp {{ number_format($rk['transfer_masuk'], 2, ',', '.') }}</td>
            <td class="text-end fw-bold text-primary" style="white-space: nowrap;">Rp {{ number_format($rk['grand_pendapatan'], 2, ',', '.') }}</td>
        </tr>
        @empty
        <tr>
            <td colspan="4" class="text-center" style="color: #5B6672; padding: 10px;">Tidak ada data rekapitulasi.</td>
        </tr>
        @endforelse
    </tbody>
    <tfoot>
        @php
            $totKomisi = array_sum(array_column($rekaps, 'komisi_sistem'));
            $totTransfer = array_sum(array_column($rekaps, 'transfer_masuk'));
            $totGrand = array_sum(array_column($rekaps, 'grand_pendapatan'));
        @endphp
        <tr>
            <td class="text-end fw-bold">TOTAL REKONSILIASI:</td>
            <td class="text-end fw-bold" style="white-space: nowrap;">Rp {{ number_format($totKomisi, 2, ',', '.') }}</td>
            <td class="text-end fw-bold" style="white-space: nowrap;">Rp {{ number_format($totTransfer, 2, ',', '.') }}</td>
            <td class="text-end fw-bold text-primary" style="white-space: nowrap;">Rp {{ number_format($totGrand, 2, ',', '.') }}</td>
        </tr>
    </tfoot>
</table>

<div style="margin-top: 10px; font-size: 8.5pt; color: #5B6672; line-height: 1.4;">
    <strong>Keterangan:</strong> Komisi menurut sistem = total Discount Charge Packing List. Transfer masuk = uang yang dicatat sebagai Komisi Bulanan.<br>
    <strong>Grand Pendapatan:</strong> Komisi menurut sistem @if(config('laporan.laba_include_komisi_bulanan')) + Transfer masuk (Opsi Komisi Bulanan: AKTIF) @else (Opsi Komisi Bulanan: NONAKTIF; Transfer masuk tidak menambah pendapatan) @endif.
    @if(($lag ?? 0) > 0)
    <br><span style="color: #1F4E79;">* Komisi menurut sistem dihitung dari Packing List {{ $lag }} bulan sebelumnya.</span>
    @endif
</div>
@endsection
