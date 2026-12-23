# Bengkelin API

API PHP native untuk aplikasi desktop Bengkelin dan database MySQL/MariaDB `bengkelin`.

## Persiapan

1. Jalankan Apache dan MySQL dari XAMPP.
2. Pastikan database `bengkelin` yang sudah ada tersedia di phpMyAdmin.
3. Terapkan sekali migrasi `database/migrations/001_extend_bengkelin_for_app.sql` pada database tersebut. Migrasi hanya menambah kolom dan tabel, mengisi metadata produk yang baru, serta menambahkan hak akses awal; tidak menghapus tabel atau data yang sudah ada.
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
opsional), dan PUT untuk konfirmasi pembayaran. Stok produk dikurangi dan dicatat
di tabel `stok` saat pembayaran berhasil. Endpoint menggunakan tabel yang telah
tersedia pada `bengkelin_full.sql`; tidak diperlukan migrasi tambahan.

`BENGKELIN_API_URL` pada aplikasi Java dapat digunakan untuk mengubah URL dasar API.
