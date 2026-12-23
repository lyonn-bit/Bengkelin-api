ALTER TABLE transaksi
    MODIFY COLUMN status_pembayaran ENUM('Belum Lunas', 'Lunas', 'Dibatalkan') NOT NULL DEFAULT 'Lunas',
    ADD COLUMN dibatalkan_pada DATETIME NULL AFTER tanggal_cetak,
    ADD COLUMN dibatalkan_oleh INT NULL AFTER dibatalkan_pada,
    ADD CONSTRAINT fk_transaksi_dibatalkan_oleh
        FOREIGN KEY (dibatalkan_oleh) REFERENCES `user`(id)
        ON UPDATE CASCADE ON DELETE RESTRICT;
