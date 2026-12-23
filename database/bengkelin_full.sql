CREATE DATABASE IF NOT EXISTS bengkelin
    DEFAULT CHARACTER SET utf8mb4
    DEFAULT COLLATE utf8mb4_general_ci;

USE bengkelin;

CREATE TABLE IF NOT EXISTS role (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama_role VARCHAR(50) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `user` (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_role INT NOT NULL,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    nama VARCHAR(100) NOT NULL,
    terakhir_login DATETIME NULL,
    status_aktif TINYINT(1) NOT NULL DEFAULT 1,
    FOREIGN KEY (id_role) REFERENCES role(id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS hak_akses (
    id INT NOT NULL AUTO_INCREMENT,
    id_role INT NOT NULL,
    modul_key VARCHAR(40) NOT NULL,
    boleh_lihat TINYINT(1) NOT NULL DEFAULT 0,
    boleh_tambah TINYINT(1) NOT NULL DEFAULT 0,
    boleh_ubah TINYINT(1) NOT NULL DEFAULT 0,
    boleh_hapus TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uq_hak_akses_role_modul (id_role, modul_key),
    CONSTRAINT fk_hak_akses_role FOREIGN KEY (id_role)
        REFERENCES role(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS pelanggan (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama VARCHAR(100) NOT NULL,
    nomor_telepon VARCHAR(20) NOT NULL,
    alamat TEXT,
    nomor_identitas VARCHAR(30) UNIQUE,
    tanggal_daftar DATE NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS kendaraan (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_pelanggan INT NOT NULL,
    nomor_polisi VARCHAR(20) NOT NULL UNIQUE,
    merek_motor VARCHAR(50) NOT NULL,
    tipe_motor VARCHAR(50) NOT NULL,
    FOREIGN KEY (id_pelanggan) REFERENCES pelanggan(id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS produk (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kode_ban VARCHAR(40) NOT NULL UNIQUE,
    merek_ban VARCHAR(50) NOT NULL,
    tipe_ban VARCHAR(50) NOT NULL,
    jenis_ban VARCHAR(50) NOT NULL,
    ukuran_ban VARCHAR(30) NOT NULL,
    compound VARCHAR(30) NOT NULL DEFAULT 'Standard',
    harga_ban DECIMAL(12, 2) NOT NULL,
    stok INT NOT NULL DEFAULT 0,
    stok_minimum INT NOT NULL DEFAULT 5,
    spesifikasi_info TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS stok (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_produk INT NOT NULL,
    tanggal DATE NOT NULL,
    jenis ENUM('Masuk', 'Keluar') NOT NULL,
    qty INT NOT NULL,
    sumber ENUM('Manual', 'Transaksi') NOT NULL,
    keterangan VARCHAR(100),
    FOREIGN KEY (id_produk) REFERENCES produk(id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS pelayanan (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tanggal DATE NOT NULL,
    id_pelanggan INT NOT NULL,
    id_kendaraan INT NOT NULL,
    id_produk INT NOT NULL,
    qty INT NOT NULL,
    nomor_antrean VARCHAR(20) NOT NULL,
    waktu_masuk TIME NOT NULL,
    waktu_panggil TIME NULL,
    id_mekanik INT NULL,
    status ENUM('Menunggu', 'Dikerjakan', 'Selesai') NOT NULL DEFAULT 'Menunggu',
    waktu_mulai TIME NULL,
    waktu_selesai TIME NULL,
    FOREIGN KEY (id_pelanggan) REFERENCES pelanggan(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (id_kendaraan) REFERENCES kendaraan(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (id_produk) REFERENCES produk(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (id_mekanik) REFERENCES `user`(id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS metode (
    id INT AUTO_INCREMENT PRIMARY KEY,
    keterangan VARCHAR(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS parameter (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama_biaya VARCHAR(50) NOT NULL,
    persen DECIMAL(5, 2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS transaksi (
    id INT AUTO_INCREMENT PRIMARY KEY,
    no_transaksi VARCHAR(30) NOT NULL UNIQUE,
    tanggal DATE NOT NULL,
    waktu TIME NOT NULL,
    id_user INT NOT NULL,
    id_pelanggan INT NOT NULL,
    id_pelayanan INT NULL,
    subtotal DECIMAL(12, 2) NOT NULL,
    biaya_layanan DECIMAL(12, 2) NOT NULL,
    pajak DECIMAL(12, 2) NOT NULL,
    total_bayar DECIMAL(12, 2) NOT NULL,
    id_metode_pembayaran INT NOT NULL,
    uang_diterima DECIMAL(12, 2) NOT NULL,
    kembali DECIMAL(12, 2) NOT NULL,
    status_pembayaran ENUM('Belum Lunas', 'Lunas', 'Dibatalkan') NOT NULL DEFAULT 'Lunas',
    nomor_bukti VARCHAR(30) UNIQUE,
    tanggal_cetak DATE NULL,
    dibatalkan_pada DATETIME NULL,
    dibatalkan_oleh INT NULL,
    FOREIGN KEY (id_user) REFERENCES `user`(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (id_pelanggan) REFERENCES pelanggan(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (id_pelayanan) REFERENCES pelayanan(id) ON UPDATE CASCADE ON DELETE SET NULL,
    FOREIGN KEY (id_metode_pembayaran) REFERENCES metode(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (dibatalkan_oleh) REFERENCES `user`(id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS detail (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_transaksi INT NOT NULL,
    id_produk INT NOT NULL,
    harga_jual DECIMAL(12, 2) NOT NULL,
    qty INT NOT NULL,
    sub_total DECIMAL(12, 2) NOT NULL,
    FOREIGN KEY (id_transaksi) REFERENCES transaksi(id) ON UPDATE CASCADE ON DELETE CASCADE,
    FOREIGN KEY (id_produk) REFERENCES produk(id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Seed Role
INSERT IGNORE INTO role (id, nama_role) VALUES
    (1, 'Admin'),
    (2, 'Kasir'),
    (3, 'Mekanik'),
    (4, 'Kepala_Toko');

-- Seed User (password otomatis di-hash bcrypt saat login pertama oleh AuthController)
INSERT IGNORE INTO `user` (id, id_role, username, password, nama, status_aktif) VALUES
    (1, 1, 'admin', 'admin123', 'Administrator Bengkelin', 1),
    (2, 2, 'kasir', 'kasir123', 'Kasir Utama', 1),
    (3, 3, 'mekanik', 'mekanik123', 'Mekanik Servis', 1),
    (4, 4, 'kepala', 'kepala123', 'Kepala Toko', 1);

-- Seed Hak Akses (6 modul lengkap)
INSERT IGNORE INTO hak_akses (id_role, modul_key, boleh_lihat, boleh_tambah, boleh_ubah, boleh_hapus)
SELECT r.id, m.modul_key,
       CASE
           WHEN LOWER(r.nama_role) = 'admin' THEN 1
           WHEN m.modul_key IN ('produk', 'pelayanan', 'transaksi', 'pelanggan', 'kendaraan') THEN 1
           ELSE 0
       END,
       CASE
           WHEN LOWER(r.nama_role) = 'admin' THEN 1
           WHEN LOWER(r.nama_role) = 'kasir' AND m.modul_key IN ('pelayanan', 'transaksi', 'pelanggan', 'kendaraan') THEN 1
           ELSE 0
       END,
       CASE
           WHEN LOWER(r.nama_role) = 'admin' THEN 1
           WHEN LOWER(r.nama_role) = 'kasir' AND m.modul_key IN ('pelayanan', 'pelanggan', 'kendaraan') THEN 1
           WHEN LOWER(r.nama_role) = 'mekanik' AND m.modul_key = 'pelayanan' THEN 1
           ELSE 0
       END,
       CASE WHEN LOWER(r.nama_role) = 'admin' THEN 1 ELSE 0 END
FROM role r
CROSS JOIN (
    SELECT 'users' AS modul_key
    UNION ALL SELECT 'produk'
    UNION ALL SELECT 'pelayanan'
    UNION ALL SELECT 'transaksi'
    UNION ALL SELECT 'pelanggan'
    UNION ALL SELECT 'kendaraan'
) AS m;

-- Seed Data Pelanggan
INSERT IGNORE INTO pelanggan (id, nama, nomor_telepon, alamat, nomor_identitas, tanggal_daftar) VALUES
    (1, 'Budi Santoso', '0812-3456-7890', 'Jl. Melati No. 14, Bekasi', '3275011205920004', CURDATE()),
    (2, 'Siti Aminah', '0813-9876-5432', 'Jl. Kenanga No. 8, Jakarta Timur', '3175045508950002', CURDATE()),
    (3, 'Rudi Hartono', '0857-1122-3344', 'Perum Harapan Indah Blok C2', '3275062103890009', CURDATE());

-- Seed Data Kendaraan
INSERT IGNORE INTO kendaraan (id, id_pelanggan, nomor_polisi, merek_motor, tipe_motor) VALUES
    (1, 1, 'B 1234 ABC', 'Honda', 'Beat'),
    (2, 2, 'B 5678 XYZ', 'Yamaha', 'NMAX'),
    (3, 3, 'B 4321 KJL', 'Suzuki', 'Nex II');

-- Seed Data Produk Ban
INSERT IGNORE INTO produk (id, kode_ban, merek_ban, tipe_ban, jenis_ban, ukuran_ban, compound, harga_ban, stok, stok_minimum, spesifikasi_info) VALUES
    (1, 'IRC-NR91-8090', 'IRC', 'NR91', 'Depan', '80/90-14', 'Standard', 185000.00, 14, 5, 'Tubeless harian matic'),
    (2, 'MCH-PS-9080', 'Michelin', 'Pilot Street', 'Belakang', '90/80-14', 'Dual Compound', 365000.00, 3, 5, 'Grip basah & kering optimal'),
    (3, 'FDR-SXR-10080', 'FDR', 'Sport XR Evo', 'Belakang', '100/80-14', 'Medium', 295000.00, 10, 5, 'Cocok untuk NMAX / Aerox / Vario');

-- Seed Metode Pembayaran & Parameter Biaya
INSERT IGNORE INTO metode (id, keterangan) VALUES
    (1, 'Tunai'),
    (2, 'QRIS'),
    (3, 'Transfer Bank');

INSERT IGNORE INTO parameter (id, nama_biaya, persen) VALUES
    (1, 'Biaya Layanan', 5.00),
    (2, 'PPN', 11.00);
