# Panduan Menjalankan Cloudflared sebagai Layanan Sistem (Systemd Service)

Saat ini cloudflared dijalankan manual di terminal (`cloudflared tunnel run <nama-tunnel>`). Jika terminal ditutup atau komputer restart, aplikasi tidak dapat diakses dari internet. Ikuti langkah berikut agar cloudflared berjalan otomatis sebagai background service:

---

### Langkah 1: Pastikan Konfigurasi Tunnel Benar
File konfigurasi berada di `~/.cloudflared/config.yml` atau `/etc/cloudflared/config.yml`.
Pastikan blok `ingress` mengarah ke web server lokal:

```yaml
tunnel: <TUNNEL_UUID>
credentials-file: /etc/cloudflared/<TUNNEL_UUID>.json

ingress:
  - hostname: jne.f-fantasy.site
    service: http://127.0.0.1:8000
  - service: http_status:404
```

> **Catatan Keamanan**: Simpan file kredensial JSON di folder `/etc/cloudflared` dengan izin akses terbatas (`chmod 600`).

---

### Langkah 2: Salin File Konfigurasi ke `/etc/cloudflared`
Layanan sistem Cloudflare mencari konfigurasi di `/etc/cloudflared/`:
```bash
sudo mkdir -p /etc/cloudflared
sudo cp ~/.cloudflared/*.json /etc/cloudflared/
sudo cp ~/.cloudflared/config.yml /etc/cloudflared/
```

---

### Langkah 3: Install Layanan Cloudflared
Jalankan perintah resmi dari cloudflared untuk mendaftarkan unit systemd:
```bash
sudo cloudflared service install
```
Perintah ini akan membuat file unit systemd di `/etc/systemd/system/cloudflared.service` dan mengaktifkannya saat booting.

---

### Langkah 4: Jalankan dan Periksa Status Layanan
```bash
# Mulai layanan
sudo systemctl start cloudflared

# Pastikan status 'active (running)'
sudo systemctl status cloudflared

# Aktifkan restart otomatis saat booting mesin
sudo systemctl enable cloudflared
```

---

### Langkah 5: Memeriksa Log Cloudflared
Bila terjadi gangguan konektivitas tunnel, periksa log dengan perintah:
```bash
sudo journalctl -u cloudflared -f
```
Tanda koneksi normal: Pesan `Registered tunnel connection with Cloudflare` (biasanya 4 koneksi edge server aktif).
