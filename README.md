# Sistem Manajemen Agenda Rapat Universitas Andalas

> Aplikasi manajemen agenda rapat, absensi digital berbasis QR Code, dan distribusi notulen untuk lingkungan universitas.

## 📋 Tentang Proyek

Sistem Manajemen Agenda Rapat Universitas Andalas adalah sistem berbasis web yang dirancang untuk menyederhanakan siklus hidup penyelenggaraan rapat di lingkungan universitas mulai dari penjadwalan agenda, generate QR Code absensi, pencatatan kehadiran peserta secara digital, hingga distribusi notulen hasil rapat via email.

Sistem ini melayani tiga jenis pengguna:
- **Administrasi** — mengelola siklus penuh agenda rapat, dari perencanaan hingga dokumentasi kehadiran.
- **Notulen** — mendokumentasikan dan mendistribusikan hasil rapat setelah pelaksanaan.
- **Peserta/Tamu** — menghadiri rapat dan mengisi absensi tanpa perlu memiliki akun (guest access).

## ✨ Fitur Utama

### 👤 Administrasi
- Autentikasi (login) berbasis peran
- CRUD agenda rapat (pembahasan, tanggal, waktu, lokasi, narasumber, unit penyelenggara)
- Generate & kirim info agenda otomatis ke peserta setelah agenda disimpan
- Generate QR Code absensi per agenda, dapat dicetak beserta dokumen undangan
- Cetak daftar hadir peserta beserta tanda tangan digital
- Kelola data master Unit/Fakultas dan Lokasi/Ruang Rapat
- Laporan & rekapitulasi kehadiran per unit kerja

### 📝 Notulen
- Upload dokumen notulen (PDF/DOCX) untuk agenda yang telah selesai
- Melihat daftar agenda beserta status kelengkapan notulen (belum/draft/selesai diunggah)
- Kirim notifikasi email berisi notulen ke peserta terkait, dengan log riwayat pengiriman per penerima

### 🙋 Peserta / Publik (tanpa login)
- Mengakses info agenda rapat melalui link publik atau layar display per lokasi
- Scan QR Code untuk mengisi form absensi (identitas, jabatan, instansi, tanda tangan digital)
- Sistem otomatis mencocokkan data peserta dengan undangan (member) yang sudah terdaftar

## 🗂️ Aktor Sistem

| Aktor | Akses | Deskripsi |
|---|---|---|
| Administrasi | Login wajib | Bertanggung jawab penuh atas siklus hidup agenda rapat |
| Notulen | Login wajib | Mendokumentasikan hasil rapat sebagai arsip resmi |
| Peserta/Absen | Tanpa login (guest) | Menghadiri rapat & mengisi absensi via QR Code/link publik |

## 🧱 Struktur Basis Data (ERD)

Entitas utama dalam sistem:

- `USERS` — akun internal (Administrasi/Notulen)
- `UNIT` — data master fakultas/direktorat/lembaga
- `LOKASI` — ruang rapat, terhubung ke `UNIT`
- `AGENDA` — data inti rapat (nomor surat, pembahasan, deskripsi, jadwal, QR code)
- `AGENDA_MEMBER` — relasi agenda–peserta beserta peran (peserta/narasumber/moderator)
- `MEMBER` — data peserta/narasumber
- `ABSENSI` — pencatatan kehadiran & tanda tangan digital
- `LAMPIRAN` — dokumen notulen/hasil rapat
- `EMAIL_LOG` — riwayat pengiriman email notulen per penerima
- `ACTIVITY_LOG` — audit trail aktivitas sistem

Diagram ERD lengkap tersedia di folder [`/docs`](./docs).

## 🛠️ Teknologi

- **Backend**: PHP (Yii2 Framework)
- **Database**: MySQL
- **Frontend**: Yii2 View (PHP Template) / HTML, CSS, JavaScript, Bootstrap
- **Lainnya**: Library QR Code generator, signature pad (tanda tangan digital), library kirim email (SMTP/Mailer)

## 📐 Dokumentasi Perancangan

Proyek ini disusun dengan dokumentasi SKPL lengkap:
- Use Case Diagram & Deskripsi Use Case
- Scenario Diagram (11 use case)
- Activity Diagram (11 use case)
- Sequence Diagram (11 use case)
- Entity Relationship Diagram (ERD)
- Desain UI/UX per halaman (Wireframe/Mockup)

Dokumen lengkap tersedia di folder [`/docs`](./docs).

---

## 🚀 Menjalankan dengan Docker (disarankan)

### Prasyarat
- Docker Desktop / Docker Engine 24+
- Docker Compose v2

### Development

```bash
# 1. Siapkan konfigurasi environment
cp .env.example .env
#   (opsional) ubah password & COOKIE_VALIDATION_KEY di .env

# 2. Jalankan stack (php + mysql + phpmyadmin)
docker compose up -d

# 3. Buka aplikasi
#   Aplikasi     : http://localhost:8000
#   phpMyAdmin   : http://localhost:8081
#   MySQL        : localhost:3307
```

Saat pertama kali dijalankan, container otomatis:
1. meng-install dependency Composer (bila `vendor/` belum ada),
2. menunggu MySQL siap,
3. menjalankan `php yii migrate` (termasuk data seed).

Akun seed untuk development: **admin / admin123** dan **notulen1 / notulen123**.

### Production

```bash
# 1. Isi SEMUA nilai di .env (password DB & COOKIE_VALIDATION_KEY wajib diisi)
cp .env.example .env
php -r "echo bin2hex(random_bytes(32));"   # contoh generate kunci acak

# 2. Build image
docker compose -f docker-compose.prod.yml build

# 3. Jalankan
docker compose -f docker-compose.prod.yml up -d
```

Di mode production (`APP_ENV=prod`):
- Gii & Debug Toolbar **tidak terdaftar** sama sekali;
- error tidak ditampilkan ke pengguna;
- bila `ADMIN_PASSWORD`/`NOTULEN_PASSWORD` tidak diisi, seeder membuat password **acak** dan menampilkannya sekali di log container.

### Perintah berguna

```bash
# Migrasi
docker compose exec php php yii migrate

# Cek status migrasi
docker compose exec php php yii migrate/history

# Pindahkan file lama dari webroot ke storage (setelah upgrade)
docker compose exec php php yii storage/migrate --dry-run
docker compose exec php php yii storage/migrate

# Jalankan test (database test terpisah: yii2basic_test)
docker compose exec php sh -c 'php vendor/bin/codecept run Unit,Functional'

# Lihat log
docker compose logs -f php
```

---

## 🚀 Instalasi tanpa Docker (manual)

```bash
# Clone repository
git clone https://github.com/ChantikaAurora/agenda-meeting-unand.git
cd agenda_meeting

# Install dependencies
composer install

# Konfigurasi environment
cp .env.example .env
# sesuaikan DB_HOST/DB_NAME/DB_USER/DB_PASSWORD di .env

# Migrasi database
php yii migrate

# Jalankan server lokal
php yii serve
```

## 🔒 Catatan Keamanan

Perbaikan keamanan yang sudah diterapkan:

1. **Debug/Gii mati di production.** `web/index.php` & `yii` membaca `APP_ENV`/`APP_DEBUG`. Gii (yang bisa menulis file PHP) dan Debug Toolbar hanya aktif saat `YII_ENV=dev`.
2. **Kontrol akses menyeluruh.** `NotulisController`, `CetakController`, `FileController`, dll. memakai `AccessControl`. Halaman internal menuntut login + izin yang sesuai.
3. **File di luar webroot.** Notulen, lampiran, tanda tangan, dan QR disimpan di `storage/` (di luar `web/`) dan hanya bisa diambil lewat `FileController` yang memeriksa izin. Nama file acak sehingga tidak membocorkan nomor identitas.
4. **Endpoint lookup absensi dibatasi.** Hanya mencari peserta yang diundang ke agenda terkait (bukan seluruh database), dengan pembatasan laju (rate limit) per IP.
5. **Anti brute-force login.** Setelah 3 kali gagal muncul captcha; setelah 10 kali gagal dalam 5 menit, login diblokir sementara.
6. **Validasi upload diperketat.** Cek ekstensi + MIME asli + penolakan file berisi kode PHP.
7. **Dompdf tanpa akses jaringan** (`isRemoteEnabled=false`) untuk mencegah SSRF/LFI.
8. **Security headers** (CSP, X-Frame-Options, X-Content-Type-Options, Referrer-Policy, Permissions-Policy) dipasang di level Apache.
9. **Tidak ada aset CDN pihak ketiga.** `signature_pad` di-vendor lokal; fallback QR eksternal dihapus.
10. **Kredensial seed tidak lagi hardcoded** di production (dibaca dari environment / di-generate acak).
11. **`cookieValidationKey` dibaca dari environment**, bukan di-commit di source.
12. **Directory listing dimatikan.** Vhost menimpa `Options Indexes` bawaan base image dengan `Options -Indexes`, dan modul `autoindex` di-disable. Mengakses `/uploads/` kini menjawab **403**, bukan daftar file.
13. **Versi server disembunyikan.** `ServerTokens Prod` + `ServerSignature Off` (bawaan image membocorkan versi Apache/OS), dan `expose_php=Off` menyembunyikan versi PHP. Modul `status` (`/server-status`) di-disable.
14. **Folder upload warisan (`web/uploads/`) ditolak total lewat HTTP** (`.htaccess` `Require all denied`). File tetap dibaca langsung dari disk oleh `FileStorage` (bukan lewat URL), jadi migrasi file lama tidak terputus. Jalankan `php yii storage/migrate` untuk memindahkannya ke `storage/`.
15. **Data pribadi peserta tidak ikut ter-commit.** `.gitignore` mengabaikan seluruh isi `web/uploads/`; hanya `.htaccess`/`.gitkeep` yang dilacak git.

> Untuk HTTPS, aktifkan baris HSTS di `docker/apache/security-headers.conf` setelah sertifikat TLS terpasang.

## 👤 Pengembang

**Chantika Aurora Akmal** | 2311083001
**Dwi Wulan Suci** | 2311081012
D4 Teknik Rekayasa Perangkat Lunak — Politeknik Negeri Padang
