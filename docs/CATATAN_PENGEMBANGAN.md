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
| **Pengujian Otomatis** | PHPUnit Feature & Unit Test Suite (**53 Test Cases, 386 Assertions - 100% PASS**) |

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
        string created_by FK
    }
```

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

## 5. Aturan Izin Edit & Hapus Transaksi (Laravel Policies)

Sistem menggunakan Laravel Policies (`PackingListPolicy`, `CashlessPolicy`, `OperasionalPolicy`, `KomisiPolicy`) dengan timezone `Asia/Jakarta`:

| Modul Transaksi | Aksi | Hak Akses Owner | Hak Akses Admin | Pesan Error Otorisasi (403) |
| :--- | :--- | :--- | :--- | :--- |
| **Packing List** | **Edit (PUT)** | Bebas kapan saja, seluruh cabang | **Hanya hari ini** (WIB) & hanya cabangnya | *"Packing List hanya dapat diubah pada hari yang sama saat dibuat. Hubungi Owner."* |
| **Packing List** | **Hapus (DELETE)** | Diizinkan | **Ditolak total** | *"Anda tidak berwenang melakukan aksi ini."* |
| **Transaksi Cashless** | **Edit (PUT)** | Bebas kapan saja, seluruh cabang | **Hanya hari ini** (WIB) & hanya cabangnya | *"Transaksi Cashless hanya dapat diubah pada hari yang sama saat dibuat. Hubungi Owner."* |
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

## 11. Tiga Pertanyaan Konfirmasi Keputusan Pemilik (Owner Checkpoints)

Berikut 3 pertanyaan strategis yang dicatat untuk dikonfirmasikan kepada pemilik:

1. **Komisi Transaksi Cashless**:
   *Saat ini transaksi Cashless disimpan murni sebagai arsip dan tidak dihitung ke pendapatan/laba. Apakah di masa mendatang transaksi cashless dari dokumen JNE akan mendapatkan persentase komisi tertentu dari kantor pusat, dan jika ya, berapa persentase atau rumus komisinya?*

2. **Perlakuan Finansial Transfer Komisi Bulanan**:
   *Apakah transfer komisi bulanan dari kantor pusat merupakan uang masuk tambahan di luar komisi Packing List harian, ataukah sebenarnya merupakan pencairan komisi Packing List harian yang ditransfer secara berkala? (Saat ini sistem mendukung kedua opsi melalui setting `LABA_INCLUDE_KOMISI` di config).*

3. **Status Approved pada Dokumen Cashless**:
   *Pada lembar dokumen Cashless JNE terdapat connote dengan status tertentu / Approved. Apakah sistem perlu menambahkan pencatatan status per-connote atau pemilahan total approved vs non-approved untuk keperluan audit rekonsiliasi lanjutan?*

---

## 12. Fitur Ekstraksi PDF Otomatis (Packing List & Cashless)

### A. Prinsip & Alur Kerja
Fitur ekstraksi PDF dirancang khusus untuk mempermudah dan mempercepat input kasir/operator tanpa jalan pintas atau bypass keamanan data:
1. **Ekstraksi HANYA Mengisi Form**: Dokumen PDF tidak pernah disimpan secara otomatis ke database.
2. **File PDF Bersifat Sementara**: File diunggah ke memori/direktori temporer sistem, dibaca teksnya oleh parser, lalu langsung dibuang tanpa meninggalkan berkas apa pun di storage aplikasi. Isi PDF atau data pelanggan tidak pernah dicatat ke sistem log.
3. **Pemeriksaan Operator**: Setelah form terisi, operator memeriksa ulang nilai yang diekstrak, mengoreksi bila ada peringatan, lalu menekan tombol **Simpan Transaksi**.
4. **Validasi & Policy Penuh**: Seluruh validasi backend, perhitungan ulang Grand Total, pencegahan duplikasi, dan otorisasi role/cabang tetap berjalan 100% ketat saat data disimpan.
5. **Pustaka Parser**: Menggunakan `smalot/pdfparser` (v2.13.1, PHP murni tanpa ekstensi C eksternal) yang terbukti membaca urutan kolom dan teks tabel dengan akurasi 100%.

### B. Peta Ekstraksi Data PDF ke Form

#### 1. Transaksi Packing List (`PL_4621.pdf`)
| Field Form | Sumber Teks PDF | Catatan / Pemrosesan |
| :--- | :--- | :--- |
| `no_pl_jne` | `Packing List # : PL/17/2510004621` | Dipecah menjadi kode prefix (`17`) dan nomor urut 10 digit (`2510004621`). Kode prefix tidak diasumsikan statis. |
| `tanggal_pl` | `Date : 31-OCT-2026` | Dikonversi dari format singkatan bulan Inggris ke `d-m-Y` (`31-10-2026`) untuk Flatpickr. |
| `id_cab` | `User Name : BASECLG` | Dicocokkan ke `cabangs.user_name_jne`. Untuk Admin, cabang diproteksi otomatis ke cabang akunnya. |
| `jumlah_paket` | Baris tabel connote utama | Dihitung dari baris connote tabel utama saja (20 baris). Connote Cancel / COD **tidak dihitung**. |
| `total` | Blok ringkasan akhir: `Total 436,000.00` | Nilai format desimal Inggris diparse dengan `NumberParser` dan diformat ke Rupiah Indonesia (`436.000,00`). |
| `discount_charge` | Blok ringkasan akhir: `Disc Charge 94,876.35` | Diformat ke Rupiah Indonesia (`94.876,35`). |
| `e_voucher` | Blok ringkasan akhir: `e-Voucher 0.00` | Diformat ke Rupiah Indonesia (`0,00`). |
| `grand_total` | Formula otomatis: $\text{Total} - \text{e-Voucher} - \text{Disc Charge}$ | Dihitung ulang via JS & backend (`341.123,65`). Tercetak PDF disimpan sebagai data pembanding. |
| `ket_trx_pl` | - | Sengaja **TIDAK DIISI** agar operator memberi catatan manual jika perlu. |

#### 2. Transaksi Cashless (`cl041126.pdf`)
| Field Form | Sumber Teks PDF | Catatan / Pemrosesan |
| :--- | :--- | :--- |
| `tanggal_cashless` | `Periode : 04-NOV-2026 s/d 04-NOV-2026` | Mengambil tanggal awal periode (`04-11-2026`). Peringatan bila periode rentang lebih dari 1 hari. |
| `id_cab` | Kolom `User Id` (contoh: `BASECLG`) | Dicocokkan ke `cabangs.user_name_jne`. Admin diproteksi ke cabangnya. |
| `merchant` | Teks antara no urut dan nomor HO | Menggunakan jangkar `HO-\d+-\d+`. Mendukung nama berspasi (contoh: `SHOPEE SELLER`, `AULIA ALGHIFARY`). |
| `user_id_jne` | Kolom `User Id` | Contoh: `BASECLG`. |
| `cnote_no` | Kolom `Cnote No.` | Contoh: `TG3582542741`, `CM27682810694`. |
| `approved` | Kolom `Approved` | `Y` atau `N`. |
| `cnote_amount` | Kolom `Cnote Amount` | Nilai connote rupiah, diparse & diformat. |
| `destination` | Kolom `Destination` | Kode tujuan (contoh: `BKI10039`, `MGL10107`). |
| `services` | Kolom `Services` | Kode layanan (contoh: `REG23`, `CTC23`). |
| `goods_val` | Kolom `Goods Val.` | Nilai barang (contoh: `299.000,00`, `500,00`). |
| *Kolom Dikecualikan* | `HO No.`, `Created Date`, `QTY`, `Weight`, `No.` | **Sengaja TIDAK diambil dan TIDAK disimpan**. |

### C. Daftar Pengecekan Silang & Peringatan (Amber Alerts)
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
2. **Cashless**:
   - $\sum(\text{Cnote Amount}) \neq$ total yang tercetak pada PDF.
   - $\sum(\text{Goods Val}) \neq$ total yang tercetak pada PDF.
   - Nomor connote kembar di dalam dokumen PDF yang sama (ditandai dengan flag duplikat dan tooltip).
   - Nomor connote sudah pernah tercatat sebelumnya di database (ditandai dengan flag duplikat dan tooltip).
   - Terdapat User Id yang berbeda-beda di dalam satu dokumen.
   - Baris connote yang tidak cocok pola dikembalikan sebagai teks peringatan (tidak dibuang diam-diam).

### D. Batasan & Pertanyaan Terbuka untuk Pemilik Usaha
1. **Batasan Teknis**:
   - Hanya mendukung PDF berbasis teks murni (vektor teks dari sistem JNE). PDF hasil foto/scan gambar kamera tidak didukung karena tidak menggunakan OCR.
   - Modul Biaya Operasional dan Komisi Bulanan belum didukung ekstraksi PDF karena belum ada format dokumen standar dari JNE.
2. **Pertanyaan Terbuka untuk Pemilik Usaha**:
   - *(a) Apakah format dokumen Packing List dan Cashless bervariasi antar-agen atau antar-versi sistem JNE pusat?*
   - *(b) Apakah connote dengan status `Approved = N` pada lembar Cashless boleh disimpan ke sistem, ataukah harus dibuang/dilewati? (Saat ini sistem menyimpannya sebagai arsip sesuai dokumen fisik).*
   - *(c) Apakah field `jumlah_paket` pada Packing List sebaiknya selalu mengikuti jumlah baris connote atau akumulasi nilai Qty? (Saat ini sistem menggunakan jumlah baris connote).*
