@extends('layouts.app')

@section('title', 'Transaksi Packing List')

@section('content')
<div class="page-header d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="page-title">Transaksi Packing List</h1>
        <p class="page-subtitle">Pencatatan kiriman harian, omset penjualan bruto, dan komisi agen.</p>
    </div>
    <div>
        <span class="text-secondary small fw-medium">
            Akses: {{ auth()->user()->isOwner() ? 'Owner (Semua Cabang)' : 'Admin (' . (auth()->user()->cabang ? auth()->user()->cabang->nama_cabang : auth()->user()->id_cab) . ')' }}
        </span>
    </div>
</div>

@if(auth()->user() && auth()->user()->isAdmin())
<!-- =========================================================================
     PANEL INPUT ADMIN: EKSTRAKSI PDF SAJA (BAGIAN D.6)
     ========================================================================= -->
<div class="card-app mb-4">
    <div class="card-header py-2 px-3">
        <span class="fw-semibold text-dark" style="font-size: 13px;">Input Transaksi Packing List dari PDF</span>
    </div>
    <div class="card-body p-3 p-md-4">
        <div class="card border mb-3 bg-light">
            <div class="card-body p-3">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <div>
                        <span class="fw-semibold text-dark small">Upload Dokumen PDF</span>
                        <span class="text-secondary small ms-2 d-none d-md-inline">Satu-satunya cara Admin memasukkan data Packing List adalah melalui upload PDF resmi JNE. File PDF tidak disimpan di server.</span>
                    </div>
                    <div>
                        <input type="file" id="pdfUploadInputPL" accept="application/pdf" class="d-none">
                        <button type="button" class="btn btn-primary btn-sm px-3" id="btnPilihPdfPL">
                            <i class="bi bi-file-earmark-pdf me-1"></i> Pilih PDF
                        </button>
                    </div>
                </div>
                <div class="text-secondary small mt-1 d-md-none">
                    Satu-satunya cara Admin memasukkan data Packing List adalah melalui upload PDF resmi JNE. File PDF tidak disimpan di server.
                </div>
                <div id="ekstraksiAlertContainerPL" class="mt-2 d-none"></div>
            </div>
        </div>

        <!-- PRATINJAU READ-ONLY DATA HASIL EKSTRAKSI ADMIN (BAGIAN D.6) -->
        <div id="adminPreviewContainerPL" class="card border rounded bg-white p-3 d-none">
            <div class="d-flex justify-content-between align-items-center border-bottom pb-2 mb-3">
                <span class="fw-semibold text-dark" style="font-size: 13px;">Pratinjau Hasil Ekstraksi PDF</span>
                <span class="badge bg-secondary-subtle text-secondary border font-monospace" id="adminPreviewNamaFile"></span>
            </div>

            <!-- Pesan Blokir Admin (jika ada kondisi D.5) -->
            <div id="adminBlockingAlertPL" class="d-none mb-3"></div>

            <div class="row g-3">
                <div class="col-12 col-md-3">
                    <div class="small text-secondary">No. PL JNE:</div>
                    <div class="fw-bold font-monospace text-dark" id="adminPreviewNoPl">-</div>
                </div>
                <div class="col-12 col-md-3">
                    <div class="small text-secondary">Tanggal PL:</div>
                    <div class="fw-semibold text-dark tabular-nums" id="adminPreviewTanggal">-</div>
                </div>
                <div class="col-12 col-md-3">
                    <div class="small text-secondary">Cabang:</div>
                    <div class="fw-semibold text-dark">{{ auth()->user()->cabang ? auth()->user()->cabang->nama_cabang : auth()->user()->id_cab }}</div>
                </div>
                <div class="col-12 col-md-3">
                    <div class="small text-secondary">Jumlah Paket:</div>
                    <div class="fw-bold text-dark tabular-nums" id="adminPreviewPaket">-</div>
                </div>

                <div class="col-12 col-md-3">
                    <div class="small text-secondary">Total Bruto:</div>
                    <div class="fw-bold text-dark tabular-nums" id="adminPreviewTotal">Rp 0,00</div>
                </div>
                <div class="col-12 col-md-3">
                    <div class="small text-secondary">e-Voucher:</div>
                    <div class="fw-semibold text-secondary tabular-nums" id="adminPreviewEVoucher">Rp 0,00</div>
                </div>
                <div class="col-12 col-md-3">
                    <div class="small text-secondary">Discount Charge:</div>
                    <div class="fw-semibold text-secondary tabular-nums" id="adminPreviewDiscount">Rp 0,00</div>
                </div>
                <div class="col-12 col-md-3">
                    <div class="small text-secondary">Grand Total:</div>
                    <div class="fw-bold text-primary tabular-nums" id="adminPreviewGrandTotal">Rp 0,00</div>
                </div>
            </div>

            <!-- Peringatan Non-Blocking (Disimpan ke Catatan Ekstraksi) -->
            <div id="adminWarningAlertPL" class="d-none mt-3"></div>

            <div class="d-flex justify-content-end gap-2 mt-4 pt-2 border-top">
                <button type="button" class="btn btn-outline-secondary btn-sm px-3" id="btnAdminBatalPL">
                    Batal / Upload Ulang
                </button>
                <button type="button" class="btn btn-primary btn-sm px-4" id="btnAdminSimpanPL">
                    Simpan Transaksi
                </button>
            </div>
        </div>
    </div>
</div>
@else
<!-- =========================================================================
     FORM INPUT TRANSAKSI PACKING LIST (OWNER)
     ========================================================================= -->
<div class="card-app mb-4">
    <div class="card-header py-2 px-3">
        <span class="fw-semibold text-dark" style="font-size: 13px;">Input Transaksi Baru</span>
    </div>
    <div class="card-body p-3 p-md-4">
        <!-- PANEL EKSTRAKSI PDF (BAGIAN D) -->
        <div class="card border mb-3 bg-light">
            <div class="card-body p-3">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <div>
                        <span class="fw-semibold text-dark small">Isi dari PDF</span>
                        <span class="text-secondary small ms-2 d-none d-md-inline">Data hanya mengisi form. Periksa kembali sebelum menyimpan. File PDF tidak disimpan.</span>
                    </div>
                    <div>
                        <input type="file" id="pdfUploadInputPL" accept="application/pdf" class="d-none">
                        <button type="button" class="btn btn-outline-secondary btn-sm px-3" id="btnPilihPdfPL">
                            Pilih PDF
                        </button>
                    </div>
                </div>
                <div class="text-secondary small mt-1 d-md-none">
                    Data hanya mengisi form. Periksa kembali sebelum menyimpan. File PDF tidak disimpan.
                </div>
                <!-- AMBER ALERT PERSISTEN OWNER (BAGIAN C.1) -->
                <div id="ownerAmberAlertContainerPL" class="mt-2 d-none"></div>
                <div id="ekstraksiAlertContainerPL" class="mt-2 d-none"></div>
            </div>
        </div>

        <form id="packingListForm" novalidate>
            <input type="hidden" id="inputKodeTrxPL" value="{{ $nextCode ?? 'PL-' . date('Ymd') . '-001' }}">
            <div class="row g-3">
                <!-- Kolom Kiri: Informasi Dokumen -->
                <div class="col-12 col-lg-6">
                    <div class="p-3 border rounded bg-white h-100">
                        <div class="fw-semibold text-secondary small text-uppercase mb-3" style="letter-spacing: 0.5px; font-size: 11px;">
                            Informasi Dokumen
                        </div>

                        <div class="row g-2">
                            <!-- No. PL JNE (3 Bagian) -->
                            <div class="col-12 mb-2">
                                <label for="inputNoPlNomor" class="form-label small fw-semibold text-dark">
                                    No. PL JNE <span class="text-danger">*</span>
                                </label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light text-secondary font-monospace fw-bold">PL/</span>
                                    <input type="text" class="form-control font-monospace text-center" id="inputNoPlKode" style="max-width: 65px;" value="17" maxlength="3" pattern="\d{1,3}" placeholder="17" title="Kode (maks 3 digit)" required>
                                    <span class="input-group-text bg-light text-secondary font-monospace fw-bold">/</span>
                                    <input type="text" class="form-control font-monospace" id="inputNoPlNomor" maxlength="10" placeholder="10 digit nomor urut" inputmode="numeric" title="Nomor harus 10 digit angka" required>
                                </div>
                                <div id="noPlJneFeedback" class="text-danger small mt-1 d-none"></div>
                            </div>

                            <!-- Cabang (Owner Wajib Pilih Manual, BAGIAN C.1) -->
                            <div class="col-12 col-sm-6 mb-2">
                                <label for="inputCabangPL" class="form-label small fw-semibold text-dark">
                                    Cabang <span class="text-danger">*</span>
                                </label>
                                <select class="form-select" id="inputCabangPL" data-field-name="Cabang" required>
                                    <option value="">-- Pilih Cabang --</option>
                                    @foreach($cabangs as $cab)
                                    <option value="{{ $cab->id_cab }}">{{ $cab->nama_cabang }} ({{ $cab->id_cab }})</option>
                                    @endforeach
                                </select>
                            </div>

                            <!-- Tanggal PL -->
                            <div class="col-12 col-sm-6 mb-2">
                                <label for="inputTanggalPL" class="form-label small fw-semibold text-dark">
                                    Tanggal PL <span class="text-danger">*</span>
                                </label>
                                <input type="text" class="form-control datepicker" id="inputTanggalPL" data-field-name="Tanggal PL" placeholder="dd-mm-yyyy" value="{{ date('d-m-Y') }}" required>
                            </div>

                            <!-- Jumlah Paket -->
                            <div class="col-12 col-sm-6 mb-2">
                                <label for="inputJumlahPaket" class="form-label small fw-semibold text-dark">
                                    Jumlah Paket <span class="text-danger">*</span>
                                </label>
                                <input type="number" min="0" inputmode="numeric" class="form-control numeric-int-only tabular-nums" id="inputJumlahPaket" data-field-name="Jumlah Paket" placeholder="0" required>
                            </div>

                            <!-- Agent Name (Owner Only, BAGIAN B.4) -->
                            <div class="col-12 col-sm-6 mb-2">
                                <label for="inputAgentName" class="form-label small fw-semibold text-dark">
                                    Agent Name <span class="text-muted fw-normal">(Opsional)</span>
                                </label>
                                <input type="text" class="form-control" id="inputAgentName" maxlength="100" placeholder="Nama Agen">
                            </div>

                            <!-- Nama File PDF (Owner, BAGIAN B.4) -->
                            <div class="col-12 mb-2">
                                <label for="inputNamaFilePdf" class="form-label small fw-semibold text-dark">
                                    Nama File PDF <span class="text-muted fw-normal">(Opsional)</span>
                                </label>
                                <input type="text" class="form-control font-monospace" id="inputNamaFilePdf" maxlength="255" placeholder="Contoh: PL 4621.pdf">
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Kolom Kanan: Rincian Keuangan -->
                <div class="col-12 col-lg-6">
                    <div class="p-3 border rounded bg-white h-100">
                        <div class="fw-semibold text-secondary small text-uppercase mb-3" style="letter-spacing: 0.5px; font-size: 11px;">
                            Rincian Keuangan
                        </div>

                        <div class="row g-2">
                            <!-- 1. Total Bruto -->
                            <div class="col-12 col-sm-6 mb-2">
                                <label for="inputTotalPL" class="form-label small fw-semibold text-dark">
                                    Total Penjualan Bruto <span class="text-danger">*</span>
                                </label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light text-secondary small">Rp</span>
                                    <input type="text" inputmode="numeric" class="form-control rupiah-input text-end tabular-nums" id="inputTotalPL" data-field-name="Total Penjualan" placeholder="0,00" required>
                                </div>
                            </div>

                            <!-- 2. e-Voucher -->
                            <div class="col-12 col-sm-6 mb-2">
                                <label for="inputEVoucherPL" class="form-label small fw-semibold text-dark">
                                    e-Voucher
                                </label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light text-secondary small">Rp</span>
                                    <input type="text" inputmode="numeric" class="form-control rupiah-input text-end tabular-nums" id="inputEVoucherPL" data-field-name="e-Voucher" placeholder="0,00" value="0,00">
                                </div>
                            </div>

                            <!-- 3. Discount Charge -->
                            <div class="col-12 col-sm-6 mb-2">
                                <label for="inputDiscountChargePL" class="form-label small fw-semibold text-dark">
                                    Discount Charge (Komisi) <span class="text-danger">*</span>
                                </label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light text-secondary small">Rp</span>
                                    <input type="text" inputmode="numeric" class="form-control rupiah-input text-end tabular-nums" id="inputDiscountChargePL" data-field-name="Discount Charge" placeholder="0,00" required>
                                </div>
                            </div>

                            <!-- 4. Grand Total -->
                            <div class="col-12 col-sm-6 mb-2">
                                <label for="inputGrandTotalPL" class="form-label small fw-semibold text-dark">
                                    Grand Total (Setoran)
                                </label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light text-secondary small">Rp</span>
                                    <input type="text" class="form-control bg-light fw-bold text-end tabular-nums text-primary" id="inputGrandTotalPL" placeholder="0,00" readonly>
                                </div>
                            </div>
                        </div>

                        <div class="form-text small text-secondary mt-1" style="font-size: 11px;">
                            Grand Total = Total - e-Voucher - Discount Charge
                        </div>
                    </div>
                </div>

                <!-- Keterangan Transaksi -->
                <div class="col-12">
                    <label for="inputKetTrxPL" class="form-label small fw-semibold text-dark">
                        Keterangan Transaksi <span class="text-muted fw-normal">(Opsional)</span>
                    </label>
                    <input type="text" class="form-control" id="inputKetTrxPL" data-field-name="Keterangan" placeholder="Catatan transaksi kiriman harian (opsional)">
                </div>

                <!-- Tombol Aksi -->
                <div class="col-12 d-flex justify-content-end gap-2 pt-2">
                    <button type="reset" class="btn btn-outline-secondary btn-sm px-3" id="btnResetPL">
                        Reset
                    </button>
                    <button type="submit" class="btn btn-primary btn-sm px-4">
                        Simpan Transaksi
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>
@endif

<!-- =========================================================================
     TABEL DATA TRANSAKSI PACKING LIST (BAGIAN B.5 & C.3)
     ========================================================================= -->
<div class="card-app mb-4">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2 py-2 px-3">
        <span class="fw-semibold text-dark" style="font-size: 13px;">Daftar Transaksi Packing List</span>
        <div class="d-flex align-items-center flex-wrap gap-2 gap-md-3">
            @if(auth()->user() && auth()->user()->isOwner())
            <div class="form-check form-switch mb-0">
                <input class="form-check-input" type="checkbox" id="filterHanyaCatatanPL">
                <label class="form-check-label small text-secondary" for="filterHanyaCatatanPL">Hanya yang ada catatan</label>
            </div>
            @endif
            <div class="input-group input-group-sm" style="width: auto;">
                <span class="input-group-text bg-white border-end-0 text-secondary" title="Filter Bulan"><i class="bi bi-calendar3"></i></span>
                <select class="form-select form-select-sm border-start-0 ps-1" id="filterBulanPL" aria-label="Filter Bulan" style="min-width: 145px;">
                    <option value="">Semua Bulan</option>
                    @foreach($daftarBulan ?? [] as $bulanVal => $bulanLabel)
                        <option value="{{ $bulanVal }}" {{ ($selectedBulan ?? '') === $bulanVal ? 'selected' : '' }}>{{ $bulanLabel }}</option>
                    @endforeach
                </select>
            </div>
            <div class="input-group input-group-sm" style="max-width: 250px;">
                <span class="input-group-text bg-white border-end-0 text-secondary"><i class="bi bi-search"></i></span>
                <input type="text" class="form-control border-start-0 ps-0" id="searchPLTable" placeholder="Cari no. PL, keterangan...">
            </div>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-app align-middle mb-0" id="plTable">
            <thead>
                <tr>
                    <th style="width: 45px;">No</th>
                    <th>No. PL JNE</th>
                    <th>Cabang</th>
                    <th>Tanggal</th>
                    <th class="text-end">Total Bruto</th>
                    <th class="text-end">e-Voucher</th>
                    <th class="text-end">Disc Charge</th>
                    <th class="text-end">Grand Total</th>
                    <th class="text-center">Paket</th>
                    @if(auth()->user() && auth()->user()->isOwner())
                    <th>Agent Name</th>
                    @endif
                    <th>Nama File PDF</th>
                    <th>Keterangan</th>
                    <th class="text-center" style="width: 90px;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @foreach($packingLists as $index => $pl)
                <tr data-id="{{ $pl->kode_trx_pl }}" data-has-catatan="{{ !empty($pl->catatan_ekstraksi) ? '1' : '0' }}" data-bulan="{{ \Carbon\Carbon::parse($pl->tanggal_pl)->format('Y-m') }}">
                    <td class="row-number text-secondary">{{ $index + 1 }}</td>
                    <td>
                        @if(!empty($pl->no_pl_jne))
                            <span class="font-monospace text-dark fw-medium">{{ $pl->no_pl_jne }}</span>
                        @else
                            <span class="font-monospace text-secondary small" title="Data lama (cadangan identitas)">{{ $pl->kode_trx_pl }}</span>
                        @endif
                    </td>
                    <td><span class="text-dark">{{ $pl->nama_cabang }}</span></td>
                    <td class="tabular-nums">{{ \Carbon\Carbon::parse($pl->tanggal_pl)->format('d-m-Y') }}</td>
                    <td class="text-end tabular-nums">Rp {{ number_format($pl->total, 2, ',', '.') }}</td>
                    <td class="text-end tabular-nums text-secondary">Rp {{ number_format($pl->e_voucher ?? 0, 2, ',', '.') }}</td>
                    <td class="text-end tabular-nums text-secondary">Rp {{ number_format($pl->discount_charge, 2, ',', '.') }}</td>
                    <td class="text-end tabular-nums fw-semibold text-dark">Rp {{ number_format($pl->grand_total, 2, ',', '.') }}</td>
                    <td class="text-center tabular-nums">{{ $pl->jumlah_paket }}</td>
                    @if(auth()->user() && auth()->user()->isOwner())
                    <td><span class="text-truncate d-inline-block text-dark" style="max-width: 120px;" title="{{ $pl->agent_name ?? '-' }}">{{ $pl->agent_name ?? '-' }}</span></td>
                    @endif
                    <td>
                        @if(!empty($pl->nama_file_pdf))
                            <span class="font-monospace small text-truncate d-inline-block text-secondary" style="max-width: 140px;" title="{{ $pl->nama_file_pdf }}" data-bs-toggle="tooltip">
                                <i class="bi bi-file-earmark-pdf me-1 text-danger"></i>{{ $pl->nama_file_pdf }}
                            </span>
                        @else
                            <span class="text-muted small">-</span>
                        @endif
                    </td>
                    <td>
                        <div class="d-flex flex-column gap-1">
                            <span class="text-truncate d-inline-block text-secondary" style="max-width: 140px;">{{ $pl->ket_trx_pl ?? '-' }}</span>
                            @if(!empty($pl->catatan_ekstraksi))
                                <span class="badge bg-warning text-dark text-wrap text-start small border" title="{{ $pl->catatan_ekstraksi }}" data-bs-toggle="tooltip" style="cursor: help; max-width: 160px; font-size: 10px;">
                                    <i class="bi bi-exclamation-triangle-fill me-1 text-warning-emphasis"></i>Ada catatan
                                </span>
                            @endif
                        </div>
                    </td>
                    <td class="text-center">
                        <div class="d-inline-flex gap-1 align-items-center">
                            @can('update', $pl)
                                <button type="button" class="btn btn-action-icon btn-outline-secondary btn-edit-pl"
                                        data-id="{{ $pl->kode_trx_pl }}"
                                        data-no-pl-jne="{{ $pl->no_pl_jne }}"
                                        data-id-cab="{{ $pl->id_cab }}"
                                        data-nama-cabang="{{ $pl->nama_cabang }}"
                                        data-tanggal="{{ \Carbon\Carbon::parse($pl->tanggal_pl)->format('d-m-Y') }}"
                                        data-total="{{ number_format($pl->total, 2, ',', '.') }}"
                                        data-discount-charge="{{ number_format($pl->discount_charge, 2, ',', '.') }}"
                                        data-e-voucher="{{ number_format($pl->e_voucher ?? 0, 2, ',', '.') }}"
                                        data-grand-total="{{ number_format($pl->grand_total, 2, ',', '.') }}"
                                        data-jumlah-paket="{{ $pl->jumlah_paket }}"
                                        data-agent-name="{{ $pl->agent_name ?? '' }}"
                                        data-nama-file-pdf="{{ $pl->nama_file_pdf ?? '' }}"
                                        data-ket="{{ $pl->ket_trx_pl ?? '' }}"
                                        data-update-url="{{ route('transaksi.packing-list.update', $pl->kode_trx_pl) }}"
                                        title="Ubah Transaksi PL"
                                        aria-label="Ubah Transaksi PL">
                                    <i class="bi bi-pencil"></i>
                                </button>
                            @endcan

                            @can('delete', $pl)
                                <button type="button" class="btn btn-action-icon btn-outline-danger btn-delete-row"
                                        data-id="{{ $pl->kode_trx_pl }}"
                                        data-delete-url="{{ route('transaksi.packing-list.destroy', $pl->kode_trx_pl) }}"
                                        data-item-name="{{ $pl->no_pl_jne ?: $pl->kode_trx_pl }} ({{ \Carbon\Carbon::parse($pl->tanggal_pl)->format('d-m-Y') }})"
                                        title="Hapus Transaksi PL"
                                        aria-label="Hapus Transaksi PL">
                                    <i class="bi bi-trash"></i>
                                </button>
                            @endcan

                            @cannot('update', $pl)
                                @cannot('delete', $pl)
                                    <span class="badge badge-locked" title="Admin tidak dapat mengubah atau menghapus transaksi.">Terkunci</span>
                                @endcannot
                            @endcannot
                        </div>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="card-footer bg-white border-top d-flex justify-content-between align-items-center py-2 px-3">
        <span class="text-secondary small">Total transaksi: <strong id="plCountBadge" class="text-dark">{{ count($packingLists) }}</strong></span>
    </div>
</div>

@if(auth()->user() && auth()->user()->isOwner())
<!-- =========================================================================
     MODAL EDIT PACKING LIST (KHUSUS OWNER)
     ========================================================================= -->
<div class="modal fade" id="modalEditPL" tabindex="-1" aria-labelledby="modalEditPLLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border">
            <div class="modal-header border-bottom py-3 px-4">
                <h5 class="modal-title fs-6 fw-semibold text-dark" id="modalEditPLLabel">
                    Ubah Transaksi Packing List
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <form id="formEditPL" novalidate>
                <div class="modal-body p-4">
                    <input type="hidden" id="editUpdateUrl" value="">
                    <input type="hidden" id="editKodeTrxPL" value="">
                    <div class="row g-3">
                        <!-- No. PL JNE (3 Bagian) -->
                        <div class="col-12 col-md-6">
                            <label class="form-label small fw-semibold text-dark">No. PL JNE <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text bg-light text-secondary font-monospace fw-bold">PL/</span>
                                <input type="text" class="form-control font-monospace text-center" id="editNoPlKode" style="max-width: 65px;" value="17" maxlength="3" pattern="\d{1,3}" placeholder="17">
                                <span class="input-group-text bg-light text-secondary font-monospace fw-bold">/</span>
                                <input type="text" class="form-control font-monospace" id="editNoPlNomor" maxlength="10" placeholder="10 digit nomor urut" inputmode="numeric">
                            </div>
                            <div id="editNoPlJneFeedback" class="text-danger small mt-1 d-none"></div>
                        </div>

                        <!-- Cabang -->
                        <div class="col-12 col-md-6">
                            <label class="form-label small fw-semibold text-dark">Cabang <span class="text-danger">*</span></label>
                            <select class="form-select" id="editIdCab" required>
                                @foreach($cabangs as $cab)
                                    <option value="{{ $cab->id_cab }}">{{ $cab->id_cab }} - {{ $cab->nama_cabang }}</option>
                                @endforeach
                            </select>
                        </div>

                        <!-- Tanggal PL -->
                        <div class="col-12 col-md-6">
                            <label class="form-label small fw-semibold text-dark">Tanggal PL <span class="text-danger">*</span></label>
                            <input type="text" class="form-control datepicker" id="editTanggalPL" placeholder="dd-mm-yyyy" required>
                        </div>

                        <!-- Jumlah Paket -->
                        <div class="col-12 col-md-6">
                            <label class="form-label small fw-semibold text-dark">Jumlah Paket <span class="text-danger">*</span></label>
                            <input type="number" min="0" class="form-control numeric-int-only tabular-nums" id="editJumlahPaket" required>
                        </div>

                        <!-- Agent Name (Owner, BAGIAN B.4) -->
                        <div class="col-12 col-md-6">
                            <label class="form-label small fw-semibold text-dark">Agent Name</label>
                            <input type="text" class="form-control" id="editAgentName" maxlength="100" placeholder="Nama Agen (opsional)">
                        </div>

                        <!-- Nama File PDF (Owner, BAGIAN B.4) -->
                        <div class="col-12 col-md-6">
                            <label class="form-label small fw-semibold text-dark">Nama File PDF</label>
                            <input type="text" class="form-control font-monospace" id="editNamaFilePdf" maxlength="255" placeholder="Contoh: PL 4621.pdf">
                        </div>

                        <!-- 1. Total (Rupiah) -->
                        <div class="col-12 col-md-6">
                            <label class="form-label small fw-semibold text-dark">Total Penjualan Bruto <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text bg-light text-secondary small">Rp</span>
                                <input type="text" inputmode="numeric" class="form-control rupiah-input text-end tabular-nums" id="editTotalPL" required>
                            </div>
                        </div>

                        <!-- 2. e-Voucher -->
                        <div class="col-12 col-md-6">
                            <label class="form-label small fw-semibold text-dark">e-Voucher</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light text-secondary small">Rp</span>
                                <input type="text" inputmode="numeric" class="form-control rupiah-input text-end tabular-nums" id="editEVoucherPL" value="0,00">
                            </div>
                        </div>

                        <!-- 3. Discount Charge -->
                        <div class="col-12 col-md-6">
                            <label class="form-label small fw-semibold text-dark">Discount Charge (Komisi) <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text bg-light text-secondary small">Rp</span>
                                <input type="text" inputmode="numeric" class="form-control rupiah-input text-end tabular-nums" id="editDiscountChargePL" required>
                            </div>
                        </div>

                        <!-- 4. Grand Total -->
                        <div class="col-12 col-md-6">
                            <label class="form-label small fw-semibold text-dark">Grand Total (Setoran)</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light text-secondary small">Rp</span>
                                <input type="text" class="form-control bg-light fw-bold text-end tabular-nums text-primary" id="editGrandTotalPL" readonly>
                            </div>
                        </div>

                        <!-- Keterangan -->
                        <div class="col-12">
                            <label class="form-label small fw-semibold text-dark">Keterangan Transaksi</label>
                            <input type="text" class="form-control" id="editKetTrxPL">
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-top py-2 px-4">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm px-4" id="btnUpdatePL">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const isUserAdmin = {{ auth()->user() && auth()->user()->isAdmin() ? 'true' : 'false' }};
        const parseFn = typeof window.parseRupiahToNumber === 'function'
            ? window.parseRupiahToNumber
            : (v) => parseFloat(String(v || '').replace(/\./g, '').replace(',', '.')) || 0;

        const formatFn = typeof window.formatNumberToRupiah === 'function'
            ? window.formatNumberToRupiah
            : (n) => (parseFloat(n) || 0).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

        const form = document.getElementById('packingListForm');
        const submitBtn = form ? form.querySelector('button[type="submit"]') : null;

        const modalEditEl = document.getElementById('modalEditPL');
        const modalEdit = modalEditEl ? new bootstrap.Modal(modalEditEl) : null;
        const formEdit = document.getElementById('formEditPL');
        const btnUpdatePL = document.getElementById('btnUpdatePL');

        // Filter Terpadu Tabel Packing List (Bulan + Hanya yang Ada Catatan + Pencarian)
        const filterHanyaCatatan = document.getElementById('filterHanyaCatatanPL');
        const filterBulan = document.getElementById('filterBulanPL');
        const searchPLTable = document.getElementById('searchPLTable');
        const plCountBadge = document.getElementById('plCountBadge');

        function applyPLTableFilters() {
            const table = document.getElementById('plTable');
            if (!table) return;

            const onlyCatatan = filterHanyaCatatan ? filterHanyaCatatan.checked : false;
            const selectedBulan = filterBulan ? filterBulan.value : '';
            const query = searchPLTable ? searchPLTable.value.toLowerCase().trim() : '';

            const rows = table.querySelectorAll('tbody tr[data-id]');
            let visibleCount = 0;

            rows.forEach(row => {
                const matchCatatan = !onlyCatatan || row.getAttribute('data-has-catatan') === '1';
                const matchBulan = !selectedBulan || row.getAttribute('data-bulan') === selectedBulan;
                const matchSearch = !query || row.textContent.toLowerCase().includes(query);

                if (matchCatatan && matchBulan && matchSearch) {
                    row.style.display = '';
                    visibleCount++;
                    const numCell = row.querySelector('.row-number');
                    if (numCell) {
                        numCell.textContent = visibleCount;
                    }
                } else {
                    row.style.display = 'none';
                }
            });

            if (plCountBadge) {
                plCountBadge.textContent = visibleCount;
            }

            let emptyMsgRow = table.querySelector('.empty-search-row');
            if (visibleCount === 0 && (rows.length > 0 || onlyCatatan || selectedBulan || query)) {
                if (!emptyMsgRow) {
                    emptyMsgRow = document.createElement('tr');
                    emptyMsgRow.className = 'empty-search-row text-center text-muted';
                    const colCount = table.querySelectorAll('thead th').length || 12;
                    emptyMsgRow.innerHTML = `<td colspan="${colCount}" class="py-4"><i class="bi bi-funnel me-2"></i>Tidak ada transaksi Packing List yang sesuai filter.</td>`;
                    table.querySelector('tbody').appendChild(emptyMsgRow);
                }
            } else if (emptyMsgRow) {
                emptyMsgRow.remove();
            }
        }

        if (filterHanyaCatatan) {
            filterHanyaCatatan.addEventListener('change', applyPLTableFilters);
        }

        if (filterBulan) {
            filterBulan.addEventListener('change', function () {
                const url = new URL(window.location.href);
                if (this.value) {
                    url.searchParams.set('bulan', this.value);
                } else {
                    url.searchParams.delete('bulan');
                }
                window.history.replaceState(null, '', url.toString());
                applyPLTableFilters();
            });
        }

        if (searchPLTable) {
            searchPLTable.addEventListener('input', applyPLTableFilters);
        }

        if (filterBulan && filterBulan.value) {
            applyPLTableFilters();
        }

        // Hitung Grand Total Input (Owner)
        function recalcInputGrandTotal() {
            const totalEl = document.getElementById('inputTotalPL');
            const discEl = document.getElementById('inputDiscountChargePL');
            const voucherEl = document.getElementById('inputEVoucherPL');
            const grandEl = document.getElementById('inputGrandTotalPL');
            if (!totalEl || !discEl || !grandEl) return;

            const t = parseFn(totalEl.value);
            const d = parseFn(discEl.value);
            const v = voucherEl ? parseFn(voucherEl.value) : 0;
            const gt = t - d - v;
            grandEl.value = formatFn(gt);
        }

        if (document.getElementById('inputTotalPL')) {
            document.getElementById('inputTotalPL').addEventListener('input', recalcInputGrandTotal);
            document.getElementById('inputEVoucherPL').addEventListener('input', recalcInputGrandTotal);
            document.getElementById('inputDiscountChargePL').addEventListener('input', recalcInputGrandTotal);
        }

        // Hitung Grand Total Edit (Owner)
        function recalcEditGrandTotal() {
            const totalEl = document.getElementById('editTotalPL');
            const discEl = document.getElementById('editDiscountChargePL');
            const voucherEl = document.getElementById('editEVoucherPL');
            const grandEl = document.getElementById('editGrandTotalPL');
            if (!totalEl || !discEl || !grandEl) return;

            const t = parseFn(totalEl.value);
            const d = parseFn(discEl.value);
            const v = voucherEl ? parseFn(voucherEl.value) : 0;
            const gt = t - d - v;
            grandEl.value = formatFn(gt);
        }

        if (document.getElementById('editTotalPL')) {
            document.getElementById('editTotalPL').addEventListener('input', recalcEditGrandTotal);
            document.getElementById('editEVoucherPL').addEventListener('input', recalcEditGrandTotal);
            document.getElementById('editDiscountChargePL').addEventListener('input', recalcEditGrandTotal);
        }

        // ==========================================
        // EKSTRAKSI PDF PACKING LIST
        // ==========================================
        let adminExtractionToken = null;
        const btnPilihPdfPL = document.getElementById('btnPilihPdfPL');
        const pdfUploadInputPL = document.getElementById('pdfUploadInputPL');
        const alertContainerPL = document.getElementById('ekstraksiAlertContainerPL');
        const ownerAmberAlertContainerPL = document.getElementById('ownerAmberAlertContainerPL');

        const adminPreviewContainerPL = document.getElementById('adminPreviewContainerPL');
        const adminBlockingAlertPL = document.getElementById('adminBlockingAlertPL');
        const adminWarningAlertPL = document.getElementById('adminWarningAlertPL');
        const btnAdminSimpanPL = document.getElementById('btnAdminSimpanPL');
        const btnAdminBatalPL = document.getElementById('btnAdminBatalPL');

        if (btnPilihPdfPL && pdfUploadInputPL) {
            btnPilihPdfPL.addEventListener('click', () => {
                pdfUploadInputPL.click();
            });

            pdfUploadInputPL.addEventListener('change', async function () {
                const file = this.files[0];
                if (!file) return;

                // Cek konfirmasi jika form Owner sudah terisi
                if (!isUserAdmin && form) {
                    const noPlVal = document.getElementById('inputNoPlNomor').value.trim();
                    const totalVal = parseFn(document.getElementById('inputTotalPL').value);
                    const paketVal = parseInt(document.getElementById('inputJumlahPaket').value) || 0;
                    if (noPlVal !== '' || totalVal > 0 || paketVal > 0) {
                        if (!confirm("Form sudah terisi. Timpa dengan data dari PDF?")) {
                            this.value = '';
                            return;
                        }
                    }
                }

                // Loading state
                btnPilihPdfPL.disabled = true;
                const origText = btnPilihPdfPL.textContent;
                btnPilihPdfPL.textContent = 'Memproses...';
                alertContainerPL.className = 'mt-2 d-none';
                alertContainerPL.innerHTML = '';
                if (ownerAmberAlertContainerPL) {
                    ownerAmberAlertContainerPL.className = 'mt-2 d-none';
                    ownerAmberAlertContainerPL.innerHTML = '';
                }

                const formData = new FormData();
                formData.append('file', file);

                try {
                    const response = await fetch("{{ route('transaksi.packing-list.ekstrak-pdf') }}", {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                            'Accept': 'application/json'
                        },
                        body: formData
                    });

                    const res = await response.json();

                    if (!response.ok || (res.galat && res.galat.length > 0)) {
                        const errors = res.galat || [res.message || 'Gagal mengekstrak file PDF.'];
                        alertContainerPL.className = 'alert alert-danger py-2 px-3 small mb-0 mt-2 border';
                        alertContainerPL.innerHTML = '<ul class="mb-0 ps-3">' + errors.map(e => `<li>${e}</li>`).join('') + '</ul>';
                        if (adminPreviewContainerPL) adminPreviewContainerPL.classList.add('d-none');
                    } else {
                        const data = res.data;

                        @if(auth()->user() && auth()->user()->isAdmin())
                            // JALUR ADMIN (BAGIAN D.6)
                            adminExtractionToken = res.token || null;

                            document.getElementById('adminPreviewNoPl').textContent = data.no_pl_jne || '-';
                            document.getElementById('adminPreviewTanggal').textContent = data.tanggal_pl || '-';
                            document.getElementById('adminPreviewPaket').textContent = data.jumlah_paket || '0';
                            document.getElementById('adminPreviewTotal').textContent = 'Rp ' + (data.total || '0,00');
                            document.getElementById('adminPreviewEVoucher').textContent = 'Rp ' + (data.e_voucher || '0,00');
                            document.getElementById('adminPreviewDiscount').textContent = 'Rp ' + (data.discount_charge || '0,00');
                            document.getElementById('adminPreviewGrandTotal').textContent = 'Rp ' + (data.grand_total || '0,00');
                            document.getElementById('adminPreviewNamaFile').textContent = data.nama_file_pdf || file.name;

                            // Evaluasi Kondisi Blokir Admin (BAGIAN D.5)
                            let blockingReason = null;
                            if (data.has_other_branch_conflict) {
                                blockingReason = `User Name JNE (${data.user_name_jne}) terdaftar sebagai milik cabang lain.`;
                            } else if (data.has_duplicate_in_doc) {
                                blockingReason = 'Terdapat nomor connote kembar di dalam dokumen PDF.';
                            } else if (res.peringatan && res.peringatan.some(p => p.includes('Nomor PL JNE ini sudah pernah diinput'))) {
                                blockingReason = 'Nomor PL JNE ini sudah pernah diinput di sistem.';
                            } else if (!data.jumlah_paket || parseInt(data.jumlah_paket) <= 0) {
                                blockingReason = 'Tidak ada connote yang dapat dikenali.';
                            }

                            if (blockingReason) {
                                adminBlockingAlertPL.className = 'alert alert-danger py-2 px-3 small mb-3 border';
                                adminBlockingAlertPL.innerHTML = `<strong>Dokumen Diblokir:</strong> Dokumen tidak dapat disimpan oleh Admin karena: ${blockingReason} Hubungi Owner.`;
                                adminBlockingAlertPL.classList.remove('d-none');
                                btnAdminSimpanPL.disabled = true;
                            } else {
                                adminBlockingAlertPL.classList.add('d-none');
                                btnAdminSimpanPL.disabled = false;
                            }

                            // Peringatan Non-Blocking
                            if (res.peringatan && res.peringatan.length > 0 && !blockingReason) {
                                adminWarningAlertPL.className = 'alert alert-warning py-2 px-3 small mt-3 mb-0 border';
                                adminWarningAlertPL.style.backgroundColor = '#FFF8E1';
                                adminWarningAlertPL.style.borderColor = '#FFE082';
                                adminWarningAlertPL.style.color = '#795548';
                                adminWarningAlertPL.innerHTML = '<strong>Peringatan Pengecekan Silang (akan disimpan ke catatan transaksi):</strong><ul class="mb-0 ps-3 mt-1">' + res.peringatan.map(p => `<li>${p}</li>`).join('') + '</ul>';
                                adminWarningAlertPL.classList.remove('d-none');
                            } else {
                                adminWarningAlertPL.classList.add('d-none');
                            }

                            adminPreviewContainerPL.classList.remove('d-none');
                        @else
                            // JALUR OWNER (BAGIAN B & C)
                            if (data) {
                                if (data.kode_prefix) document.getElementById('inputNoPlKode').value = data.kode_prefix;
                                if (data.nomor_urut) document.getElementById('inputNoPlNomor').value = data.nomor_urut;
                                if (data.tanggal_pl) {
                                    document.getElementById('inputTanggalPL').value = data.tanggal_pl;
                                    if (document.getElementById('inputTanggalPL')._flatpickr) {
                                        document.getElementById('inputTanggalPL')._flatpickr.setDate(data.tanggal_pl);
                                    }
                                }
                                if (data.jumlah_paket !== undefined) document.getElementById('inputJumlahPaket').value = data.jumlah_paket;
                                if (data.total) document.getElementById('inputTotalPL').value = data.total;
                                if (data.discount_charge) document.getElementById('inputDiscountChargePL').value = data.discount_charge;
                                if (data.e_voucher !== undefined) document.getElementById('inputEVoucherPL').value = data.e_voucher;

                                if (document.getElementById('inputAgentName')) {
                                    document.getElementById('inputAgentName').value = data.agent_name || '';
                                }
                                if (document.getElementById('inputNamaFilePdf')) {
                                    document.getElementById('inputNamaFilePdf').value = data.nama_file_pdf || file.name;
                                }

                                // BAGIAN C.1: Form Owner JANGAN memilih cabang otomatis (dibiarkan null)
                                const cabSelect = document.getElementById('inputCabangPL');
                                if (cabSelect) {
                                    cabSelect.value = '';
                                }

                                recalcInputGrandTotal();
                            }

                            // BAGIAN C.1: Amber Alert Persisten Owner
                            const userName = (data && data.user_name_jne) ? data.user_name_jne : 'tidak terbaca';
                            const agentName = (data && data.agent_name) ? data.agent_name : 'tidak terbaca';
                            if (ownerAmberAlertContainerPL) {
                                ownerAmberAlertContainerPL.className = 'alert alert-warning py-2 px-3 small mb-0 mt-2 border';
                                ownerAmberAlertContainerPL.style.backgroundColor = '#FFF8E1';
                                ownerAmberAlertContainerPL.style.borderColor = '#FFE082';
                                ownerAmberAlertContainerPL.style.color = '#795548';
                                ownerAmberAlertContainerPL.innerHTML = `<strong>Pemberitahuan Cabang:</strong> Cabang harus dipilih secara manual. Dokumen ini berasal dari User Name JNE: <strong>${userName}</strong> / Agent Name: <strong>${agentName}</strong>.`;
                                ownerAmberAlertContainerPL.classList.remove('d-none');
                            }

                            // Peringatan Pengecekan Silang Tambahan
                            if (res.peringatan && res.peringatan.length > 0) {
                                alertContainerPL.className = 'alert alert-warning py-2 px-3 small mb-0 mt-2 border';
                                alertContainerPL.style.backgroundColor = '#FFF8E1';
                                alertContainerPL.style.borderColor = '#FFE082';
                                alertContainerPL.style.color = '#795548';
                                alertContainerPL.innerHTML = '<strong>Peringatan Pengecekan Silang:</strong><ul class="mb-0 ps-3 mt-1">' + res.peringatan.map(p => `<li>${p}</li>`).join('') + '</ul>';
                                alertContainerPL.classList.remove('d-none');
                            }
                        @endif
                    }
                } catch (err) {
                    alertContainerPL.className = 'alert alert-danger py-2 px-3 small mb-0 mt-2 border';
                    alertContainerPL.textContent = 'Terjadi kesalahan jaringan atau server saat memproses PDF.';
                    alertContainerPL.classList.remove('d-none');
                } finally {
                    btnPilihPdfPL.disabled = false;
                    btnPilihPdfPL.textContent = origText;
                    pdfUploadInputPL.value = '';
                }
            });
        }

        // Action Batal Admin
        if (btnAdminBatalPL) {
            btnAdminBatalPL.addEventListener('click', () => {
                adminExtractionToken = null;
                if (adminPreviewContainerPL) adminPreviewContainerPL.classList.add('d-none');
                if (alertContainerPL) alertContainerPL.classList.add('d-none');
            });
        }

        // Action Simpan Admin (BAGIAN D.2-D.5)
        if (btnAdminSimpanPL) {
            btnAdminSimpanPL.addEventListener('click', async () => {
                if (!adminExtractionToken) {
                    alert('Token sesi ekstraksi tidak ditemukan. Unggah ulang PDF.');
                    return;
                }

                btnAdminSimpanPL.disabled = true;
                const origText = btnAdminSimpanPL.textContent;
                btnAdminSimpanPL.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Menyimpan...';

                try {
                    const response = await fetch("{{ route('transaksi.packing-list.simpan-dari-pdf') }}", {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                            'Accept': 'application/json'
                        },
                        body: JSON.stringify({ token: adminExtractionToken })
                    });

                    const res = await response.json();
                    if (response.ok && res.success) {
                        if (typeof showToastAlert === 'function') {
                            showToastAlert(res.message, 'success');
                        }
                        setTimeout(() => window.location.reload(), 400);
                    } else {
                        btnAdminSimpanPL.disabled = false;
                        btnAdminSimpanPL.textContent = origText;
                        const errMsg = res.message || 'Gagal menyimpan transaksi.';
                        alert(errMsg);
                    }
                } catch (err) {
                    btnAdminSimpanPL.disabled = false;
                    btnAdminSimpanPL.textContent = origText;
                    alert('Terjadi kesalahan koneksi atau server.');
                }
            });
        }

        // Setup handler input nomor & paste (BAGIAN B.2)
        function setupNoPlInputs(kodeInputId, nomorInputId, feedbackId) {
            const kodeInput = document.getElementById(kodeInputId);
            const nomorInput = document.getElementById(nomorInputId);
            const feedback = document.getElementById(feedbackId);

            if (!kodeInput || !nomorInput) return;

            kodeInput.addEventListener('input', function () {
                this.value = this.value.replace(/\D/g, '').slice(0, 3);
            });

            nomorInput.addEventListener('keypress', function (e) {
                if (!/\d/.test(e.key)) {
                    e.preventDefault();
                    return;
                }
                if (this.value.length >= 10 && this.selectionStart === this.selectionEnd) {
                    e.preventDefault();
                }
            });

            nomorInput.addEventListener('input', function () {
                this.value = this.value.replace(/\D/g, '').slice(0, 10);
                if (feedback) {
                    feedback.classList.add('d-none');
                    feedback.textContent = '';
                }
            });

            nomorInput.addEventListener('paste', function (e) {
                e.preventDefault();
                const pasted = ((e.clipboardData || window.clipboardData).getData('text') || '').trim();

                const fullMatch = pasted.match(/^PL\/(\d{1,3})\/(\d{10})$/i);
                if (fullMatch) {
                    kodeInput.value = fullMatch[1];
                    nomorInput.value = fullMatch[2];
                    if (feedback) {
                        feedback.classList.add('d-none');
                        feedback.textContent = '';
                    }
                    return;
                }

                if (!/^\d+$/.test(pasted) || pasted.length !== 10) {
                    const msg = 'Nomor harus 10 digit angka.';
                    if (feedback) {
                        feedback.textContent = msg;
                        feedback.classList.remove('d-none');
                    }
                    if (typeof showToastAlert === 'function') {
                        showToastAlert(msg, 'danger');
                    }
                    return;
                }

                nomorInput.value = pasted;
                if (feedback) {
                    feedback.classList.add('d-none');
                    feedback.textContent = '';
                }
            });
        }

        setupNoPlInputs('inputNoPlKode', 'inputNoPlNomor', 'noPlJneFeedback');
        setupNoPlInputs('editNoPlKode', 'editNoPlNomor', 'editNoPlJneFeedback');

        @if(auth()->user() && auth()->user()->isOwner())
        // Event listener klik tombol Edit PL (Owner)
        document.addEventListener('click', function (e) {
            const btn = e.target.closest('.btn-edit-pl');
            if (btn && modalEdit) {
                e.preventDefault();
                document.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));

                const id = btn.getAttribute('data-id');
                const noPlJne = btn.getAttribute('data-no-pl-jne') || '';
                const idCab = btn.getAttribute('data-id-cab') || '';
                const tanggal = btn.getAttribute('data-tanggal') || '';
                const total = btn.getAttribute('data-total') || '';
                const disc = btn.getAttribute('data-discount-charge') || '';
                const voucher = btn.getAttribute('data-e-voucher') || '0,00';
                const grandTotal = btn.getAttribute('data-grand-total') || '';
                const jmlPaket = btn.getAttribute('data-jumlah-paket') || '';
                const agentName = btn.getAttribute('data-agent-name') || '';
                const namaFilePdf = btn.getAttribute('data-nama-file-pdf') || '';
                const ket = btn.getAttribute('data-ket') || '';
                const updateUrl = btn.getAttribute('data-update-url') || '';

                document.getElementById('editUpdateUrl').value = updateUrl;
                document.getElementById('editKodeTrxPL').value = id;

                const match = noPlJne.match(/^PL\/(\d{1,3})\/(\d{10})$/i);
                if (match) {
                    document.getElementById('editNoPlKode').value = match[1];
                    document.getElementById('editNoPlNomor').value = match[2];
                } else if (noPlJne) {
                    document.getElementById('editNoPlKode').value = '17';
                    document.getElementById('editNoPlNomor').value = noPlJne.replace(/\D/g, '').slice(0, 10);
                } else {
                    document.getElementById('editNoPlKode').value = '17';
                    document.getElementById('editNoPlNomor').value = '';
                }

                if (document.getElementById('editIdCab')) {
                    document.getElementById('editIdCab').value = idCab;
                }
                document.getElementById('editTanggalPL').value = tanggal;
                document.getElementById('editJumlahPaket').value = jmlPaket;
                if (document.getElementById('editAgentName')) {
                    document.getElementById('editAgentName').value = agentName;
                }
                if (document.getElementById('editNamaFilePdf')) {
                    document.getElementById('editNamaFilePdf').value = namaFilePdf;
                }
                document.getElementById('editTotalPL').value = total;
                document.getElementById('editDiscountChargePL').value = disc;
                document.getElementById('editEVoucherPL').value = voucher;
                document.getElementById('editGrandTotalPL').value = grandTotal;
                document.getElementById('editKetTrxPL').value = ket;

                document.getElementById('modalEditPLLabel').textContent = 'Ubah Transaksi PL (' + (noPlJne || id) + ')';
                modalEdit.show();
            }
        });

        // Submit Form Edit PL (Owner)
        if (formEdit) {
            formEdit.addEventListener('submit', function (e) {
                e.preventDefault();

                const updateUrl = document.getElementById('editUpdateUrl').value;
                const kode = document.getElementById('editNoPlKode').value.trim() || '17';
                const nomor = document.getElementById('editNoPlNomor').value.trim();
                const idCab = document.getElementById('editIdCab').value;
                const tanggal = document.getElementById('editTanggalPL').value;
                const jmlPaket = document.getElementById('editJumlahPaket').value;
                const agentName = document.getElementById('editAgentName') ? document.getElementById('editAgentName').value.trim() : null;
                const namaFilePdf = document.getElementById('editNamaFilePdf') ? document.getElementById('editNamaFilePdf').value.trim() : null;
                const total = document.getElementById('editTotalPL').value;
                const discCharge = document.getElementById('editDiscountChargePL').value;
                const eVoucher = document.getElementById('editEVoucherPL').value;
                const keterangan = document.getElementById('editKetTrxPL').value.trim();

                const csrfMeta = document.querySelector('meta[name="csrf-token"]');
                const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';

                btnUpdatePL.disabled = true;
                btnUpdatePL.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Menyimpan...';

                fetch(updateUrl, {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({
                        no_pl_kode: kode,
                        no_pl_nomor: nomor,
                        id_cab: idCab,
                        tanggal_pl: tanggal,
                        jumlah_paket: jmlPaket,
                        agent_name: agentName,
                        nama_file_pdf: namaFilePdf,
                        total: total,
                        discount_charge: discCharge,
                        e_voucher: eVoucher,
                        ket_trx_pl: keterangan
                    })
                })
                .then(res => res.json().then(data => ({ status: res.status, body: data })))
                .then(({ status, body }) => {
                    btnUpdatePL.disabled = false;
                    btnUpdatePL.textContent = 'Simpan Perubahan';
                    if (status >= 200 && status < 300 && body.success) {
                        modalEdit.hide();
                        showToastAlert(body.message, 'success');
                        setTimeout(() => window.location.reload(), 400);
                    } else {
                        const errMsg = body.message || (body.errors ? Object.values(body.errors).flat().join('<br>') : 'Gagal memperbarui transaksi.');
                        showToastAlert(errMsg, 'danger');
                    }
                })
                .catch(err => {
                    btnUpdatePL.disabled = false;
                    btnUpdatePL.textContent = 'Simpan Perubahan';
                    showToastAlert('Terjadi kesalahan koneksi atau server.', 'danger');
                });
            });
        }

        // Reset listener (Owner)
        const btnResetPL = document.getElementById('btnResetPL');
        if (btnResetPL) {
            btnResetPL.addEventListener('click', function () {
                document.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));
                document.getElementById('inputNoPlKode').value = '17';
                document.getElementById('inputNoPlNomor').value = '';
                document.getElementById('inputEVoucherPL').value = '0,00';
                document.getElementById('inputGrandTotalPL').value = '0,00';
                if (document.getElementById('inputAgentName')) document.getElementById('inputAgentName').value = '';
                if (document.getElementById('inputNamaFilePdf')) document.getElementById('inputNamaFilePdf').value = '';
                const feedback = document.getElementById('noPlJneFeedback');
                if (feedback) {
                    feedback.classList.add('d-none');
                    feedback.textContent = '';
                }
            });
        }

        // Submit Form Input ke Backend (Owner)
        if (form) {
            form.addEventListener('submit', function (e) {
                e.preventDefault();

                const kode = document.getElementById('inputNoPlKode').value.trim() || '17';
                const nomor = document.getElementById('inputNoPlNomor').value.trim();

                if (!nomor) {
                    const feedback = document.getElementById('noPlJneFeedback');
                    if (feedback) {
                        feedback.textContent = 'Nomor PL JNE wajib diisi.';
                        feedback.classList.remove('d-none');
                    }
                    showToastAlert('Nomor PL JNE wajib diisi.', 'danger');
                    return;
                }

                const kodeTrx = document.getElementById('inputKodeTrxPL').value;
                const idCab = document.getElementById('inputCabangPL').value;
                const tanggal = document.getElementById('inputTanggalPL').value;
                const jmlPaket = document.getElementById('inputJumlahPaket').value;
                const agentName = document.getElementById('inputAgentName') ? document.getElementById('inputAgentName').value.trim() : null;
                const namaFilePdf = document.getElementById('inputNamaFilePdf') ? document.getElementById('inputNamaFilePdf').value.trim() : null;
                const total = document.getElementById('inputTotalPL').value;
                const discCharge = document.getElementById('inputDiscountChargePL').value;
                const eVoucher = document.getElementById('inputEVoucherPL').value;
                const keterangan = document.getElementById('inputKetTrxPL').value.trim();

                const csrfMeta = document.querySelector('meta[name="csrf-token"]');
                const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';

                submitBtn.disabled = true;
                submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Menyimpan...';

                fetch("{{ route('transaksi.packing-list.store') }}", {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({
                        kode_trx_pl: kodeTrx,
                        no_pl_kode: kode,
                        no_pl_nomor: nomor,
                        id_cab: idCab,
                        tanggal_pl: tanggal,
                        jumlah_paket: jmlPaket,
                        agent_name: agentName,
                        nama_file_pdf: namaFilePdf,
                        total: total,
                        discount_charge: discCharge,
                        e_voucher: eVoucher,
                        ket_trx_pl: keterangan
                    })
                })
                .then(res => res.json().then(data => ({ status: res.status, body: data })))
                .then(({ status, body }) => {
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Simpan Transaksi';
                    if (status >= 200 && status < 300 && body.success) {
                        showToastAlert(body.message, 'success');
                        setTimeout(() => window.location.reload(), 400);
                    } else {
                        const errMsg = body.message || (body.errors ? Object.values(body.errors).flat().join('<br>') : 'Gagal menyimpan transaksi.');
                        showToastAlert(errMsg, 'danger');
                    }
                })
                .catch(err => {
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Simpan Transaksi';
                    showToastAlert('Terjadi kesalahan koneksi atau server.', 'danger');
                });
            });
        }
        @endif
    });
</script>
@endpush
