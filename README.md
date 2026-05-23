# SignDoc — Sistem Tanda Tangan Digital Berbasis Web

Aplikasi web untuk menandatangani dan memverifikasi dokumen secara digital menggunakan kriptografi RSA-2048 + SHA-256. Dibangun dengan PHP native dan MySQL.

---

## Fitur

- Tanda tangan digital dokumen (PDF, DOCX, TXT)
- Verifikasi keaslian dokumen + file `.sig`
- Multi-signer — satu dokumen bisa ditandatangani beberapa pihak
- QR code verifikasi publik tanpa perlu login
- Export laporan verifikasi ke PDF
- Notifikasi otomatis antar pengguna

---

## Persyaratan

- PHP 8.1+ dengan extension `openssl` aktif
- MySQL 8+
- Laragon / XAMPP / web server lokal lainnya

Cek OpenSSL aktif:
```
php -m | grep openssl
```

---

## Cara Instalasi

**1. Letakkan folder project**

Salin folder `signdoc` ke dalam direktori web server:
- Laragon: `C:/laragon/www/`
- XAMPP: `C:/xampp/htdocs/`

**2. Buat database**

Buka phpMyAdmin dan jalankan:
```sql
CREATE DATABASE signdoc CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

**3. Sesuaikan konfigurasi database**

Buka `includes/db.php` dan sesuaikan:
```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'signdoc');
define('DB_USER', 'root');
define('DB_PASS', ''); // sesuaikan dengan password MySQL kamu
```

**4. Buka di browser**

```
http://localhost/signdoc
```

Tabel database dibuat otomatis saat pertama kali akses. Tidak perlu import SQL manual.

---

## Cara Penggunaan

**Daftar akun**
Buka aplikasi → klik tab Daftar → isi nama, email, dan password. Sistem akan otomatis membuat RSA-2048 key pair untuk akun kamu.

**Menandatangani dokumen**
Login → menu Tanda Tangani → upload file → masukkan password → klik Tanda Tangani. File `.sig` bisa diunduh dari halaman Riwayat.

**Verifikasi dokumen**
Menu Verifikasi → upload dokumen asli + file `.sig` → klik Verifikasi. Sistem menampilkan status VALID atau TIDAK VALID beserta detail penandatangan.

**Mengundang signer lain**
Halaman Riwayat → klik tombol Share pada dokumen → masukkan email pengguna SignDoc yang ingin diundang.

**Verifikasi via QR**
Halaman Share → scan QR code yang muncul. Siapapun bisa memverifikasi tanpa perlu punya akun.

---

## Algoritma yang Digunakan

| Algoritma | Fungsi |
|---|---|
| RSA-2048 | Tanda tangan digital |
| SHA-256 | Hash dokumen |
| AES-256-CBC | Enkripsi kunci privat |
| bcrypt | Hash password login |

---

## Struktur Folder

```
signdoc/
├── includes/
│   ├── auth.php      # session, CSRF, guard
│   ├── crypto.php    # semua fungsi kriptografi
│   ├── db.php        # koneksi database
│   └── layout.php    # template HTML
├── assets/
│   ├── css/style.css
│   └── js/app.js
├── uploads/          # file dokumen (dibuat otomatis)
└── *.php             # halaman aplikasi
```
