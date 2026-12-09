@extends('layouts.app')

@section('title', 'Backup & Restore Database')
@section('breadcrumb_group', 'Sistem')
@section('breadcrumb_page', 'Backup & Restore')

@section('content')
<div class="page-header mb-4">
    <div>
        <h1 class="page-title">Backup &amp; Restore Database</h1>
        <p class="page-subtitle">Cadangkan data keuangan secara berkala ke penyimpanan luar atau pulihkan dari file cadangan SQLite.</p>
    </div>
</div>

<!-- Ringkasan Status Database -->
<div class="card-app mb-4">
    <div class="card-header py-2 px-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span class="fw-semibold text-dark" style="font-size: 13px;">Status Database Aktif</span>
        <span class="badge bg-light text-dark border fw-medium">
            Engine: {{ strtoupper($driver) }}
            @if($dbSizeBytes !== null)
                &middot; {{ number_format($dbSizeBytes / 1024, 1, ',', '.') }} KB
            @endif
        </span>
    </div>
    <div class="card-body p-3">
        <div class="row g-2">
            @foreach($ringkasan as $label => $jumlah)
            <div class="col-6 col-md-3">
                <div class="border rounded p-2 bg-light">
                    <div class="text-secondary" style="font-size: 11px;">{{ $label }}</div>
                    <div class="fw-semibold text-dark tabular-nums" style="font-size: 16px;">{{ number_format($jumlah, 0, ',', '.') }}</div>
                </div>
            </div>
            @endforeach
        </div>
    </div>
</div>

<div class="row g-4">
    <!-- Panel Unduh Backup -->
    <div class="col-12 col-lg-6">
        <div class="card-app h-100">
            <div class="card-header py-2 px-3">
                <span class="fw-semibold text-dark" style="font-size: 13px;">Unduh Cadangan Database (Backup)</span>
            </div>
            <div class="card-body p-3 d-flex flex-column justify-content-between">
                <div>
                    <p class="small text-secondary mb-3">
                        Sistem akan menghasilkan satu berkas cadangan utuh berformat <code>.sqlite</code> berisi seluruh data master, akun pengguna, transaksi Packing List, Cashless, Biaya Operasional, dan Komisi Bulanan.
                    </p>
                    <div class="border rounded p-2 bg-light small text-secondary mb-3">
                        Simpan file hasil unduhan di tempat terpisah (misalnya flashdisk atau Google Drive) setiap akhir pekan atau akhir bulan.
                    </div>
                </div>
                <form action="{{ route('pengaturan.backup.download') }}" method="POST">
                    @csrf
                    <button type="submit" class="btn btn-primary btn-sm px-4">
                        <i class="bi bi-download me-1"></i> Unduh Backup (.sqlite)
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Panel Pulihkan Backup -->
    <div class="col-12 col-lg-6">
        <div class="card-app h-100">
            <div class="card-header py-2 px-3">
                <span class="fw-semibold text-dark" style="font-size: 13px;">Pulihkan Database (Restore)</span>
            </div>
            <div class="card-body p-3">
                <p class="small text-secondary mb-3">
                    Unggah file cadangan <code>.sqlite</code> yang pernah diunduh sebelumnya. Seluruh data saat ini akan diganti dengan isi file cadangan tersebut. Sebelum menimpa, sistem otomatis membuat salinan pengaman lokal.
                </p>

                <form action="{{ route('pengaturan.backup.restore') }}" method="POST" enctype="multipart/form-data" id="formRestoreDb">
                    @csrf
                    <div class="mb-3">
                        <label for="inputBackupFile" class="form-label small fw-semibold text-dark">
                            File Cadangan (.sqlite) <span class="text-danger">*</span>
                        </label>
                        <input type="file" class="form-control form-control-sm @error('backup_file') is-invalid @enderror"
                               id="inputBackupFile" name="backup_file" accept=".sqlite,.db" required>
                        @error('backup_file')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                        <div class="form-text small text-secondary" style="font-size: 11px;">
                            Hanya menerima file database SQLite 3 resmi dari sistem ini (maksimal 50 MB).
                        </div>
                    </div>

                    <div class="form-check mb-3">
                        <input class="form-check-input @error('konfirmasi_restore') is-invalid @enderror"
                               type="checkbox" value="1" id="checkKonfirmasiRestore" name="konfirmasi_restore" required>
                        <label class="form-check-label small text-dark" for="checkKonfirmasiRestore">
                            Saya memahami bahwa data aktif saat ini akan digantikan oleh isi file cadangan.
                        </label>
                        @error('konfirmasi_restore')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <button type="submit" class="btn btn-outline-danger btn-sm px-4" id="btnSubmitRestore">
                        <i class="bi bi-arrow-counterclockwise me-1"></i> Pulihkan Database
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

@if(!empty($safetyBackups))
<div class="card-app mt-4">
    <div class="card-header py-2 px-3">
        <span class="fw-semibold text-dark" style="font-size: 13px;">Riwayat Salinan Pengaman Otomatis (Pra-Restore)</span>
    </div>
    <div class="table-responsive">
        <table class="table table-app align-middle mb-0">
            <thead>
                <tr>
                    <th>Nama File</th>
                    <th>Waktu Pembuatan</th>
                    <th class="text-end">Ukuran</th>
                </tr>
            </thead>
            <tbody>
                @foreach($safetyBackups as $sb)
                <tr>
                    <td class="font-monospace small">{{ $sb['name'] }}</td>
                    <td class="tabular-nums small text-secondary">{{ $sb['time'] }} WIB</td>
                    <td class="text-end tabular-nums small">{{ number_format($sb['size'] / 1024, 1, ',', '.') }} KB</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const formRestore = document.getElementById('formRestoreDb');
    const btnRestore = document.getElementById('btnSubmitRestore');
    if (formRestore && btnRestore) {
        formRestore.addEventListener('submit', function (e) {
            if (!confirm('Yakin ingin memulihkan database dari file cadangan ini? Data saat ini akan diganti.')) {
                e.preventDefault();
                return;
            }
            btnRestore.disabled = true;
            btnRestore.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Memulihkan...';
        });
    }
});
</script>
@endpush
