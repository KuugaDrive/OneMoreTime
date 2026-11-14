# Panduan Konfigurasi Dashboard Cloudflare (Langkah Manual untuk Pemilik Usaha)

Dokumen ini berisi panduan langkah-demi-langkah yang **wajib dikerjakan secara manual oleh Pemilik Usaha** pada dashboard Cloudflare ([dash.cloudflare.com](https://dash.cloudflare.com)) untuk domain **`jne.f-fantasy.site`**. 

> **Catatan Antarmuka**: Tampilan menu Cloudflare dapat mengalami pembaruan berkala dari waktu ke waktu. Jika nama menu sedikit berbeda, gunakan kotak pencarian (*Search*) di sidebar kiri dashboard Cloudflare.

---

## 1. Pengaturan SSL/TLS (Mencegah Loop Redirect & Memastikan Enkripsi Penuh)

Aplikasi telah dikonfigurasi untuk menerima lalu lintas aman (HTTPS). Cloudflare Tunnel menghubungkan server lokal Anda ke jaringan Cloudflare secara terenkripsi.

### Langkah-langkah:
1. Buka dashboard Cloudflare, pilih domain **`jne.f-fantasy.site`**.
2. Di menu navigasi sebelah kiri, klik **SSL/TLS** > **Overview**.
3. Pada opsi **Encryption mode**, pilih:
   - **Full** (atau **Full (strict)** bila tunnel menggunakan sertifikat valid).
   > **PERINGATAN KERAS**: **JANGAN** memilih mode **Flexible**! Mode *Flexible* akan menyebabkan masalah *infinite redirect loop* (halaman berputar-putar antara HTTP dan HTTPS tanpa henti) karena Cloudflare akan mengirimkan HTTP biasa ke server lokal sementara aplikasi mengharuskan koneksi HTTPS.
4. Buka sub-menu **SSL/TLS** > **Edge Certificates**:
   - Aktifkan toggle **Always Use HTTPS** ke posisi **On**. Fitur ini otomatis mengarahkan pengunjung yang mengetik `http://` ke `https://`.
   - Aktifkan toggle **Automatic HTTPS Rewrites** ke posisi **On**.

---

## 2. Pengaturan Caching (Mencegah Data Sensitif & Sesi Login Tersimpan di Cloudflare)

Aplikasi agen JNE memuat data keuangan real-time, token CSRF unik per sesi, dan laporan akuntansi. Halaman dinamis **TIDAK BOLEH** disimpan di cache Cloudflare.

### Langkah-langkah Membuat Cache Rule (Bypass Cache):
1. Di menu sidebar kiri, klik **Caching** > **Cache Rules**.
2. Klik tombol **Create rule**.
3. Beri nama aturan, contoh: `Bypass Cache Dinamis JNE`.
4. Pada bagian **When incoming requests match... (Field Expression)**, pilih opsi:
   - **Custom filter expression**.
   - Atur kondisi:
     - `Hostname` `equals` `jne.f-fantasy.site`
   *(Atau secara spesifik: `URI Path` `does not start with` `/css/` AND `URI Path` `does not start with` `/js/`)*.
5. Pada bagian **Cache eligibility**, pilih:
   - **Bypass cache**.
6. Klik **Deploy**.

### Cara Membersihkan Cache Lama (Purge Cache):
Jika sebelumnya ada halaman atau skrip lama yang sempat tersimpan di cache:
1. Klik **Caching** > **Configuration**.
2. Pada bagian **Purge Cache**, klik **Purge Everything**.
3. Konfirmasi dengan menekan tombol **Purge Everything**.

---

## 3. Pengaturan Keamanan & WAF (Web Application Firewall)

Aplikasi memiliki fitur unggah PDF berkas transaksi (`/transaksi/packing-list/ekstrak-pdf` dan `/transaksi/cashless/ekstrak-pdf`) serta form login/data keuangan. Aturan proteksi Cloudflare yang terlalu agresif dapat memicu pesan error **403 Forbidden** atau **Challenge Blocked**.

### Langkah-langkah Memeriksa Log Pemblokiran:
1. Di sidebar kiri, buka menu **Security** > **Events** (atau **Security** > **Analytics**).
2. Tinjau grafik aktivitas pemblokiran (*Activity Log*).
3. Jika terdapat permintaan metode `POST` ke domain `jne.f-fantasy.site` yang diblokir dengan kode aksi `Managed Challenge`, `Block`, atau `JS Challenge`:
   - Catat rute URI (`/transaksi/packing-list/ekstrak-pdf`, `/login`, dsb.) dan aturan pemicunya (*Rule ID* atau *Service*).

### Menyesuaikan Bot Fight Mode:
1. Buka menu **Security** > **Bots**.
2. Perhatikan status **Bot Fight Mode**:
   - Fitur ini terkadang menandai proses unggah payload multipart PDF berukuran besar dari browser pengguna sebagai ancaman bot otomatis (*false positive*).
   - Jika karyawan mengalami kendala unggah berkas PDF gagal terus-menerus dengan status 403, ubah pengaturan Bot Fight Mode ke mode pemantauan (*Log only*) atau tambahkan aturan pengecualian (WAF Exception).

### Membuat WAF Exception (Bila Dibutuhkan):
1. Buka menu **Security** > **WAF** > **Custom Rules**.
2. Buat aturan pengecualian khusus untuk IP cabang atau rute unggah:
   - Kondisi: `URI Path` `in` `{"/transaksi/packing-list/ekstrak-pdf" "/transaksi/cashless/ekstrak-pdf"}`
   - Action: **Skip** (pilih komponen Managed Rules yang ingin dilewati, tanpa mematikan proteksi global).

---

## 4. Opsi Optimalisasi Konten (Speed / Optimization)

Beberapa fitur optimasi Cloudflare dapat mengubah struktur file JavaScript dan formulir HTML di peramban, yang berisiko merusak fungsionalitas modul kalkulasi frontend.

### Langkah-langkah Penyesuaian:
1. Buka menu **Speed** > **Optimization** > **Content Optimization**:
   - **Rocket Loader**: Atur ke **Off** (Nonaktifkan).  
     *Alasan*: Rocket Loader menunda eksekusi berkas JavaScript `app.js` dan pustaka Bootstrap/Flatpickr. Hal ini dapat menyebabkan event listener modal dialog, pemilih tanggal (*date picker*), dan kalkulasi diskon tidak berfungsi.
   - **Auto Minify**: Nonaktifkan centang untuk **HTML** dan **JavaScript** (cukup aktifkan CSS jika diinginkan).
2. Buka menu **Scrape Shield**:
   - **Email Address Obfuscation**: Atur ke **Off** bila terdapat format ID atau connote yang menyerupai pola alamat email agar tidak diubah menjadi teks acak oleh Cloudflare.

---

## 5. Cloudflare Zero Trust / Cloudflare Access (Lapisan Keamanan Tambahan)

Karena aplikasi memuat data omzet, biaya operasional, dan komisi agen JNE, Anda dapat memasang lapisan login tambahan (Zero Trust Access) di depan domain. Karyawan wajib memasukkan email resmi dan kode OTP sebelum dapat mengakses aplikasi web.

### Langkah-langkah Mengaktifkan Cloudflare Access:
1. Masuk ke dashboard Cloudflare, buka menu **Zero Trust** di bilah navigasi kiri.
2. Buka **Access** > **Applications** > klik **Add an application**.
3. Pilih tipe **Self-hosted**.
4. Isi data aplikasi:
   - **Application name**: `Sistem Keuangan JNE`
   - **Session Duration**: `24 Hours`
   - **Application domain**: `jne.f-fantasy.site`
5. Tentukan aturan kebijakan akses (*Policies*):
   - **Policy name**: `Akses Karyawan & Owner`
   - **Action**: `Allow`
   - **Configure rules**: Tambahkan `Include` > `Emails` (masukkan daftar alamat email pemilik dan karyawan yang berhak).
6. Simpan konfigurasi (*Save application*).
7. Pengguna yang membuka `https://jne.f-fantasy.site` kini akan diminta memasukkan kode OTP email terlebih dahulu sebelum melihat halaman login Laravel, memberikan perlindungan ganda terhadap serangan internet terbuka.

---

## 6. Panduan Membaca Pesan Error Cloudflare yang Sering Terjadi

| Kode Error | Tampilan di Browser | Penyebab Utama | Tindakan Perbaikan |
|---|---|---|---|
| **502 Bad Gateway** | *Bad Gateway / Host Error* | Server Laravel lokal mati, port 8000 tidak aktif, atau koneksi ditolak lokal. | Periksa apakah container Docker/PHP-FPM atau `artisan serve` sedang berjalan (`ps aux \| grep php`). Jalankan kembali web server lokal. |
| **524 A Timeout Occurred** | *Cloudflare 524 A timeout occurred* | Server lokal membutuhkan waktu > 100 detik untuk merespons (misal render DomPDF laporan tahunan yang sangat besar atau proses macet pada server single-thread). | Beralihlah ke PHP-FPM multi-worker; batasi rentang tanggal laporan PDF yang diunduh agar tidak melebihi kapasitas memori. |
| **1033 Argo Tunnel Error** | *Error 1033: Argo Tunnel error* | Layanan `cloudflared` pada mesin lokal terhenti atau tidak terhubung ke Cloudflare Edge. | Periksa status layanan tunnel di terminal: `sudo systemctl status cloudflared` atau jalankan ulang `cloudflared tunnel run`. |
| **403 Forbidden / Challenge** | *Attention Required! \| Cloudflare* | Permintaan diblokir oleh WAF, Bot Fight Mode, atau aturan IP Cloudflare. | Periksa menu **Security > Events** di Cloudflare Dashboard; beri izin/pengecualian untuk alamat IP atau rute yang valid. |
| **419 Page Expired** | *419 \| Halaman Kedaluwarsa* | Cookie sesi tidak terkirim atau token CSRF kedaluwarsa akibat koneksi tidak aman (HTTP). | Masalah ini telah diperbaiki di aplikasi melalui konfigurasi *Trusted Proxies* dan *Secure Cookies*. Pastikan selalu membuka aplikasi lewat `https://` dan bersihkan cache browser. |
