# Bengkelin API

API PHP native untuk aplikasi desktop Bengkelin dan database MySQL/MariaDB `bengkelin`.

## 🔗 Related Repositories

Project **Bengkelin** dikembangkan menggunakan arsitektur terpisah yang terdiri dari tiga komponen utama yang saling terintegrasi:

| Komponen | Repository |
|---|---|
| Desktop Application (Java Swing) | [Bengkelin App](https://github.com/lyonn-bit/Bengkelin-app) |
| Backend API | [Bengkelin API](https://github.com/lyonn-bit/Bengkelin-api) |
| Realtime Communication | [Bengkelin WebSocket](https://github.com/lyonn-bit/Bengkelin-websocket) |

### Architecture Overview

- **Bengkelin App:** Antarmuka desktop yang digunakan oleh pengguna untuk mengakses fitur aplikasi.
- **Bengkelin API:** Menangani komunikasi antara aplikasi desktop dan database.
- **Bengkelin WebSocket:** Menangani komunikasi realtime untuk pembaruan informasi dan status pelayanan.

Ketiga repository tersebut merupakan bagian dari satu ekosistem aplikasi Bengkelin.

## Persiapan

1. Jalankan Apache dan MySQL dari XAMPP.
2. Pastikan database `bengkelin` yang sudah ada tersedia di phpMyAdmin.
3. Terapkan migrasi yang belum dijalankan secara berurutan dari `database/migrations`. Migrasi menambah struktur/metadata dan hak akses tanpa menghapus tabel atau data yang sudah ada.
4. Konfigurasi default untuk XAMPP adalah host `127.0.0.1`, port `3306`, database `bengkelin`, user `root`, tanpa password. Untuk nilai lain, set `BENGKELIN_DB_HOST`, `BENGKELIN_DB_PORT`, `BENGKELIN_DB_NAME`, `BENGKELIN_DB_USER`, dan `BENGKELIN_DB_PASSWORD` di environment Apache.

## Menjalankan dan memeriksa

API dilayani Apache di `http://localhost/bengkelin-api/public`. Periksa koneksi aplikasi dan database dengan:

```text
GET http://localhost/bengkelin-api/public/api/health
```

Endpoint data memerlukan login dan menggunakan cookie sesi. Endpoint yang tersedia meliputi `/api/login`, `/api/logout`, `/api/produk`, `/api/users`, `/api/permissions`, `/api/pelanggan`, `/api/kendaraan`, `/api/pelayanan`, `/api/pelayanan/antrean`, dan `/api/transaksi`.

`/api/pelayanan` mendukung GET untuk daftar, POST untuk pendaftaran, dan PUT untuk
perubahan status dari `Menunggu` ke `Dikerjakan` atau `Dikerjakan` ke `Selesai`.
`/api/transaksi` mendukung GET untuk riwayat, POST untuk membuat transaksi dari
pelanggan beserta daftar item produk (pelayanan selesai dapat ditautkan secara
opsional), PUT untuk konfirmasi pembayaran, dan DELETE untuk membatalkan transaksi
yang belum lunas. Pembatalan bersifat soft delete: status serta waktu dan pengguna
pembatalan disimpan, data transaksi tetap ada, dan transaksi yang sudah lunas
tidak dapat dibatalkan. Stok produk dikurangi dan dicatat di tabel `stok` saat
pembayaran berhasil. Terapkan migrasi
`database/migrations/003_soft_cancel_transactions.sql` sebelum menggunakan fitur
pembatalan pada database yang sudah ada; instalasi baru dapat memakai skema di
`bengkelin_full.sql`.

`BENGKELIN_API_URL` pada aplikasi Java dapat digunakan untuk mengubah URL dasar API.
