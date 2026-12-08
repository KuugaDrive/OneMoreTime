# Catatan Pengembangan Sistem Informasi Komisi & Operasional Agen JNE

Dokumen ini merangkum seluruh arsitektur data, alur bisnis, aturan hak akses, penyesuaian sistem dengan dokumen resmi Packing List JNE, transaksi cashless arsip, Laporan Pendapatan & Grand Pendapatan, rekonsiliasi transfer komisi, aturan edit/hapus transaksi (Policies), perbaikan format PDF resmi, serta peningkatan fungsionalitas dan keamanan yang telah diimplementasikan di dalam sistem.

---

## 1. Arsitektur Sistem & Spesifikasi Teknologi

| Komponen | Spesifikasi / Teknologi |
| :--- | :--- |
| **Framework Backend** | Laravel 11.x (PHP 8.2+) |
| **Database Engine** | SQLite (Environment Lokal) / MySQL/MariaDB (Produksi) |
| **Timezone Aplikasi** | `Asia/Jakarta` (WIB) |
| **Frontend UI** | Blade Templating, Bootstrap 5.3, Bootstrap Icons |
| **Interaktivitas UI** | Vanilla JavaScript, Flatpickr (Datepicker ID), Custom Smart Currency & Numeric Engine |
| **Generator Dokumen** | Barryvdh Laravel DomPDF (Format Cetak Laporan Resmi A4 Landscape & Portrait, Font 10-11pt) |
| **Keamanan & Otorisasi** | Session Auth, Role-Based Access Control (`role:owner` & `role:admin`), Laravel Policies (`PackingListPolicy`, `CashlessPolicy`, `OperasionalPolicy`, `KomisiPolicy`), Middleware `active`, CSRF Protection |
| **Pengujian Otomatis** | PHPUnit Feature & Unit Test Suite (**85 Test Cases, 691 Assertions - 100% PASS**) |

---

## 2. Struktur Data & Relasi Entitas (Database Schema)

```mermaid
erDiagram
    CABANGS ||--o{ PACKING_LISTS : "memiliki transaksi"
    CABANGS ||--o{ OPERASIONALS : "memiliki transaksi"
    CABANGS ||--o{ KOMISIS : "memiliki transaksi"
    CABANGS ||--o{ CASHLESSES : "memiliki transaksi arsip"
    CABANGS |o--o{ USERS : "menugaskan admin (opsional untuk owner)"
    USERS ||--o{ PACKING_LISTS : "mencatat"
    USERS ||--o{ OPERASIONALS : "mencatat"
    USERS ||--o{ KOMISIS : "mencatat"
    USERS ||--o{ CASHLESSES : "mencatat"
    STATUSES ||--o{ USERS : "status akun"
    BEBAN_OPS ||--o{ OPERASIONALS : "kategori biaya"

    USERS {
        string id_user PK "USR-xxx"
        string username UK
        string no_hp
        text alamat
        string status_id FK
        string role "owner / admin"
        string id_cab FK "CB-xxx (Wajib untuk Admin, NULL untuk Owner)"
        string password
    }

    STATUSES {
        string id_status PK "ST-xxx"
        string nama_status UK
        int level "1-4"
        text ket_status
    }

    CABANGS {
        string id_cab PK "CB-xxx"
        string nama_cabang UK
        string user_name_jne UK "opsional, contoh: BASECLG"
        text alamat
        string nama_pic
        string no_hp
        timestamp deleted_at "Soft delete"
    }

    BEBAN_OPS {
        string id_ops PK "OP-xxx"
        string beban_ops UK
        text ket_ops
    }

    PACKING_LISTS {
        string kode_trx_pl PK "PL-YYYYMMDD-xxx (Internal)"
        string no_pl_jne UK "nomor resmi dokumen JNE, pola: PL/<kode>/<10 digit>"
        string id_cab FK "CB-xxx"
        date tanggal_pl
        decimal total "bruto sebelum PPN / tarif dasar"
        decimal discount_charge "komisi agen"
        decimal e_voucher "potongan voucher promo pelanggan"
        decimal grand_total "total setoran ke JNE (total - disc - voucher)"
        int jumlah_paket "jumlah paket/koli"
        text ket_trx_pl "opsional/nullable"
        string agent_name "nama agen JNE (opsional/nullable)"
        string nama_file_pdf "nama berkas PDF sumber disanitasi (opsional/nullable)"
        text catatan_ekstraksi "catatan/warning sistem saat ekstraksi PDF (opsional/nullable)"
        string created_by FK
    }

    OPERASIONALS {
        string kode_trx_ops PK "OPS-YYYYMMDD-xxx"
        string id_cab FK "CB-xxx"
        date tanggal_trx_ops
        string beban_ops_id FK
        decimal nominal
        text ket_trx_ops
        string created_by FK
    }

    KOMISIS {
        string kode_trx_cl PK "CL-YYYYMMDD-xxx"
        string id_cab FK "CB-xxx"
        date tanggal_tf
        decimal nominal
        text ket_trx_cl
        string created_by FK
    }

    CASHLESSES {
        string kode_trx_cs PK "CS-YYYYMMDD-xxx (Internal)"
        date tanggal_cashless "tanggal dokumen cashless JNE"
        string id_cab FK "CB-xxx"
        int jumlah_connote "jumlah connote"
        decimal total_cnote_amount "jumlah Cnote Amount"
        decimal total_goods_val "jumlah Goods Val (opsional)"
        text ket_cashless "opsional"
        string agent_name "nama agen JNE (opsional/nullable)"
        string nama_file_pdf "nama berkas PDF sumber disanitasi (opsional/nullable)"
        text catatan_ekstraksi "catatan/warning sistem saat ekstraksi PDF (opsional/nullable)"
        string created_by FK
    }
```

> [!NOTE]
> **Catatan Penamaan Kode "CL"**:  
> CL kemungkinan berarti **CashLess** (dugaan pemilik usaha, belum dikonfirmasi oleh rujukan resmi JNE/pihak ketiga). Penamaan `kode_trx_cl` dan `ket_trx_cl` serta awalan `CL-` pada tabel `komisis` tetap dipertahankan murni demi stabilitas arsitektur kode dan backward compatibility.

---

## 3. Akun Pengguna Bawaan (Default Credentials)

| Role | Username | Password | Status Akun | Cabang Terikat | Akses Halaman |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **Owner** | `owner_utama` | `password` | Aktif (ST-001 / L1) | *Semua Cabang* (`NULL`) | Akses Penuh (Dashboard, Master Data, Transaksi PL/Cashless/Ops/Komisi, Semua Laporan, PDF) |
| **Admin** | `admin_operasional` | `password` | Aktif (ST-001 / L1) | `CB-001` (Cabang Tomang Raya) | Transaksi Packing List (`/transaksi/packing-list`) & Transaksi Cashless (`/transaksi/cashless`) cabangnya |

---

## 4. Rangkuman Modul & Matriks Hak Akses (RBAC)

### A. Matriks Hak Akses Halaman

| Rute / Modul | URL | Hak Akses Owner | Hak Akses Admin | Keterangan |
| :--- | :--- | :---: | :---: | :--- |
| **Dashboard** | `/dashboard` | Diizinkan | Ditolak (403) | Ringkasan laba, komisi, operasional |
| **Master Data** | `/master/*` | Diizinkan | Ditolak (403) | User, Cabang, Beban Ops, Status |
| **Transaksi Packing List** | `/transaksi/packing-list` | Diizinkan (Semua) | Diizinkan (Cabangnya) | Input & Kelola Packing List |
| **Transaksi Cashless** | `/transaksi/cashless` | Diizinkan (Semua) | Diizinkan (Cabangnya) | Input & Kelola Arsip Cashless |
| **Transaksi Operasional** | `/transaksi/operasional` | Diizinkan | Ditolak (403) | Pengeluaran biaya cabang |
| **Transaksi Komisi Bulanan** | `/transaksi/komisi` | Diizinkan | Ditolak (403) | Pencatatan transfer komisi pusat |
| **Laporan Packing List** | `/laporan/packing-list` | Diizinkan | Ditolak (403) | Detail & Rekap PL, Unduh PDF |
| **Laporan Operasional** | `/laporan/operasional` | Diizinkan | Ditolak (403) | Detail & Rekap Ops, Unduh PDF |
| **Laporan Laba Bersih** | `/laporan/laba-bersih` | Diizinkan | Ditolak (403) | Rekap Laba Bersih, Unduh PDF |
| **Laporan Komisi Bulanan** | `/laporan/komisi` | Diizinkan | Ditolak (403) | Rekonsiliasi sistem, Unduh PDF |
| **Laporan Cashless** | `/laporan/cashless` | Diizinkan | Ditolak (403) | Arsip Cashless, Unduh PDF |
| **Laporan Pendapatan** | `/laporan/pendapatan` | Diizinkan | Ditolak (403) | Grand Pendapatan, Unduh PDF |

### B. Admin Terikat Cabang (Branch Binding) & Soft Delete Cabang
1. **1 Admin = 1 Cabang**: Admin wajib terikat cabang. Owner tidak terikat cabang (`id_cab = NULL`).
2. **Transaksi Otomatis ke Cabang Admin**: Form input PL dan Cashless untuk Admin menyembunyikan dropdown cabang dan mengunci otomatis ke cabang akun. Request yang mencoba memalsukan `id_cab` diabaikan oleh backend.
3. **Soft Delete Cabang**:
   - Cabang menerapkan Soft Delete (`cabangs.deleted_at`).
   - Cabang dapat dihapus selama tidak ada Admin berstatus Aktif (Level 1) yang sedang terikat ke cabang tersebut. Jika masih ada Admin terikat, sistem menolak: *"Cabang masih dipakai oleh Admin: <nama>. Pindahkan Admin tersebut terlebih dahulu."*.
   - Keterikatan transaksi masa lalu tidak lagi menghalangi penghapusan cabang. Relasi pada transaksi menggunakan `withTrashed()` sehingga nama cabang tetap muncul di laporan historis dan PDF.
   - Cabang yang terhapus tidak muncul di Master Cabang, dropdown form, atau filter laporan baru.
   - Nama cabang dan `user_name_jne` yang sudah terhapus tetap mengunci validasi unique ("Nama cabang pernah digunakan.") untuk mencegah kebingungan data historis.

---

### C. Alur Penginputan Transaksi: Owner vs Admin (Admin PDF-Only)

| Aspek / Fitur | Alur Owner (Pemilik) | Alur Admin (Staf Cabang) |
| :--- | :--- | :--- |
| **Metode Input** | Manual form biasa **DAN** Ekstraksi berkas PDF | **HANYA lewat Ekstraksi berkas PDF** (form manual disembunyikan total) |
| **Pilihan Cabang saat PDF** | Dropdown cabang **TIDAK dipilih otomatis** (wajib dipilih manual oleh Owner) | Otomatis terikat ke cabang akun Admin (terkunci di backend) |
| **Peringatan Ekstraksi** | Amber alert persisten menampilkan `User Name` dan `Agent Name` hasil PDF | Amber alert menampilkan `User Name` dan catatan peringatan |
| **Kerahasiaan Agent Name** | Menampilkan kolom `Agent Name` di form, modal edit, dan tabel data | **Sama sekali TIDAK dirender ke HTML/DOM** Admin |
| **Penyimpanan Transaksi** | Submit standar form (`POST /transaksi/packing-list`) | Token berbasis cache (`token_ttl_menit`) via `POST /transaksi/packing-list/simpan-dari-pdf` |
| **Kondisi Blokir Simpan** | Validasi standar backend | Diblokir jika: error parsing PDF, No. PL/connote duplikat, atau User Name milik cabang lain |
| **Peringatan Non-Blocking** | Tampil di UI sebagai panduan | Otomatis disimpan ke kolom `catatan_ekstraksi` untuk audit Owner |
| **Edit & Hapus Transaksi** | Diizinkan bebas kapan saja (seluruh cabang) | **Ditolak total (403)**; tombol ditiadakan (status "Terkunci") |
| **Filter Tabel Transaksi** | Lengkap, termasuk filter *"Hanya yang ada catatan"* | Filter tanggal dan pencarian nomor dokumen |

---

## 5. Aturan Izin Edit & Hapus Transaksi (Laravel Policies)

Sistem menggunakan Laravel Policies (`PackingListPolicy`, `CashlessPolicy`, `OperasionalPolicy`, `KomisiPolicy`) dengan otorisasi berbasis peran:

| Modul Transaksi | Aksi | Hak Akses Owner | Hak Akses Admin | Pesan Error Otorisasi (403) |
| :--- | :--- | :--- | :--- | :--- |
| **Packing List** | **Edit (PUT)** | Bebas kapan saja, seluruh cabang | **Ditolak total** (aturan edit hari ini dicabut) | *"Anda tidak berwenang melakukan aksi ini."* |
| **Packing List** | **Hapus (DELETE)** | Diizinkan | **Ditolak total** | *"Anda tidak berwenang melakukan aksi ini."* |
| **Transaksi Cashless** | **Edit (PUT)** | Bebas kapan saja, seluruh cabang | **Ditolak total** (aturan edit hari ini dicabut) | *"Anda tidak berwenang melakukan aksi ini."* |
| **Transaksi Cashless** | **Hapus (DELETE)** | Diizinkan | **Ditolak total** | *"Anda tidak berwenang melakukan aksi ini."* |
| **Operasional** | **Edit / Hapus** | Diizinkan bebas kapan saja | Ditolak total (403) | *"Anda tidak berwenang melakukan aksi ini."* |
| **Komisi Bulanan** | **Edit / Hapus** | Diizinkan bebas kapan saja | Ditolak total (403) | *"Anda tidak berwenang melakukan aksi ini."* |

---

## 6. Standarisasi No. PL JNE & Identitas Utama Transaksi

1. **Kode Trx PL Disembunyikan**: `kode_trx_pl` tetap menjadi primary key database dan identifier rute backend, tetapi **sama sekali tidak ditampilkan** pada antarmuka pengguna (tabel, modal edit, modal hapus, laporan web, dan PDF). Identitas utama yang tampil di UI adalah **No. PL JNE**. Bila terdapat data lama dengan `no_pl_jne` kosong, sistem menggunakan `kode_trx_pl` sebagai cadangan agar baris tetap dapat dikenali.
2. **Format No. PL JNE**: `PL/<kode>/<10 digit>`.
   - UI input 3-bagian: Teks tetap `"PL/"` + Input kode (angka maks 3 digit, default `17`) + Teks tetap `"/"` + Input nomor urut (10 digit angka).
   - Validasi Paste Cerdas: Jika pengguna mem-paste nomor lengkap berpola `PL/<kode>/<10 digit>` (misal: `PL/17/2510004621`), sistem otomatis memecahnya ke masing-masing input. Jika paste bukan angka atau bukan 10 digit, input menolak dengan pesan *"Nomor harus 10 digit angka."*.
   - Backend memvalidasi ulang dengan regex `^PL/\d{1,3}/\d{10}$` serta keunikan (`unique`).
3. **Istilah Paket**: Seluruh teks antarmuka, label tabel, pesan, dan dokumen resmi mengganti kata "koli" menjadi **"paket"**.
4. **Keterangan Opsional**: Field Keterangan Packing List (`ket_trx_pl`) bersifat opsional (nullable).
5. **Urutan Nilai Finansial**: Form, tabel, dan laporan menampilkan urutan: `Total Bruto`, `e-Voucher`, `Discount Charge`, `Grand Total` disertai teks penjelas rumus: *"Grand Total = Total - e-Voucher - Discount Charge"*.

---

## 7. Transaksi Cashless (Arsip Dokumen Per Connote)

1. **Tujuan**: Menyimpan arsip dokumen fisik "Laporan Cashless" dari JNE secara terperinci per connote (marketplace/merchant).
2. **Prinsip Bisnis**: Transaksi Cashless **HANYA SEBAGAI ARSIP** dan **TIDAK IKUT** ke dalam perhitungan Laba Bersih, Grand Pendapatan, rekonsiliasi komisi, maupun Dashboard.
3. **Struktur Penyimpanan Per Connote (`cashless_items`)**:
   - Header `cashlesses`: Menyimpan `kode_trx_cs`, `tanggal_cashless`, `id_cab`, `created_by`, `ket_cashless`, serta kolom agregat: `jumlah_connote`, `total_cnote_amount`, `total_goods_val`.
   - **Kalkulasi Otomatis Backend**: Nilai `jumlah_connote`, `total_cnote_amount`, dan `total_goods_val` **dihitung otomatis oleh backend** dari akumulasi baris item connote (tidak lagi diinput manual).
   - Detail connote disimpan di tabel `cashless_items` dengan foreign key cascade delete ke header `cashlesses`.
4. **Data yang Diambil dari PDF Dokumen JNE**:
   - `merchant`: Nama marketplace / merchant (contoh: SHOPEE, TOKOPEDIA, dsb.)
   - `user_id_jne`: User ID JNE (contoh: JNE_SP_01)
   - `cnote_no`: Nomor connote/resi JNE (**wajib unik global dan antar baris dalam form** untuk mencegah pencatatan connote ganda)
   - `approved`: Status persetujuan dokumen JNE (dropdown `Y`/`N`, default `Y`, bersifat informatif murni)
   - `cnote_amount`: Nilai nominal connote (DECIMAL 15,2, $\ge 0$)
   - `destination`: Kode tujuan connote (contoh: CGK10000)
   - `services`: Layanan pengiriman (contoh: REG, YES, OKE)
   - `goods_val`: Nilai barang / insurance goods value (DECIMAL 15,2, default 0, $\ge 0$)
5. **Data yang Sengaja Dikecualikan (TIDAK Diambil & TIDAK Disimpan)**:
   - Sesuai instruksi dan kebutuhan bisnis agen, kolom-kolom berikut dari lembar fisik JNE **sengaja tidak diambil dan tidak disimpan**:
     - `HO No.` (nomor Head Office)
     - `Created Date` (tanggal pembuatan sistem pusat)
     - `QTY` (jumlah koli fisik)
     - `Weight` (berat paket)
     - Nomor urut baris dokumen (`No.`)
6. **Backward Compatibility Data Lama**:
   - Data lama yang diinput sebelum revisi connote (hanya ringkasan dokumen) tetap valid dan ditampilkan dengan tanda `(ringkasan)` pada tabel laporan web dan cetak PDF.
7. **Laporan Cashless (Web & PDF Landscape)**:
   - Khusus Owner, menampilkan rincian tabel per connote dengan Grand Total di bagian bawah tabel.
   - Tabel Rekapitulasi per Bulan-Tahun tetap tersedia.
   - Ekspor PDF Landscape A4 dengan tipografi rapi, angka tidak terpotong (`nowrap`), catatan resmi arsip dokumen, dan tanda tangan pengesahan.

---

## 8. Laporan Pendapatan, Grand Pendapatan & Rekonsiliasi Komisi

### A. Grand Pendapatan & Konsistensi Laba Bersih
Pemilik dapat memantau akumulasi uang masuk operasional agen melalui modul **Laporan Pendapatan** (`/laporan/pendapatan`).
- **Grand Pendapatan**:
  $$\text{Grand Pendapatan} = \text{Komisi PL} + (\text{Transfer Komisi Bulanan, bila opsi aktif})$$
  - Default: Komisi PL diambil dari `Discount Charge` Packing List (`config('laporan.laba_basis') == 'discount_charge'`).
  - Transfer Komisi Bulanan ikut dijumlahkan hanya bila `config('laporan.laba_include_komisi_bulanan') == true`. Bila nonaktif (default `false`), kolom transfer tetap ditampilkan sebagai informasi/arsip namun tidak menambah Grand Pendapatan.
  - Cashless tidak masuk ke Grand Pendapatan.
- **Konsistensi Rumus Finansial**:
  $$\text{Laba Bersih} = \text{Grand Pendapatan} - \text{Biaya Operasional}$$
  Rumus ini terbukti konsisten di seluruh modul: `LabaBersihService`, Laporan Laba Bersih, Laporan Pendapatan, dan Dashboard.

### B. Pembaruan Laporan Komisi Bulanan (Rekonsiliasi Sistem)
- Kolom "Komisi menurut sistem" mengambil $\sum(\text{discount\_charge})$ Packing List (inklusif).
- **Kolom "Selisih" beserta badge/warna selisih DIHAPUS**, digantikan dengan kolom **"Grand Pendapatan"**.
- Keterangan di bawah tabel: *"Komisi menurut sistem = total Discount Charge Packing List. Transfer masuk = uang yang dicatat sebagai Komisi Bulanan."*.
- Penamaan field internal `kode_trx_cl`, `ket_trx_cl`, dan prefix `CL-` tetap dipertahankan utuh.

---

## 9. Perbaikan Format Cetak PDF Semua Laporan

1. **Orientasi Landscape**: Laporan berkolom banyak (Packing List, Laba Bersih, Pendapatan, Cashless) menggunakan layout **A4 Landscape** agar tabel tidak terpotong dan kolom tidak menumpuk.
2. **Tipografi & Keterbacaan**:
   - Isi tabel: `10pt`
   - Header tabel: `11pt` (tebal)
   - Judul laporan: `14pt` (tebal)
3. **Nomor Halaman & Header Berulang**:
   - Skrip PHP DomPDF canvas menyisipkan nomor halaman dinamis: `"Halaman X dari Y"` di pojok kanan bawah.
   - Header tabel berulang otomatis pada halaman berikutnya (`thead { display: table-header-group; }`).
   - Baris total tidak terpisah sendirian (`tfoot { page-break-inside: avoid; }`).
4. **Penghilangan Tanda Minus**: Nilai Discount Charge ditampilkan sebagai angka positif murni tanpa tanda `"-"`. Tanda minus / format kurung akuntansi merah `(Rp 1.500.000,00)` hanya digunakan untuk hasil yang memang negatif secara bisnis (Laba Bersih defisit/rugi).
5. **Rumus Jelas**: Tiap laporan PDF mencantumkan rumus yang digunakan di bawah tabel.
6. **Footer Resmi**: Mencantumkan identitas pencetak, role, tanggal cetak, dan tanda tangan pengesahan tanpa logo/kop JNE.

---

## 10. Perbaikan Bug Filter Tanggal Akhir Inklusif

- **Akar Masalah**: SQLite menyimpan field date dalam representasi string `Y-m-d H:i:s`. Evaluasi `whereBetween` string menyebabkan tanggal batas akhir tidak terhitung kecuali filter dimajukan satu hari.
- **Solusi Terpusat**: Diterapkan trait terpusat `App\Traits\FilterTanggal` (`scopeBetweenTanggal`) pada seluruh model transaksi (`PackingList`, `Operasional`, `Komisi`, `Cashless`) menggunakan normalisasi tanggal murni `whereDate($col, '>=', $start)->whereDate($col, '<=', $end)`.
- **Hasil**: Filter rentang tanggal 1 s/d 10 terbukti inklusif menampilkan data tanggal 10. Terverifikasi juga untuk batas akhir bulan (30/31) dan tahun kabisat (28/29 Februari).

---

## 11. Pertanyaan Konfirmasi Keputusan Pemilik (Owner Checkpoints)

Berikut pertanyaan strategis yang dicatat untuk dikonfirmasikan kepada pemilik:

1. **Komisi Transaksi Cashless**:
   *Saat ini transaksi Cashless disimpan murni sebagai arsip dan tidak dihitung ke pendapatan/laba. Apakah di masa mendatang transaksi cashless dari dokumen JNE akan mendapatkan persentase komisi tertentu dari kantor pusat, dan jika ya, berapa persentase atau rumus komisinya?*

2. **Perlakuan Finansial Transfer Komisi Bulanan**:
   *Apakah transfer komisi bulanan dari kantor pusat merupakan uang masuk tambahan di luar komisi Packing List harian, ataukah sebenarnya merupakan pencairan komisi Packing List harian yang ditransfer secara berkala? (Saat ini sistem mendukung kedua opsi melalui setting `LABA_INCLUDE_KOMISI` di config).*

3. **Status Approved pada Dokumen Cashless**:
   *Pada lembar dokumen Cashless JNE terdapat connote dengan status tertentu / Approved. Apakah sistem perlu menambahkan pencatatan status per-connote atau pemilahan total approved vs non-approved untuk keperluan audit rekonsiliasi lanjutan?*

4. **Korelasi Transfer Komisi Bulanan dengan Paket Cashless**:
   *Apakah transfer Komisi Bulanan adalah komisi untuk paket cashless? (Belum ada konfirmasi resmi dari kantor pusat/pihak ketiga).*

---

## 12. Fitur Ekstraksi PDF Otomatis (Packing List & Cashless)

### A. Prinsip & Alur Kerja
Fitur ekstraksi PDF dirancang khusus untuk mempermudah dan mempercepat input kasir/operator tanpa jalan pintas atau bypass keamanan data:
1. **Ekstraksi HANYA Mengisi Form / Preview**: Dokumen PDF tidak pernah disimpan secara otomatis ke database. Berkas PDF tidak disimpan ke storage persisten.
2. **File PDF Bersifat Sementara**: File diunggah ke memori/direktori temporer sistem, dibaca teksnya oleh parser, lalu langsung dibuang tanpa meninggalkan berkas apa pun di storage aplikasi. Isi PDF atau data pelanggan tidak pernah dicatat ke sistem log.
3. **Pembedaan Alur Kerja**:
   - **Owner**: Form manual tetap ada, PDF mengisi form, dropdown cabang tidak otomatis dipilih, alert amber menampilkan User Name & Agent Name, bebas edit dan simpan.
   - **Admin**: Form manual disembunyikan total (PDF-Only), preview read-only (tanpa Agent Name di HTML/DOM), penyimpanan wajib melewati token berbasis server cache, tombol edit/hapus ditiadakan ("Terkunci").
4. **Validasi & Policy Penuh**: Seluruh validasi backend, perhitungan ulang Grand Total, pencegahan duplikasi, dan otorisasi role/cabang tetap berjalan 100% ketat saat data disimpan.
5. **Pustaka Parser**: Menggunakan `smalot/pdfparser` (v2.13.1, PHP murni tanpa ekstensi C eksternal) yang terbukti membaca urutan kolom dan teks tabel dengan akurasi 100%.

### B. Tiga Kolom Ekstraksi Tambahan
Untuk mendukung auditibilitas dan verifikasi dokumen, ditambahkan 3 kolom baru pada tabel `packing_lists` dan `cashlesses`:
1. `agent_name` (VARCHAR(100), NULLABLE): Nama agen yang tertera pada dokumen JNE (contoh: `GORDA RAYA`, `JNE AGEN BASE CLG`). Nilai ini bersifat sensitif dan hanya ditampilkan pada antarmuka Owner.
2. `nama_file_pdf` (VARCHAR(255), NULLABLE): Nama file berkas PDF asli yang diunggah setelah melewati proses sanitasi keamanan (membersihkan path traversal dan karakter ilegal). Ditampilkan pada tabel transaksi dan laporan web.
3. `catatan_ekstraksi` (TEXT, NULLABLE): Menyimpan seluruh peringatan atau catatan cross-check sistem saat ekstraksi PDF dilakukan (misalnya selisih kalkulasi, nama file pernah diunggah, connote kembar). Pada UI diberi penanda badge oranye `"Ada catatan"` dengan tooltip interaktif serta filter khusus di tabel Owner.

### C. Peta Ekstraksi Data PDF ke Form

#### 1. Transaksi Packing List (`PL_4621.pdf`, `PL_4626.pdf`, `PL_4627.pdf`)
| Field Form / DB | Sumber Teks PDF | Catatan / Pemrosesan |
| :--- | :--- | :--- |
| `no_pl_jne` | `Packing List # : PL/17/2510004621` | Dipecah menjadi kode prefix (`17`) dan nomor urut 10 digit (`2510004621`). Kode prefix tidak diasumsikan statis. |
| `tanggal_pl` | `Date : 31-OCT-2026` / `06-NOV-2026` | Dikonversi dari format singkatan bulan Inggris ke `d-m-Y` (`31-10-2026`) untuk Flatpickr. |
| `agent_name` | `Agent Name : GORDA RAYA` / `JNE AGEN BASE CLG` | Dibaca dari header dokumen. Bersifat rahasia (hanya untuk Owner). |
| `id_cab` | `User Name : BASECLG` | Dicocokkan ke `cabangs.user_name_jne`. Untuk Admin otomatis ke cabangnya. Untuk Owner dibiarkan kosong agar dipilih manual. |
| `jumlah_paket` | Baris tabel connote utama | Dihitung dari baris connote tabel utama (1..N). Connote Cancel / COD **tidak dihitung**. |
| `total` | Blok ringkasan akhir: `Total 436,000.00` | Nilai format desimal Inggris diparse dengan `NumberParser` dan diformat ke Rupiah Indonesia (`436.000,00`). |
| `discount_charge` | Blok ringkasan akhir: `Disc Charge 94,876.35` | Diformat ke Rupiah Indonesia (`94.876,35`). |
| `e_voucher` | Blok ringkasan akhir: `e-Voucher 0.00` | Diformat ke Rupiah Indonesia (`0,00`). |
| `grand_total` | Formula otomatis: $\text{Total} - \text{e-Voucher} - \text{Disc Charge}$ | Dihitung ulang via backend (`341.123,65`). Tercetak PDF disimpan sebagai data pembanding. |
| `nama_file_pdf` | Nama berkas upload pengguna | Disanitasi (maksimal 255 karakter, ekstensi `.pdf`). |
| `catatan_ekstraksi`| Akumulasi peringatan ekstraksi | Disimpan otomatis saat Admin/Owner menyimpan transaksi. |

#### 2. Transaksi Cashless (`cl041126.pdf`, `CL_061126.pdf`, `CL_071126.pdf`)
| Field Form / DB | Sumber Teks PDF | Catatan / Pemrosesan |
| :--- | :--- | :--- |
| `tanggal_cashless` | `Periode : 04-NOV-2026 s/d 04-NOV-2026` | Mengambil tanggal awal periode (`04-11-2026`). Peringatan bila periode rentang lebih dari 1 hari. |
| `agent_name` | `Nama Agen: GORDA RAYA` / `JNE AGEN BASE CLG` | Dibaca dari header dokumen cashless. |
| `id_cab` | Kolom `User Id` (contoh: `BASECLG`) | Dicocokkan ke `cabangs.user_name_jne`. |
| `merchant` | Teks antara no urut dan nomor HO | Menggunakan jangkar `HO-\d+-\d+`. Mendukung nama berspasi dan baris terlipat (multiline unwrapping). |
| `user_id_jne` | Kolom `User Id` | Contoh: `BASECLG`. |
| `cnote_no` | Kolom `Cnote No.` | Contoh: `TG3582542741`, `CM27682810694`. |
| `approved` | Kolom `Approved` | `Y` atau `N`. |
| `cnote_amount` | Kolom `Cnote Amount` | Nilai connote rupiah, diparse & diformat. |
| `destination` | Kolom `Destination` | Kode tujuan (contoh: `BKI10039`, `MGL10107`). |
| `services` | Kolom `Services` | Kode layanan (contoh: `REG23`, `CTC23`). |
| `goods_val` | Kolom `Goods Val.` | Nilai barang (contoh: `299.000,00`, `500,00`). |
| `nama_file_pdf` | Nama berkas upload pengguna | Disanitasi (maksimal 255 karakter). |
| `catatan_ekstraksi`| Akumulasi peringatan ekstraksi | Disimpan otomatis ke header cashless. |

### D. Perbaikan Parser Jumlah Paket & Kasus Khusus Dokumen JNE
Berdasarkan analisis 6 dokumen PDF nyata dari folder `KumpulanPDF/`, parser telah disempurnakan menangani kasus-kasus berikut:
1. **Fleksibilitas Batasan Tabel Utama**: Menggunakan pola regex yang lebih lentur dalam mengidentifikasi batas awal baris connote tabel utama hingga batas akhir (sebelum baris ringkasan/footer), tanpa bergantung pada format header yang kaku.
2. **Penanganan Baris Terlipat (Multiline Unwrapping)**: Pada dokumen Cashless (`CL_071126.pdf`), nama merchant yang panjang sering kali terlipat ke baris bawahnya sebelum nomor HO. Parser melakukan penggabungan baris (unwrapping) cerdas sebelum pemilahan token connote.
3. **Variasi Tarif Komisi Non-22%**: Pada `PL_4626.pdf`, terdapat layanan kargo JTR23 dengan komisi agen 10% (bukan 22%). Parser tidak lagi memaksakan asumsi komisi seragam 22%, melainkan menjumlahkan nilai `Commission Amount` aktual dari masing-masing baris connote.
4. **Komponen Asuransi / Nilai Tambahan**: Pada `PL_4627.pdf`, terdapat komponen premi asuransi (seperti Rp 5.300,00) yang tercakup dalam total baris. Parser mengakomodasi komponen ini sehingga total baris terhitung cocok dengan ringkasan `Total`.
5. **Verifikasi Nomor Urut Baris 1..N**: Memeriksa kelengkapan nomor urut baris (1 sampai N) untuk memastikan tidak ada connote yang terlewat atau terpotong saat proses ekstraksi teks.
6. **Deteksi Connote Kembar / Duplikat**: Mendeteksi connote yang berulang baik dalam satu berkas PDF yang sama maupun terhadap database historis.

### E. Mekanisme Keamanan Simpan Admin (Token & Blocking Rules)
1. **Token Cache Sekali Pakai**: Saat Admin mengunggah berkas PDF, backend menyimpan payload hasil ekstraksi ke server cache dengan kunci acak 64-karakter dan masa berlaku (TTL) 30 menit. Admin menyimpan transaksi via `POST /transaksi/packing-list/simpan-dari-pdf` atau `POST /transaksi/cashless/simpan-dari-pdf` dengan mengirimkan token tersebut. Setelah berhasil disimpan, token langsung dihapus dari cache (one-time use).
2. **Kondisi Blokir Mutlak (Blocking Rules)**: Transaksi Admin dilarang keras disimpan jika:
   - Terjadi kegagalan pembacaan struktur berkas PDF.
   - Nomor PL JNE atau nomor connote sudah pernah tercatat di database (duplikasi).
   - User Name JNE pada PDF terdaftar milik cabang lain (bukan cabang akun Admin).
3. **Penyimpanan Catatan Non-Blocking**: Jika terdapat peringatan non-fatal (seperti perbedaan total atau nama berkas PDF yang pernah diunggah sebelumnya), transaksi tetap dapat disimpan dan peringatan tersebut otomatis dicatat pada kolom `catatan_ekstraksi`.

### F. Daftar Pengecekan Silang & Peringatan (Amber Alerts)
Pengecekan silang memunculkan peringatan informatif tanpa membatalkan proses ekstraksi (bukan error fatal):
1. **Packing List**:
   - $\text{Total} - \text{Disc Charge} - \text{e-Voucher} \neq \text{Grand Total}$ pada PDF (selisih $> 0,01$).
   - $\sum(\text{Freight Charge})$ baris connote $\neq \text{Total}$ ringkasan.
   - $\sum(\text{Commission Amount})$ baris connote $\neq \text{Discount Charge}$ ringkasan.
   - Jumlah baris connote $\neq$ akumulasi Qty.
   - No. PL JNE sudah pernah ada di database (*"Nomor PL JNE ini sudah pernah diinput."*).
   - User Name JNE tidak ditemukan di Master Cabang.
   - Cabang pada PDF berbeda dengan cabang akun Admin.
   - Dokumen memuat connote Cancel / COD yang tidak dihitung.
   - Nama file PDF sudah pernah diunggah sebelumnya.
2. **Cashless**:
   - $\sum(\text{Cnote Amount}) \neq$ total yang tercetak pada PDF.
   - $\sum(\text{Goods Val}) \neq$ total yang tercetak pada PDF.
   - Nomor connote kembar di dalam dokumen PDF yang sama (ditandai dengan flag duplikat dan tooltip).
   - Nomor connote sudah pernah tercatat sebelumnya di database (ditandai dengan flag duplikat dan tooltip).
   - Terdapat User Id yang berbeda-beda di dalam satu dokumen.
   - Baris connote yang tidak cocok pola dikembalikan sebagai teks peringatan (tidak dibuang diam-diam). Parser telah dilengkapi sistem toleransi multi-tier (Tier 1 regex fleksibel yang mendukung kode layanan bervariasi seperti `JTR5_23`, `REG-23` serta teks menempel seperti `4ISMA` dan `40,000.00CGK10404`, serta Tier 2 anchor-based fallback).
   - Nama file PDF sudah pernah diunggah sebelumnya.

### D. Batasan & Pertanyaan Terbuka untuk Pemilik Usaha
1. **Batasan Teknis**:
   - Hanya mendukung PDF berbasis teks murni (vektor teks dari sistem JNE). PDF hasil foto/scan gambar kamera tidak didukung karena tidak menggunakan OCR.
   - Modul Biaya Operasional dan Komisi Bulanan belum didukung ekstraksi PDF karena belum ada format dokumen standar dari JNE.
2. **Pertanyaan Terbuka untuk Pemilik Usaha**:
   - *(a) Apakah format dokumen Packing List dan Cashless bervariasi antar-agen atau antar-versi sistem JNE pusat?*
   - *(b) Apakah connote dengan status `Approved = N` pada lembar Cashless boleh disimpan ke sistem, ataukah harus dibuang/dilewati? (Saat ini sistem menyimpannya sebagai arsip sesuai dokumen fisik).*
   - *(c) Apakah field `jumlah_paket` pada Packing List sebaiknya selalu mengikuti jumlah baris connote atau akumulasi nilai Qty? (Saat ini sistem menggunakan jumlah baris connote).*

---

## VII. DEPLOYMENT VIA CLOUDFLARE TUNNEL & PENGATURAN PRODUKSI

### A. Latar Belakang & Masalah Sebelumnya
Saat aplikasi diakses melalui domain publik (`https://jne.f-fantasy.site`) via Cloudflare Tunnel:
1. **Loop Redirect & Sesi Hilang (Login Balik ke Login)**: Koneksi dari daemon `cloudflared` ke aplikasi berjalan lewat HTTP lokal (`http://localhost:8000`). Karena proxy belum dipercaya (*untrusted proxy*), Laravel menganggap skema koneksi adalah HTTP, sehingga menghasilkan redirect `http://` dan cookie sesi tanpa atribut `Secure`. Peramban modern menolak mengirim cookie tidak aman ke origin HTTPS, memicu error 419 (*Page Expired*) dan redirect loop.
2. **Tampilan Berantakan (Mixed Content)**: URL aset (`asset('css/app.css')`, `asset('js/app.js')`) dan action formulir di-generate dengan skema `http://`, yang diblokir oleh browser di halaman HTTPS.
3. **Throttling Salah Sasaran**: Seluruh pengguna internet terbaca memiliki IP `127.0.0.1`, sehingga pembatasan rate limit login dan unggah PDF berlaku global untuk semua pengguna sekaligus.

### B. Solusi yang Diterapkan di Sisi Aplikasi (Laravel 11)
1. **Trusted Proxies (`bootstrap/app.php`)**:
   - Mengaktifkan `$middleware->trustProxies(at: ...)` yang membaca `TRUSTED_PROXIES` dari environment (default `127.0.0.1,::1` untuk tunnel lokal, atau `*` bila server terisolasi penuh).
   - Memastikan header `X-Forwarded-For`, `X-Forwarded-Proto`, dan `X-Forwarded-Host` dipercaya, sehingga IP pengunjung asli terbaca benar dan skema HTTPS terdeteksi.
2. **Skema URL Dinamis (`app/Providers/AppServiceProvider.php`)**:
   - Menambahkan pengondisian `URL::forceScheme('https')` khusus saat `APP_ENV=production` atau `APP_URL` menggunakan skema HTTPS dan diakses di luar localhost biasa. Akses lokal langsung (`http://localhost`) tetap berjalan normal tanpa gangguan SSL.
3. **Konfigurasi Lingkungan Produksi (`.env.example` dan `.env`)**:
   - `APP_URL=https://jne.f-fantasy.site`
   - `APP_ENV=production`
   - `APP_DEBUG=false`
   - `SESSION_SECURE_COOKIE=true`
   - `SESSION_SAME_SITE=lax`
   - `SESSION_DOMAIN=null`
   - `TRUSTED_PROXIES=127.0.0.1,::1`

### C. Batas Upload & Ekstraksi PDF
- Konfigurasi `config/ekstraksi.php`: `max_kb` bernilai 2048 KB (2MB).
- Pengaturan PHP yang direkomendasikan untuk produksi:
  - `upload_max_filesize = 10M`
  - `post_max_size = 12M`
  - `memory_limit = 256M`
  - `max_execution_time = 120`
- Template konfigurasi telah disediakan di `docs/deploy/php-tuning.ini`.

### D. Rekomendasi Web Server (Transisi dari `php artisan serve`)
`php artisan serve` berbasis PHP Built-in Server yang bersifat single-threaded dan rentan macet (*freeze*) saat ada banyak permintaan paralel atau saat mengeksekusi proses berat (seperti pembuatan PDF laporan DomPDF). Untuk pemakaian multi-pengguna yang andal:
- **Rekomendasi Utama**: Beralih ke **Nginx + PHP-FPM** (konfigurasi contoh tersedia di `docs/deploy/nginx-jne.conf`) atau **Apache + PHP-FPM** (`docs/deploy/apache-jne.conf`).
- Pastikan daemon `cloudflared` dipasang sebagai background service dengan auto-restart (`sudo cloudflared service install`, panduan di `docs/deploy/cloudflared-service-guide.md`).
- Pastikan database MariaDB hanya mendengarkan loopback interface `127.0.0.1:3306` (terverifikasi aman, tidak terbuka ke publik).

### E. Pengingat Keamanan Penting untuk Pemilik Usaha
1. **Ganti Password Default Segera**: Kredensial bawaan seeder (`owner_utama` dan `admin_operasional`) wajib segera diganti melalui antarmuka atau database sebelum digunakan dalam operasional nyata.
2. **Pastikan `APP_DEBUG=false`**: Mencegah kebocoran struktur kode, rincian database, dan environment variable pada halaman error.
3. **Aktifkan Cloudflare Access (Zero Trust)**: Lindungi domain `jne.f-fantasy.site` dengan verifikasi email OTP di level Cloudflare sebelum mencapai web server lokal (panduan lengkap di `docs/DEPLOY_CLOUDFLARE.md`).
4. **Backup Rutin Database**: Jalankan penjadwalan backup database MariaDB secara berkala (`mysqldump`) ke media penyimpanan terpisah yang aman.

---

## VIII. REFACTORING PARSER CASHLESS BERBASIS JANGKAR HO (ANCHOR-BASED SPLITTING)

### A. Masalah Sebelumnya
1. **Wrapping Teks Multi-baris (Line Break Fragility)**: Pada nama merchant yang panjang dan terpecah menjadi 2 atau 3 baris di PDF (contoh: baris 5 `AYAH AISYAH DAN\nRAFFA`), parsing per-baris konvensional (`explode("\n")`) memotong nama merchant atau membuang baris berikutnya karena tidak mengandung kolom lengkap.
2. **Teks Kolom Menempel (Glued Fields)**: Pada hasil ekstraksi vektor teks PDF, nomor urut sering menempel ke nama merchant (contoh: `1ANA`, `4ISMA`), dan Cnote Amount sering menempel ke kode Destination (contoh: `26,000.00SRG22216`, `40,000.00CGK10404`).
3. **Karakter Layanan & Nomor Connote Bervariasi**: Kode layanan kurir JNE dapat memiliki format bergaris bawah atau karakter khusus (contoh: `JTR5_23`), dan nomor connote memiliki berbagai format alfanumerik serta tanda hubung (contoh: `JNRC-2003992170`, `TG3580852071`, `JT46651972569`, `KAJ0308905412997`).

### B. Solusi Arsitektur Baru
1. **Penyambungan Teks & Normalisasi Whitespace**: Seluruh teks tabel connote disambung menjadi satu string kontinu dengan penggantian whitespace berulang (`\n`, `\r`, `\t`, spasi ganda) menjadi satu spasi tunggal. Hal ini menjamin nama merchant multi-baris otomatis tersambung utuh dengan spasi tunggal (`"AYAH AISYAH DAN RAFFA"`).
2. **Pemecahan Rekam Berdasarkan Jangkar `HO-<angka>-<angka>`**:
   - Menemukan semua offset jangkar `HO-\d+-\d+`.
   - Prefix sebelum jangkar berisi nomor urut dan nama merchant.
   - Pemisahan nomor urut dilakukan dengan mencocokkan nomor urut yang diharapkan (`$expectedRow`), sehingga jika merchant diawali angka atau menempel (`1ANA`), nomor urut terpotong dengan akurat.
3. **Pemisahan Field Toleran (Tier 1 & Tier 2 Fallback)**:
   - **Cnote No**: Ditangkap sebagai token tepat sebelum flag persetujuan `Y`/`N` dengan dukungan karakter `[A-Za-z0-9_-]+`.
   - **Cnote Amount & Destination**: Pola `([\d,]+\.\d{2})\s*([A-Za-z0-9_-]+)` memisahkan nilai desimal dua angka dari kode destinasi baik menempel maupun berjarak spasi.
   - **Kode Layanan**: Mendukung alfanumerik dan garis bawah (`[A-Za-z0-9_-]+`).
   - **Tiga Angka Terakhir**: Menjamin Qty, Weight, dan Goods Val (`##,###.##` atau `-`) terambil tepat di ujung record, dan sisa teks berikutnya otomatis diteruskan sebagai prefix record berikutnya.
4. **Pengaman & Validasi Terjaga**:
   - Validasi celah nomor urut connote tetap aktif.
   - Cross-check akumulasi Cnote Amount dan Goods Val terhadap baris total cetak PDF tetap berlaku.
   - Baris yang rusak atau gagal diparsing dilaporkan secara transparan sebagai peringatan (tidak dibuang diam-diam).
   - Pengujian otomatis mencakup fixture baru `CL_131126.txt` (5 connote, 0 peringatan), fixture lama `cl041126.txt`, `CL_061126.txt`, `CL_071126.txt`, dan baris uji toleransi `JT46651972569`.


