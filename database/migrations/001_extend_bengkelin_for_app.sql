ALTER TABLE produk
    ADD COLUMN kode_ban VARCHAR(40) NULL AFTER id,
    ADD COLUMN jenis_ban VARCHAR(50) NULL AFTER tipe_ban,
    ADD COLUMN compound VARCHAR(30) NOT NULL DEFAULT 'Standard',
    ADD COLUMN stok_minimum INT NOT NULL DEFAULT 5,
    ADD COLUMN spesifikasi_info TEXT NULL;

UPDATE produk
SET kode_ban = CONCAT('PROD-', LPAD(id, 5, '0')),
    jenis_ban = tipe_ban
WHERE kode_ban IS NULL OR jenis_ban IS NULL;

ALTER TABLE produk
    MODIFY COLUMN kode_ban VARCHAR(40) NOT NULL,
    MODIFY COLUMN jenis_ban VARCHAR(50) NOT NULL,
    ADD UNIQUE KEY uq_produk_kode_ban (kode_ban);

ALTER TABLE `user`
    ADD COLUMN status_aktif TINYINT(1) NOT NULL DEFAULT 1 AFTER terakhir_login;

CREATE TABLE hak_akses (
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
        REFERENCES role (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO hak_akses (id_role, modul_key, boleh_lihat, boleh_tambah, boleh_ubah, boleh_hapus)
SELECT r.id, modules.modul_key,
       CASE
           WHEN LOWER(r.nama_role) = 'admin' THEN 1
           WHEN modules.modul_key IN ('produk', 'pelayanan', 'transaksi') THEN 1
           ELSE 0
       END,
       CASE
           WHEN LOWER(r.nama_role) = 'admin' THEN 1
           WHEN LOWER(r.nama_role) = 'kasir' AND modules.modul_key IN ('pelayanan', 'transaksi') THEN 1
           ELSE 0
       END,
       CASE
           WHEN LOWER(r.nama_role) = 'admin' THEN 1
           WHEN LOWER(r.nama_role) IN ('kasir', 'mekanik') AND modules.modul_key = 'pelayanan' THEN 1
           ELSE 0
       END,
       CASE WHEN LOWER(r.nama_role) = 'admin' THEN 1 ELSE 0 END
FROM role r
CROSS JOIN (
    SELECT 'users' AS modul_key
    UNION ALL SELECT 'produk'
    UNION ALL SELECT 'pelayanan'
    UNION ALL SELECT 'transaksi'
) AS modules;
