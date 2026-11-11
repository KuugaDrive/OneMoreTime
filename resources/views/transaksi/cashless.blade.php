@extends('layouts.app')

@section('title', 'Transaksi Cashless')

@section('content')
<div class="page-header d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="page-title">Transaksi Cashless (Arsip)</h1>
        <p class="page-subtitle">Pencatatan arsip dokumen cashless JNE per connote. Tidak masuk perhitungan laba.</p>
    </div>
    <div>
        <span class="text-secondary small fw-medium">
            Akses: {{ auth()->user()->isOwner() ? 'Owner (Semua Cabang)' : 'Admin (' . (auth()->user()->cabang ? auth()->user()->cabang->nama_cabang : auth()->user()->id_cab) . ')' }}
        </span>
    </div>
</div>

<!-- =========================================================================
     FORM INPUT TRANSAKSI CASHLESS
     ========================================================================= -->
<div class="card-app mb-4">
    <div class="card-header py-2 px-3">
        <span class="fw-semibold text-dark" style="font-size: 13px;">Input Arsip Cashless Baru (Per Connote)</span>
    </div>
    <div class="card-body p-3 p-md-4">
        <!-- PANEL EKSTRAKSI PDF CASHLESS (BAGIAN D) -->
        <div class="card border mb-3 bg-light">
            <div class="card-body p-3">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <div>
                        <span class="fw-semibold text-dark small">Isi dari PDF</span>
                        <span class="text-secondary small ms-2 d-none d-md-inline">Data hanya mengisi form. Periksa kembali sebelum menyimpan. File PDF tidak disimpan.</span>
                    </div>
                    <div>
                        <input type="file" id="pdfUploadInputCS" accept="application/pdf" class="d-none">
                        <button type="button" class="btn btn-outline-secondary btn-sm px-3" id="btnPilihPdfCS">
                            Pilih PDF
                        </button>
                    </div>
                </div>
                <div class="text-secondary small mt-1 d-md-none">
                    Data hanya mengisi form. Periksa kembali sebelum menyimpan. File PDF tidak disimpan.
                </div>
                <div id="ekstraksiSummaryCS" class="small fw-semibold mt-2 d-none" style="color: #107C41;"></div>
                <div id="ekstraksiAlertContainerCS" class="mt-2 d-none"></div>
            </div>
        </div>

        <form id="cashlessForm" novalidate>
            <input type="hidden" id="inputKodeTrxCS" value="{{ $nextCode ?? 'CS-' . date('Ymd') . '-001' }}">

            <!-- HEADER DOKUMEN -->
            <div class="row g-3 mb-4">
                <!-- Tanggal Cashless -->
                <div class="col-12 col-md-4">
                    <label for="inputTanggalCashless" class="form-label small fw-semibold text-dark">
                        Tanggal / Periode Cashless <span class="text-danger">*</span>
                    </label>
                    <input type="text" class="form-control datepicker" id="inputTanggalCashless" data-field-name="Tanggal Cashless" placeholder="dd-mm-yyyy" value="{{ date('d-m-Y') }}" required>
                </div>

                <!-- Cabang -->
                <div class="col-12 col-md-4">
                    @if(auth()->user() && auth()->user()->isAdmin())
                        <label for="inputCabangCS" class="form-label small fw-semibold text-dark">Cabang</label>
                        <input type="hidden" id="inputCabangCS" value="{{ auth()->user()->id_cab }}">
                        <input type="text" class="form-control bg-light" value="{{ auth()->user()->cabang ? auth()->user()->cabang->nama_cabang : auth()->user()->id_cab }}" readonly>
                    @else
                        <label for="inputCabangCS" class="form-label small fw-semibold text-dark">
                            Cabang <span class="text-danger">*</span>
                        </label>
                        <select class="form-select" id="inputCabangCS" data-field-name="Cabang" required>
                            <option value="">-- Pilih Cabang --</option>
                            @foreach($cabangs as $cab)
                            <option value="{{ $cab->id_cab }}">{{ $cab->nama_cabang }} ({{ $cab->id_cab }})</option>
                            @endforeach
                        </select>
                    @endif
                </div>

                <!-- Keterangan Transaksi (Opsional) -->
                <div class="col-12 col-md-4">
                    <label for="inputKetCashless" class="form-label small fw-semibold text-dark">
                        Keterangan <span class="text-muted fw-normal">(Opsional)</span>
                    </label>
                    <input type="text" class="form-control" id="inputKetCashless" data-field-name="Keterangan" placeholder="Contoh: Marketplace Shopee/TikTok">
                </div>
            </div>

            <!-- TABEL INPUT ITEM CONNOTE -->
            <div class="border rounded bg-white p-3 mb-3">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                    <div>
                        <span class="fw-semibold text-dark" style="font-size: 13px;">Daftar Rincian Connote</span>
                        <div class="text-secondary small">Ambil kolom sesuai dokumen resmi JNE (Merchant, User Id, Cnote No, Approved, Cnote Amount, Destination, Services, Goods Val).</div>
                    </div>
                    <button type="button" class="btn btn-outline-primary btn-sm px-3" id="btnAddRowCS">
                        <i class="bi bi-plus-circle me-1"></i> Tambah Baris Connote
                    </button>
                </div>

                <div class="table-responsive">
                    <table class="table table-bordered table-sm align-middle mb-0" id="tableItemsCS">
                        <thead class="table-light">
                            <tr class="small text-dark">
                                <th style="width: 35px;" class="text-center">No</th>
                                <th style="min-width: 130px;">Merchant <span class="text-danger">*</span></th>
                                <th style="min-width: 110px;">User Id <span class="text-danger">*</span></th>
                                <th style="min-width: 140px;">Cnote No. <span class="text-danger">*</span></th>
                                <th style="width: 90px;" class="text-center">Approved <span class="text-danger">*</span></th>
                                <th style="min-width: 130px;" class="text-end">Cnote Amount <span class="text-danger">*</span></th>
                                <th style="width: 100px;">Destination <span class="text-danger">*</span></th>
                                <th style="width: 95px;">Services <span class="text-danger">*</span></th>
                                <th style="min-width: 130px;" class="text-end">Goods Val.</th>
                                <th style="width: 45px;" class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="tbodyItemsCS">
                            <!-- Baris connote akan dirender di sini via JS -->
                        </tbody>
                    </table>
                </div>

                <!-- RINGKASAN OTOMATIS (READONLY) -->
                <div class="row g-2 mt-3 pt-3 border-top bg-light p-2 rounded">
                    <div class="col-12 col-md-4">
                        <div class="small text-secondary">Jumlah Connote:</div>
                        <div class="fw-bold fs-6 text-dark" id="displayTotalCountCS">0 connote</div>
                    </div>
                    <div class="col-12 col-md-4">
                        <div class="small text-secondary">Total Cnote Amount:</div>
                        <div class="fw-bold fs-6 text-primary" id="displayTotalAmountCS">Rp 0,00</div>
                    </div>
                    <div class="col-12 col-md-4">
                        <div class="small text-secondary">Total Goods Val:</div>
                        <div class="fw-bold fs-6 text-dark" id="displayTotalGoodsCS">Rp 0,00</div>
                    </div>
                </div>
            </div>

            <!-- Tombol Aksi -->
            <div class="d-flex justify-content-end gap-2">
                <button type="button" class="btn btn-outline-secondary btn-sm px-3" id="btnResetCS">
                    Reset Form
                </button>
                <button type="submit" class="btn btn-primary btn-sm px-4" id="btnSubmitCS">
                    Simpan Arsip Cashless
                </button>
            </div>
        </form>
    </div>
</div>

<!-- =========================================================================
     TABEL DATA TRANSAKSI CASHLESS (HEADER)
     ========================================================================= -->
<div class="card-app mb-4">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2 py-2 px-3">
        <span class="fw-semibold text-dark" style="font-size: 13px;">Daftar Arsip Transaksi Cashless</span>
        <div class="d-flex align-items-center gap-2" style="max-width: 320px; width: 100%;">
            <div class="input-group input-group-sm">
                <span class="input-group-text bg-white border-end-0 text-secondary"><i class="bi bi-search"></i></span>
                <input type="text" class="form-control border-start-0 ps-0 table-search-box" data-target-table="csTable" placeholder="Cari cabang, keterangan...">
            </div>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-app align-middle mb-0" id="csTable">
            <thead>
                <tr>
                    <th style="width: 45px;">No</th>
                    <th>Tanggal</th>
                    <th>Cabang</th>
                    <th class="text-center">Jumlah Connote</th>
                    <th class="text-end">Total Cnote Amount</th>
                    <th class="text-end">Total Goods Val</th>
                    <th>Keterangan</th>
                    <th class="text-center" style="width: 130px;">Rincian</th>
                    <th class="text-center" style="width: 90px;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($cashlesses as $index => $cs)
                @php
                    $itemsJson = json_encode($cs->items->map(function($it) {
                        return [
                            'id' => $it->id,
                            'merchant' => $it->merchant,
                            'user_id_jne' => $it->user_id_jne,
                            'cnote_no' => $it->cnote_no,
                            'approved' => $it->approved,
                            'cnote_amount' => (float) $it->cnote_amount,
                            'destination' => $it->destination,
                            'services' => $it->services,
                            'goods_val' => (float) $it->goods_val,
                        ];
                    }));
                @endphp
                <tr data-id="{{ $cs->kode_trx_cs }}">
                    <td class="row-number text-secondary">{{ $index + 1 }}</td>
                    <td class="tabular-nums fw-medium text-dark">{{ \Carbon\Carbon::parse($cs->tanggal_cashless)->format('d-m-Y') }}</td>
                    <td><span class="text-dark">{{ $cs->nama_cabang }}</span></td>
                    <td class="text-center tabular-nums">
                        <span class="badge bg-light text-dark border">{{ number_format($cs->jumlah_connote, 0, ',', '.') }}</span>
                    </td>
                    <td class="text-end tabular-nums fw-semibold text-primary">Rp {{ number_format($cs->total_cnote_amount, 2, ',', '.') }}</td>
                    <td class="text-end tabular-nums text-secondary">
                        {{ $cs->total_goods_val !== null ? 'Rp ' . number_format($cs->total_goods_val, 2, ',', '.') : '-' }}
                    </td>
                    <td><span class="text-truncate d-inline-block text-secondary" style="max-width: 180px;">{{ $cs->ket_cashless ?? '-' }}</span></td>
                    <td class="text-center">
                        @if($cs->items->count() > 0)
                            <button type="button" class="btn btn-outline-info btn-xs py-1 px-2 btn-view-items"
                                    data-items="{{ $itemsJson }}"
                                    data-title="{{ \Carbon\Carbon::parse($cs->tanggal_cashless)->format('d-m-Y') }} - {{ $cs->nama_cabang }}"
                                    title="Lihat Rincian Connote">
                                <i class="bi bi-list-ul me-1"></i> {{ $cs->items->count() }} Connote
                            </button>
                        @else
                            <span class="text-secondary small fst-italic">(ringkasan data lama)</span>
                        @endif
                    </td>
                    <td class="text-center">
                        <div class="d-inline-flex gap-1 align-items-center">
                            @can('update', $cs)
                                <button type="button" class="btn btn-action-icon btn-outline-secondary btn-edit-cs"
                                        data-id="{{ $cs->kode_trx_cs }}"
                                        data-id-cab="{{ $cs->id_cab }}"
                                        data-nama-cabang="{{ $cs->nama_cabang }}"
                                        data-tanggal="{{ \Carbon\Carbon::parse($cs->tanggal_cashless)->format('d-m-Y') }}"
                                        data-ket="{{ $cs->ket_cashless ?? '' }}"
                                        data-items="{{ $itemsJson }}"
                                        data-update-url="{{ route('transaksi.cashless.update', $cs->kode_trx_cs) }}"
                                        title="Ubah Transaksi Cashless"
                                        aria-label="Ubah Transaksi Cashless">
                                    <i class="bi bi-pencil"></i>
                                </button>
                            @endcan

                            @can('delete', $cs)
                                <button type="button" class="btn btn-action-icon btn-outline-danger btn-delete-row"
                                        data-id="{{ $cs->kode_trx_cs }}"
                                        data-delete-url="{{ route('transaksi.cashless.destroy', $cs->kode_trx_cs) }}"
                                        data-item-name="{{ \Carbon\Carbon::parse($cs->tanggal_cashless)->format('d-m-Y') }} - {{ $cs->nama_cabang }}"
                                        title="Hapus Transaksi Cashless"
                                        aria-label="Hapus Transaksi Cashless">
                                    <i class="bi bi-trash"></i>
                                </button>
                            @endcan

                            @cannot('update', $cs)
                                @cannot('delete', $cs)
                                    <span class="badge badge-locked" title="Terkunci (hanya dapat diubah pada hari pembuatan)">Terkunci</span>
                                @endcannot
                            @endcannot
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="9" class="text-center py-3 text-secondary">Belum ada transaksi cashless yang tercatat.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="card-footer bg-white border-top d-flex justify-content-between align-items-center py-2 px-3">
        <span class="text-secondary small">Total dokumen arsip: <strong class="text-dark">{{ count($cashlesses) }}</strong></span>
    </div>
</div>

<!-- =========================================================================
     MODAL LIHAT RINCIAN CONNOTE
     ========================================================================= -->
<div class="modal fade" id="modalViewItemsCS" tabindex="-1" aria-labelledby="modalViewItemsCSLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border">
            <div class="modal-header border-bottom py-3 px-4">
                <h5 class="modal-title fs-6 fw-semibold text-dark" id="modalViewItemsCSLabel">
                    Rincian Connote Cashless
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body p-3">
                <div class="table-responsive">
                    <table class="table table-bordered table-sm align-middle mb-0" id="tableViewItemsCS">
                        <thead class="table-light">
                            <tr class="small text-dark">
                                <th style="width: 35px;" class="text-center">No</th>
                                <th>Merchant</th>
                                <th>User Id</th>
                                <th>Cnote No.</th>
                                <th class="text-center">Approved</th>
                                <th class="text-end">Cnote Amount</th>
                                <th>Destination</th>
                                <th>Services</th>
                                <th class="text-end">Goods Val.</th>
                            </tr>
                        </thead>
                        <tbody id="tbodyViewItemsCS">
                            <!-- Items via JS -->
                        </tbody>
                        <tfoot class="table-light fw-bold">
                            <tr>
                                <td colspan="5" class="text-end">TOTAL:</td>
                                <td class="text-end text-primary" id="tfootViewCnoteAmount">Rp 0,00</td>
                                <td colspan="2"></td>
                                <td class="text-end" id="tfootViewGoodsVal">Rp 0,00</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
            <div class="modal-footer border-top bg-light py-2 px-3">
                <button type="button" class="btn btn-secondary btn-sm px-3" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<!-- =========================================================================
     MODAL EDIT CASHLESS (PER CONNOTE)
     ========================================================================= -->
<div class="modal fade" id="modalEditCS" tabindex="-1" aria-labelledby="modalEditCSLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border">
            <div class="modal-header border-bottom py-3 px-4">
                <h5 class="modal-title fs-6 fw-semibold text-dark" id="modalEditCSLabel">
                    Ubah Arsip Cashless
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <form id="formEditCS" novalidate>
                <div class="modal-body p-4">
                    <input type="hidden" id="editUpdateUrlCS" value="">
                    <input type="hidden" id="editKodeTrxCS" value="">

                    <!-- HEADER EDIT -->
                    <div class="row g-3 mb-3">
                        <div class="col-12 col-md-4">
                            <label class="form-label small fw-semibold text-dark">Tanggal / Periode Cashless <span class="text-danger">*</span></label>
                            <input type="text" class="form-control datepicker" id="editTanggalCS" placeholder="dd-mm-yyyy" required>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label small fw-semibold text-dark">Cabang <span class="text-danger">*</span></label>
                            @if(auth()->user()->isOwner())
                                <select class="form-select" id="editIdCabCS" required>
                                    @foreach($cabangs as $cab)
                                        <option value="{{ $cab->id_cab }}">{{ $cab->id_cab }} - {{ $cab->nama_cabang }}</option>
                                    @endforeach
                                </select>
                            @else
                                <input type="text" class="form-control bg-light" id="editNamaCabangAdminCS" value="{{ auth()->user()->cabang ? auth()->user()->cabang->nama_cabang : auth()->user()->id_cab }}" readonly>
                                <input type="hidden" id="editIdCabCS" value="{{ auth()->user()->id_cab }}">
                            @endif
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label small fw-semibold text-dark">Keterangan <span class="text-muted fw-normal">(Opsional)</span></label>
                            <input type="text" class="form-control" id="editKetCS">
                        </div>
                    </div>

                    <!-- TABEL EDIT ITEMS -->
                    <div class="border rounded bg-white p-3 mb-2">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="fw-semibold text-dark small">Daftar Connote</span>
                            <button type="button" class="btn btn-outline-primary btn-sm py-1 px-2" id="btnEditAddRowCS">
                                <i class="bi bi-plus-circle me-1"></i> Tambah Baris
                            </button>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-bordered table-sm align-middle mb-0" id="tableEditItemsCS">
                                <thead class="table-light">
                                    <tr class="small text-dark">
                                        <th style="width: 35px;" class="text-center">No</th>
                                        <th style="min-width: 120px;">Merchant <span class="text-danger">*</span></th>
                                        <th style="min-width: 100px;">User Id <span class="text-danger">*</span></th>
                                        <th style="min-width: 130px;">Cnote No. <span class="text-danger">*</span></th>
                                        <th style="width: 85px;" class="text-center">Approved <span class="text-danger">*</span></th>
                                        <th style="min-width: 120px;" class="text-end">Cnote Amount <span class="text-danger">*</span></th>
                                        <th style="width: 90px;">Destination <span class="text-danger">*</span></th>
                                        <th style="width: 90px;">Services <span class="text-danger">*</span></th>
                                        <th style="min-width: 120px;" class="text-end">Goods Val.</th>
                                        <th style="width: 45px;" class="text-center">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody id="tbodyEditItemsCS">
                                    <!-- Items via JS -->
                                </tbody>
                            </table>
                        </div>

                        <!-- RINGKASAN EDIT (READONLY) -->
                        <div class="row g-2 mt-2 pt-2 border-top bg-light p-2 rounded">
                            <div class="col-12 col-md-4">
                                <div class="small text-secondary">Jumlah Connote:</div>
                                <div class="fw-bold fs-6 text-dark" id="displayEditCountCS">0 connote</div>
                            </div>
                            <div class="col-12 col-md-4">
                                <div class="small text-secondary">Total Cnote Amount:</div>
                                <div class="fw-bold fs-6 text-primary" id="displayEditAmountCS">Rp 0,00</div>
                            </div>
                            <div class="col-12 col-md-4">
                                <div class="small text-secondary">Total Goods Val:</div>
                                <div class="fw-bold fs-6 text-dark" id="displayEditGoodsCS">Rp 0,00</div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-top bg-light py-2 px-3">
                    <button type="button" class="btn btn-outline-secondary btn-sm px-3" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm px-3" id="btnUpdateCS">
                        Simpan Perubahan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const tbodyInput = document.getElementById('tbodyItemsCS');
        const btnAddRow = document.getElementById('btnAddRowCS');
        const formInput = document.getElementById('cashlessForm');
        const submitBtn = document.getElementById('btnSubmitCS');

        const modalEditEl = document.getElementById('modalEditCS');
        const modalEdit = modalEditEl ? new bootstrap.Modal(modalEditEl) : null;
        const formEdit = document.getElementById('formEditCS');
        const tbodyEdit = document.getElementById('tbodyEditItemsCS');
        const btnEditAddRow = document.getElementById('btnEditAddRowCS');
        const btnUpdateCS = document.getElementById('btnUpdateCS');

        const modalViewEl = document.getElementById('modalViewItemsCS');
        const modalView = modalViewEl ? new bootstrap.Modal(modalViewEl) : null;
        const tbodyView = document.getElementById('tbodyViewItemsCS');

        const parseFn = typeof parseRupiah === 'function' ? parseRupiah : (val) => parseFloat(val) || 0;
        const formatFn = typeof formatRupiahNumberOnly === 'function' ? formatRupiahNumberOnly : (val) => val.toFixed(2).replace('.', ',');

        // Template baris connote
        function createRowHTML(index, data = {}) {
            const rowNum = index + 1;
            const merchant = data.merchant || '';
            const userId = data.user_id_jne || '';
            const cnoteNo = data.cnote_no || '';
            const approved = (data.approved || 'Y').toUpperCase();
            const cnoteAmount = data.cnote_amount !== undefined ? (typeof data.cnote_amount === 'number' ? formatFn(data.cnote_amount) : data.cnote_amount) : '';
            const destination = data.destination || '';
            const services = data.services || '';
            const goodsVal = data.goods_val !== undefined && data.goods_val !== null ? (typeof data.goods_val === 'number' ? formatFn(data.goods_val) : data.goods_val) : '';

            return `
                <tr class="item-row">
                    <td class="text-center row-num text-secondary">${rowNum}</td>
                    <td>
                        <input type="text" class="form-control form-control-sm item-merchant" value="${escapeHtml(merchant)}" placeholder="Shopee / TikTok" required>
                    </td>
                    <td>
                        <input type="text" class="form-control form-control-sm item-user-id" value="${escapeHtml(userId)}" placeholder="User Id" required>
                    </td>
                    <td>
                        <input type="text" class="form-control form-control-sm item-cnote-no font-monospace ${data.is_duplicate ? 'border-warning bg-warning-subtle' : ''}" value="${escapeHtml(cnoteNo)}" placeholder="04033..." title="${data.is_duplicate ? 'Cnote No. sudah pernah diinput' : ''}" required>
                        ${data.is_duplicate ? '<div class="text-warning small fst-italic" style="font-size: 10px;" title="Cnote No. sudah pernah diinput">Cnote No. sudah pernah diinput</div>' : ''}
                    </td>
                    <td class="text-center">
                        <select class="form-select form-select-sm item-approved text-center">
                            <option value="Y" ${approved === 'Y' ? 'selected' : ''}>Y</option>
                            <option value="N" ${approved === 'N' ? 'selected' : ''}>N</option>
                        </select>
                    </td>
                    <td>
                        <input type="text" inputmode="numeric" class="form-control form-control-sm rupiah-input text-end item-cnote-amount tabular-nums" value="${escapeHtml(cnoteAmount)}" placeholder="0,00" required>
                    </td>
                    <td>
                        <input type="text" class="form-control form-control-sm item-destination" value="${escapeHtml(destination)}" placeholder="CGK" required>
                    </td>
                    <td>
                        <input type="text" class="form-control form-control-sm item-services" value="${escapeHtml(services)}" placeholder="REG" required>
                    </td>
                    <td>
                        <input type="text" inputmode="numeric" class="form-control form-control-sm rupiah-input text-end item-goods-val tabular-nums" value="${escapeHtml(goodsVal)}" placeholder="0,00">
                    </td>
                    <td class="text-center">
                        <button type="button" class="btn btn-outline-danger btn-xs py-1 px-2 btn-remove-row" title="Hapus baris">
                            <i class="bi bi-x-lg"></i>
                        </button>
                    </td>
                </tr>
            `;
        }

        function escapeHtml(text) {
            if (!text) return '';
            return String(text)
                .replace(/&/g, '&amp;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;');
        }

        // Kalkulasi Summary Form Input
        function recalcSummaryInput() {
            const rows = tbodyInput.querySelectorAll('.item-row');
            let count = rows.length;
            let totalAmount = 0.0;
            let totalGoods = 0.0;

            rows.forEach((r, idx) => {
                r.querySelector('.row-num').textContent = idx + 1;
                const amtVal = parseFn(r.querySelector('.item-cnote-amount').value);
                const gdsVal = parseFn(r.querySelector('.item-goods-val').value);
                totalAmount += amtVal;
                totalGoods += gdsVal;
            });

            document.getElementById('displayTotalCountCS').textContent = count + ' connote';
            document.getElementById('displayTotalAmountCS').textContent = 'Rp ' + formatFn(totalAmount);
            document.getElementById('displayTotalGoodsCS').textContent = 'Rp ' + formatFn(totalGoods);
        }

        // Kalkulasi Summary Form Edit
        function recalcSummaryEdit() {
            const rows = tbodyEdit.querySelectorAll('.item-row');
            let count = rows.length;
            let totalAmount = 0.0;
            let totalGoods = 0.0;

            rows.forEach((r, idx) => {
                r.querySelector('.row-num').textContent = idx + 1;
                const amtVal = parseFn(r.querySelector('.item-cnote-amount').value);
                const gdsVal = parseFn(r.querySelector('.item-goods-val').value);
                totalAmount += amtVal;
                totalGoods += gdsVal;
            });

            document.getElementById('displayEditCountCS').textContent = count + ' connote';
            document.getElementById('displayEditAmountCS').textContent = 'Rp ' + formatFn(totalAmount);
            document.getElementById('displayEditGoodsCS').textContent = 'Rp ' + formatFn(totalGoods);
        }

        // Inisialisasi baris pertama di Form Input
        function initInputForm() {
            tbodyInput.innerHTML = '';
            tbodyInput.insertAdjacentHTML('beforeend', createRowHTML(0));
            recalcSummaryInput();
        }
        initInputForm();

        // Tambah baris connote di Form Input
        btnAddRow.addEventListener('click', function () {
            const idx = tbodyInput.querySelectorAll('.item-row').length;
            tbodyInput.insertAdjacentHTML('beforeend', createRowHTML(idx));
            recalcSummaryInput();
        });

        // Event listener delegasi pada tbody input (hapus & input)
        tbodyInput.addEventListener('click', function (e) {
            const btnRemove = e.target.closest('.btn-remove-row');
            if (btnRemove) {
                const rows = tbodyInput.querySelectorAll('.item-row');
                if (rows.length <= 1) {
                    showToastAlert('Minimal harus menginput satu connote.', 'warning');
                    return;
                }
                btnRemove.closest('.item-row').remove();
                recalcSummaryInput();
            }
        });

        tbodyInput.addEventListener('input', function (e) {
            if (e.target.classList.contains('item-cnote-amount') || e.target.classList.contains('item-goods-val')) {
                recalcSummaryInput();
            }
        });

        // ==========================================
        // EKSTRAKSI PDF CASHLESS (BAGIAN D)
        // ==========================================
        const btnPilihPdfCS = document.getElementById('btnPilihPdfCS');
        const pdfUploadInputCS = document.getElementById('pdfUploadInputCS');
        const alertContainerCS = document.getElementById('ekstraksiAlertContainerCS');
        const summaryTextCS = document.getElementById('ekstraksiSummaryCS');

        if (btnPilihPdfCS && pdfUploadInputCS) {
            btnPilihPdfCS.addEventListener('click', () => {
                pdfUploadInputCS.click();
            });

            pdfUploadInputCS.addEventListener('change', async function () {
                const file = this.files[0];
                if (!file) return;

                // Cek apakah form sudah terisi data
                const rows = tbodyInput.querySelectorAll('.item-row');
                let isFilled = rows.length > 1;
                if (!isFilled && rows.length === 1) {
                    const firstMerchant = rows[0].querySelector('.item-merchant')?.value.trim() || '';
                    const firstCnote = rows[0].querySelector('.item-cnote-no')?.value.trim() || '';
                    const firstAmt = rows[0].querySelector('.item-cnote-amount')?.value.trim() || '';
                    if (firstMerchant !== '' || firstCnote !== '' || (firstAmt !== '' && firstAmt !== '0,00' && firstAmt !== '0')) {
                        isFilled = true;
                    }
                }

                if (isFilled) {
                    if (!confirm("Form sudah terisi. Timpa dengan data dari PDF?")) {
                        this.value = '';
                        return;
                    }
                }

                // UI Loading state
                btnPilihPdfCS.disabled = true;
                const origText = btnPilihPdfCS.textContent;
                btnPilihPdfCS.textContent = 'Memproses...';
                alertContainerCS.className = 'mt-2 d-none';
                alertContainerCS.innerHTML = '';
                summaryTextCS.className = 'small fw-semibold mt-2 d-none';
                summaryTextCS.textContent = '';

                const formData = new FormData();
                formData.append('file', file);

                try {
                    const response = await fetch("{{ route('transaksi.cashless.ekstrak-pdf') }}", {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                            'Accept': 'application/json'
                        },
                        body: formData
                    });

                    const res = await response.json();

                    if (!response.ok || (res.galat && res.galat.length > 0)) {
                        // Tampilkan Galat (Merah), Form TIDAK diubah
                        const errors = res.galat || [res.message || 'Gagal mengekstrak file PDF.'];
                        alertContainerCS.className = 'alert alert-danger py-2 px-3 small mb-0 mt-2 border';
                        alertContainerCS.innerHTML = '<ul class="mb-0 ps-3">' + errors.map(e => `<li>${e}</li>`).join('') + '</ul>';
                    } else {
                        // Isi data ke Form
                        const data = res.data;
                        if (data) {
                            if (data.tanggal_cashless) {
                                document.getElementById('inputTanggalCashless').value = data.tanggal_cashless;
                                if (document.getElementById('inputTanggalCashless')._flatpickr) {
                                    document.getElementById('inputTanggalCashless')._flatpickr.setDate(data.tanggal_cashless);
                                }
                            }

                            // Cabang: jika dropdown Owner cocok
                            const cabSelect = document.getElementById('inputCabangCS');
                            if (cabSelect && cabSelect.tagName === 'SELECT' && data.id_cab) {
                                cabSelect.value = data.id_cab;
                            }

                            // Kosongkan baris awal dan masukkan baris connote dari PDF
                            tbodyInput.innerHTML = '';
                            if (data.items && data.items.length > 0) {
                                data.items.forEach((item, idx) => {
                                    tbodyInput.insertAdjacentHTML('beforeend', createRowHTML(idx, item));
                                });
                            } else {
                                tbodyInput.insertAdjacentHTML('beforeend', createRowHTML(0));
                            }

                            recalcSummaryInput();

                            // Ringkasan hasil ekstraksi
                            if (data.ringkasan) {
                                summaryTextCS.textContent = `${data.ringkasan.jumlah_connote} connote terbaca, total Cnote Amount ${data.ringkasan.total_cnote_amount}, total Goods Val. ${data.ringkasan.total_goods_val}`;
                                summaryTextCS.className = 'small fw-semibold mt-2';
                                summaryTextCS.style.color = '#107C41';
                            }
                        }

                        // Tampilkan Peringatan (Amber) bila ada
                        if (res.peringatan && res.peringatan.length > 0) {
                            alertContainerCS.className = 'alert alert-warning py-2 px-3 small mb-0 mt-2 border';
                            alertContainerCS.style.backgroundColor = '#FFF8E1';
                            alertContainerCS.style.borderColor = '#FFE082';
                            alertContainerCS.style.color = '#795548';
                            alertContainerCS.innerHTML = '<strong>Peringatan Pengecekan Silang:</strong><ul class="mb-0 ps-3 mt-1">' + res.peringatan.map(p => `<li>${p}</li>`).join('') + '</ul>';
                        }
                    }
                } catch (err) {
                    alertContainerCS.className = 'alert alert-danger py-2 px-3 small mb-0 mt-2 border';
                    alertContainerCS.textContent = 'Terjadi kesalahan jaringan atau server saat memproses PDF.';
                } finally {
                    btnPilihPdfCS.disabled = false;
                    btnPilihPdfCS.textContent = origText;
                    pdfUploadInputCS.value = '';
                }
            });
        }

        // Tambah baris di Form Edit
        btnEditAddRow.addEventListener('click', function () {
            const idx = tbodyEdit.querySelectorAll('.item-row').length;
            tbodyEdit.insertAdjacentHTML('beforeend', createRowHTML(idx));
            recalcSummaryEdit();
        });

        tbodyEdit.addEventListener('click', function (e) {
            const btnRemove = e.target.closest('.btn-remove-row');
            if (btnRemove) {
                const rows = tbodyEdit.querySelectorAll('.item-row');
                if (rows.length <= 1) {
                    showToastAlert('Minimal harus menyisakan satu connote.', 'warning');
                    return;
                }
                btnRemove.closest('.item-row').remove();
                recalcSummaryEdit();
            }
        });

        tbodyEdit.addEventListener('input', function (e) {
            if (e.target.classList.contains('item-cnote-amount') || e.target.classList.contains('item-goods-val')) {
                recalcSummaryEdit();
            }
        });

        // Klik tombol Lihat Connote (Rincian)
        document.addEventListener('click', function (e) {
            const btn = e.target.closest('.btn-view-items');
            if (btn && modalView) {
                const itemsStr = btn.getAttribute('data-items') || '[]';
                const titleStr = btn.getAttribute('data-title') || '';
                let items = [];
                try { items = JSON.parse(itemsStr); } catch (err) { items = []; }

                document.getElementById('modalViewItemsCSLabel').textContent = 'Rincian Connote Cashless (' + titleStr + ')';
                tbodyView.innerHTML = '';

                let sumAmt = 0;
                let sumGds = 0;

                items.forEach((it, idx) => {
                    const amt = parseFloat(it.cnote_amount) || 0;
                    const gds = parseFloat(it.goods_val) || 0;
                    sumAmt += amt;
                    sumGds += gds;

                    tbodyView.insertAdjacentHTML('beforeend', `
                        <tr>
                            <td class="text-center">${idx + 1}</td>
                            <td>${escapeHtml(it.merchant)}</td>
                            <td>${escapeHtml(it.user_id_jne)}</td>
                            <td class="font-monospace">${escapeHtml(it.cnote_no)}</td>
                            <td class="text-center">${it.approved === 'Y' ? '<span class="badge bg-success-subtle text-success border">Y</span>' : '<span class="badge bg-secondary-subtle text-secondary border">N</span>'}</td>
                            <td class="text-end tabular-nums">Rp ${formatFn(amt)}</td>
                            <td>${escapeHtml(it.destination)}</td>
                            <td>${escapeHtml(it.services)}</td>
                            <td class="text-end tabular-nums">${gds > 0 ? 'Rp ' + formatFn(gds) : '-'}</td>
                        </tr>
                    `);
                });

                document.getElementById('tfootViewCnoteAmount').textContent = 'Rp ' + formatFn(sumAmt);
                document.getElementById('tfootViewGoodsVal').textContent = 'Rp ' + formatFn(sumGds);
                modalView.show();
            }
        });

        // Klik tombol Edit
        document.addEventListener('click', function (e) {
            const btn = e.target.closest('.btn-edit-cs');
            if (btn && modalEdit) {
                e.preventDefault();
                const id = btn.getAttribute('data-id');
                const idCab = btn.getAttribute('data-id-cab') || '';
                const tanggal = btn.getAttribute('data-tanggal') || '';
                const ket = btn.getAttribute('data-ket') || '';
                const updateUrl = btn.getAttribute('data-update-url') || '';
                const namaCabang = btn.getAttribute('data-nama-cabang') || '';
                const itemsStr = btn.getAttribute('data-items') || '[]';

                let items = [];
                try { items = JSON.parse(itemsStr); } catch (err) { items = []; }

                document.getElementById('editUpdateUrlCS').value = updateUrl;
                document.getElementById('editKodeTrxCS').value = id;
                document.getElementById('editTanggalCS').value = tanggal;
                if (document.getElementById('editIdCabCS')) {
                    document.getElementById('editIdCabCS').value = idCab;
                }
                document.getElementById('editKetCS').value = ket;

                document.getElementById('modalEditCSLabel').textContent = 'Ubah Arsip Cashless (' + tanggal + ' - ' + namaCabang + ')';

                tbodyEdit.innerHTML = '';
                if (items.length > 0) {
                    items.forEach((it, idx) => {
                        tbodyEdit.insertAdjacentHTML('beforeend', createRowHTML(idx, it));
                    });
                } else {
                    tbodyEdit.insertAdjacentHTML('beforeend', createRowHTML(0));
                }
                recalcSummaryEdit();

                modalEdit.show();
            }
        });

        // Submit Form Edit
        if (formEdit) {
            formEdit.addEventListener('submit', function (e) {
                e.preventDefault();

                const updateUrl = document.getElementById('editUpdateUrlCS').value;
                const tanggal = document.getElementById('editTanggalCS').value;
                const idCab = document.getElementById('editIdCabCS').value;
                const ket = document.getElementById('editKetCS').value.trim();

                const rows = tbodyEdit.querySelectorAll('.item-row');
                if (rows.length === 0) {
                    showToastAlert('Minimal harus menginput satu connote.', 'warning');
                    return;
                }

                const items = [];
                let hasEmpty = false;

                rows.forEach((r, idx) => {
                    const merchant = r.querySelector('.item-merchant').value.trim();
                    const userId = r.querySelector('.item-user-id').value.trim();
                    const cnoteNo = r.querySelector('.item-cnote-no').value.trim();
                    const approved = r.querySelector('.item-approved').value;
                    const cnoteAmount = r.querySelector('.item-cnote-amount').value.trim();
                    const destination = r.querySelector('.item-destination').value.trim();
                    const services = r.querySelector('.item-services').value.trim();
                    const goodsVal = r.querySelector('.item-goods-val').value.trim();

                    if (!merchant || !userId || !cnoteNo || !cnoteAmount || !destination || !services) {
                        hasEmpty = true;
                    }

                    items.push({
                        merchant: merchant,
                        user_id_jne: userId,
                        cnote_no: cnoteNo,
                        approved: approved,
                        cnote_amount: cnoteAmount,
                        destination: destination,
                        services: services,
                        goods_val: goodsVal
                    });
                });

                if (hasEmpty) {
                    showToastAlert('Semua kolom bertanda bintang (*) pada rincian connote wajib diisi.', 'warning');
                    return;
                }

                const csrfMeta = document.querySelector('meta[name="csrf-token"]');
                const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';

                btnUpdateCS.disabled = true;
                btnUpdateCS.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Menyimpan...';

                fetch(updateUrl, {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({
                        tanggal_cashless: tanggal,
                        id_cab: idCab,
                        ket_cashless: ket,
                        items: items
                    })
                })
                .then(res => res.json().then(data => ({ status: res.status, body: data })))
                .then(({ status, body }) => {
                    btnUpdateCS.disabled = false;
                    btnUpdateCS.textContent = 'Simpan Perubahan';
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
                    btnUpdateCS.disabled = false;
                    btnUpdateCS.textContent = 'Simpan Perubahan';
                    showToastAlert('Terjadi kesalahan koneksi atau server.', 'danger');
                });
            });
        }

        // Reset Form Input
        document.getElementById('btnResetCS').addEventListener('click', function () {
            formInput.reset();
            initInputForm();
        });

        // Submit Form Input Baru
        formInput.addEventListener('submit', function (e) {
            e.preventDefault();

            const tanggal = document.getElementById('inputTanggalCashless').value;
            const idCab = document.getElementById('inputCabangCS').value;
            const ket = document.getElementById('inputKetCashless').value.trim();
            const kodeTrx = document.getElementById('inputKodeTrxCS').value;

            if (!tanggal || !idCab) {
                showToastAlert('Tanggal dan Cabang wajib diisi.', 'warning');
                return;
            }

            const rows = tbodyInput.querySelectorAll('.item-row');
            if (rows.length === 0) {
                showToastAlert('Minimal harus menginput satu connote.', 'warning');
                return;
            }

            const items = [];
            let hasEmpty = false;

            rows.forEach((r, idx) => {
                const merchant = r.querySelector('.item-merchant').value.trim();
                const userId = r.querySelector('.item-user-id').value.trim();
                const cnoteNo = r.querySelector('.item-cnote-no').value.trim();
                const approved = r.querySelector('.item-approved').value;
                const cnoteAmount = r.querySelector('.item-cnote-amount').value.trim();
                const destination = r.querySelector('.item-destination').value.trim();
                const services = r.querySelector('.item-services').value.trim();
                const goodsVal = r.querySelector('.item-goods-val').value.trim();

                if (!merchant || !userId || !cnoteNo || !cnoteAmount || !destination || !services) {
                    hasEmpty = true;
                }

                items.push({
                    merchant: merchant,
                    user_id_jne: userId,
                    cnote_no: cnoteNo,
                    approved: approved,
                    cnote_amount: cnoteAmount,
                    destination: destination,
                    services: services,
                    goods_val: goodsVal
                });
            });

            if (hasEmpty) {
                showToastAlert('Semua kolom bertanda bintang (*) pada rincian connote wajib diisi.', 'warning');
                return;
            }

            const csrfMeta = document.querySelector('meta[name="csrf-token"]');
            const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';

            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Menyimpan...';

            fetch("{{ route('transaksi.cashless.store') }}", {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    kode_trx_cs: kodeTrx,
                    tanggal_cashless: tanggal,
                    id_cab: idCab,
                    ket_cashless: ket,
                    items: items
                })
            })
            .then(res => res.json().then(data => ({ status: res.status, body: data })))
            .then(({ status, body }) => {
                submitBtn.disabled = false;
                submitBtn.textContent = 'Simpan Arsip Cashless';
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
                submitBtn.textContent = 'Simpan Arsip Cashless';
                showToastAlert('Terjadi kesalahan koneksi atau server.', 'danger');
            });
        });
    });
</script>
@endpush
