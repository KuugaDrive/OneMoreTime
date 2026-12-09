# Panduan Build Aplikasi Desktop Windows (.exe) Offline

Dokumen ini menjelaskan langkah memindahkan proyek dari server/Linux ke komputer Windows dan membungkusnya menjadi installer `.exe` standalone offline menggunakan **NativePHP Electron**.

---

## 1. Prasyarat di Komputer Windows

Pastikan perangkat Windows yang digunakan untuk build sudah terpasang:
1. **PHP 8.2 atau 8.3** (ekstensi aktif: `pdo_sqlite`, `sqlite3`, `mbstring`, `openssl`, `fileinfo`, `zip`, `gd`, `dom`, `xml`, `curl`).
2. **Composer** versi terbaru.
3. **Node.js 20 LTS** (atau 18/22 LTS) beserta `npm`.

---

## 2. File yang Wajib Ikut Dipindahkan ke Windows

Salin seluruh folder proyek ke Windows (misalnya ke `C:\Projects\JNE`). Pastikan file berikut **ikut terbawa**:
- Folder `public/vendor/` (seluruh aset Bootstrap, Bootstrap Icons, Flatpickr, dan font Inter offline).
- File `database/initial_data.sqlite` (berisi data riil Anda saat ini: 26 Packing List, 24 Cashless, 96 detail connote, master cabang, pengguna, dll.).
- File `database/nativephp.sqlite` (opsional, untuk uji coba `php artisan native:serve`).
- **Jangan** menyalin folder `KumpulanPDF/` jika tidak ingin berkas PDF mentah ikut ada di komputer build (folder tersebut juga sudah dikecualikan di `config/nativephp.php`).

> **Catatan:** Jika sebelum pindah ke Windows ada tambahan data baru di MariaDB server, jalankan ulang perintah berikut di server agar snapshot SQLite selalu paling baru:
> ```bash
> php artisan app:export-sqlite --with-nativephp
> ```

---

## 3. Siapkan `.env` di Windows (Mode Offline)

Di folder proyek Windows, buat/sesuaikan file `.env` (salin dari `.env.example`), lalu pastikan nilai berikut terisi:

```env
APP_NAME="Sistem Administrasi Keuangan"
NAMA_USAHA="Gorda Raya"
APP_ENV=production
APP_DEBUG=false
APP_TIMEZONE=Asia/Jakarta
APP_URL=http://127.0.0.1

DB_CONNECTION=sqlite
SESSION_DRIVER=file
CACHE_STORE=file
QUEUE_CONNECTION=sync

LABA_BASIS=discount_charge
LABA_INCLUDE_KOMISI=false
KOMISI_TRANSFER_LAG_BULAN=0
EKSTRAKSI_TOKEN_TTL_MENIT=30
```

Lalu jalankan di PowerShell / Command Prompt (di dalam folder proyek):

```powershell
composer install --no-dev --optimize-autoloader
php artisan key:generate
php artisan config:clear
php artisan view:clear
```

---

## 4. Uji Coba Jalankan Desktop di Windows (Sebelum Build `.exe`)

Untuk memastikan jendela Electron terbuka dengan benar dan data riil tampil:

```powershell
php artisan native:install
php artisan native:serve
```

Periksa:
1. Halaman login tampil rapi meski internet komputer dimatikan.
2. Login dengan akun Owner/Admin Anda yang ada di database saat ini.
3. Pastikan 26 Packing List, 24 Cashless, filter bulan, dan menu **Sistem → Backup & Restore** tampil normal.
4. Uji unduh salah satu laporan PDF dan uji **Unduh Backup (.sqlite)**.

---

## 5. Build Installer `.exe` Produksi

Setelah uji coba beres, pastikan `APP_DEBUG=false` di `.env`, lalu jalankan:

```powershell
php artisan native:build win
```

Hasil file installer `.exe` akan muncul di folder `dist/`.

---

## 6. Perilaku Aplikasi Saat Pertama Kali Diinstal di PC Windows

1. Saat `.exe` dibuka pertama kali di komputer target, aplikasi otomatis membuat database SQLite di folder `%APPDATA%` Windows, menjalankan migrasi, lalu **otomatis menyalin seluruh data riil dari `database/initial_data.sqlite`** ke database aktif.
2. Pada pembukaan ke-2 dan seterusnya, data langsung dibaca dari database aktif di `%APPDATA%` sehingga semua transaksi baru tersimpan permanen di PC tersebut.
3. Gunakan menu **Sistem → Backup & Restore** secara rutin untuk mengunduh file `.sqlite` ke flashdisk/Google Drive sebagai cadangan.
