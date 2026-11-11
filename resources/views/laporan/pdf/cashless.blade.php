@extends('layouts.pdf')

@section('title', 'Laporan Cashless - ' . $startDate . ' s/d ' . $endDate)
@section('report-title', 'LAPORAN TRANSAKSI CASHLESS (ARSIP PER CONNOTE)')
@section('page-size', 'A4 landscape')

@section('styles')
<style>
    table.data-table-detail {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 12px;
        font-size: 8pt;
    }
    table.data-table-detail th, table.data-table-detail td {
        border: 1px solid #D9DDE3;
        padding: 4px 5px;
        vertical-align: middle;
    }
    table.data-table-detail th {
        background-color: #F4F5F7;
        color: #1F2933;
        font-weight: bold;
        font-size: 8.5pt;
        text-align: left;
    }
    table.data-table-detail tfoot th, table.data-table-detail tfoot td {
        background-color: #F8F9FA;
        font-weight: bold;
    }
    table.data-table-detail tr:nth-child(even) td {
        background-color: #FAFBFC;
    }
</style>
@endsection

@section('content')
<div style="background-color: #F8F9FA; border: 1px solid #D9DDE3; border-radius: 3px; padding: 6px 10px; margin-bottom: 12px; font-size: 8.5pt; color: #5B6672;">
    <strong>Catatan:</strong> Laporan cashless adalah arsip transaksi per connote dan tidak masuk perhitungan Laba Bersih maupun Grand Pendapatan.
</div>

<div class="section-header">1. Rincian Connote Cashless</div>
<table class="data-table-detail">
    <thead>
        <tr>
            <th style="width: 20px;" class="text-center">No</th>
            <th style="width: 60px;">Tanggal</th>
            <th style="width: 75px;">Cabang</th>
            <th style="width: 85px;">Merchant</th>
            <th style="width: 65px;">User Id</th>
            <th style="width: 80px;">Cnote No.</th>
            <th style="width: 30px;" class="text-center">Appr</th>
            <th style="width: 85px;" class="text-end">Cnote Amount</th>
            <th style="width: 45px;">Dest</th>
            <th style="width: 45px;">Services</th>
            <th style="width: 85px;" class="text-end">Goods Val</th>
            <th>Keterangan</th>
        </tr>
    </thead>
    <tbody>
        @forelse($details as $idx => $row)
        <tr>
            <td class="text-center">{{ $idx + 1 }}</td>
            <td class="nowrap">{{ $row['tanggal_cashless'] }}</td>
            <td>{{ $row['nama_cabang'] }}</td>
            <td>
                @if(!empty($row['is_summary']))
                    <em style="color: #5B6672;">(ringkasan)</em>
                @else
                    {{ $row['merchant'] }}
                @endif
            </td>
            <td>{{ $row['user_id_jne'] }}</td>
            <td>
                @if(!empty($row['is_summary']))
                    <em style="color: #5B6672;">(ringkasan)</em>
                @else
                    <span class="badge-code">{{ $row['cnote_no'] }}</span>
                @endif
            </td>
            <td class="text-center">{{ $row['approved'] ?? '-' }}</td>
            <td class="text-end nowrap" style="font-weight: bold; color: #1F2933;">
                Rp {{ number_format($row['cnote_amount'], 2, ',', '.') }}
            </td>
            <td>{{ $row['destination'] }}</td>
            <td>{{ $row['services'] }}</td>
            <td class="text-end nowrap">
                {{ $row['goods_val'] > 0 ? 'Rp ' . number_format($row['goods_val'], 2, ',', '.') : '-' }}
            </td>
            <td style="font-size: 7.5pt; color: #5B6672;">{{ $row['ket_cashless'] ?? '-' }}</td>
        </tr>
        @empty
        <tr>
            <td colspan="12" class="text-center" style="color: #5B6672; padding: 12px;">Tidak ada transaksi connote cashless pada rentang tanggal ini.</td>
        </tr>
        @endforelse
    </tbody>
    <tfoot>
        <tr>
            <td colspan="7" class="text-end fw-bold">GRAND TOTAL ({{ number_format($grandTotals['total_connote'] ?? 0, 0, ',', '.') }} CONNOTE):</td>
            <td class="text-end fw-bold text-dark nowrap">Rp {{ number_format($grandTotals['total_cnote_amount'] ?? 0, 2, ',', '.') }}</td>
            <td colspan="2"></td>
            <td class="text-end fw-bold nowrap">Rp {{ number_format($grandTotals['total_goods_val'] ?? 0, 2, ',', '.') }}</td>
            <td></td>
        </tr>
    </tfoot>
</table>

<div class="section-header">2. Rekapitulasi Per Bulan-Tahun</div>
<table class="data-table">
    <thead>
        <tr>
            <th style="width: 25px;" class="text-center">No</th>
            <th>Bulan - Tahun</th>
            <th class="text-center" style="width: 110px;">Jumlah Dokumen</th>
            <th class="text-center" style="width: 110px;">Total Connote</th>
            <th class="text-end" style="width: 140px;">Total Cnote Amount</th>
            <th class="text-end" style="width: 140px;">Total Goods Val</th>
        </tr>
    </thead>
    <tbody>
        @forelse($rekaps as $idx => $rk)
        <tr>
            <td class="text-center">{{ $idx + 1 }}</td>
            <td class="fw-bold">{{ $rk['bulan_tahun'] }}</td>
            <td class="text-center">{{ $rk['jumlah_trx'] }} dok</td>
            <td class="text-center">{{ number_format($rk['sum_connote'], 0, ',', '.') }}</td>
            <td class="text-end nowrap">Rp {{ number_format($rk['sum_cnote_amount'], 2, ',', '.') }}</td>
            <td class="text-end nowrap">Rp {{ number_format($rk['sum_goods_val'], 2, ',', '.') }}</td>
        </tr>
        @empty
        <tr>
            <td colspan="6" class="text-center" style="color: #5B6672; padding: 10px;">Tidak ada data rekapitulasi.</td>
        </tr>
        @endforelse
    </tbody>
    <tfoot>
        <tr>
            <td colspan="2" class="text-end fw-bold">TOTAL REKAPITULASI:</td>
            <td class="text-center fw-bold">{{ array_sum(array_column($rekaps, 'jumlah_trx')) }} dok</td>
            <td class="text-center fw-bold">{{ number_format(array_sum(array_column($rekaps, 'sum_connote')), 0, ',', '.') }}</td>
            <td class="text-end fw-bold text-dark nowrap">Rp {{ number_format(array_sum(array_column($rekaps, 'sum_cnote_amount')), 2, ',', '.') }}</td>
            <td class="text-end fw-bold nowrap">Rp {{ number_format(array_sum(array_column($rekaps, 'sum_goods_val')), 2, ',', '.') }}</td>
        </tr>
    </tfoot>
</table>
@endsection
