INSERT IGNORE INTO hak_akses (id_role, modul_key, boleh_lihat, boleh_tambah, boleh_ubah, boleh_hapus)
SELECT r.id, modules.modul_key,
       CASE
           WHEN LOWER(r.nama_role) = 'admin' THEN 1
           WHEN LOWER(r.nama_role) IN ('kasir', 'kepala_toko', 'mekanik') THEN 1
           ELSE 0
       END,
       CASE
           WHEN LOWER(r.nama_role) IN ('admin', 'kasir') THEN 1
           ELSE 0
       END,
       CASE
           WHEN LOWER(r.nama_role) IN ('admin', 'kasir') THEN 1
           ELSE 0
       END,
       CASE
           WHEN LOWER(r.nama_role) = 'admin' THEN 1
           ELSE 0
       END
FROM role r
CROSS JOIN (
    SELECT 'pelanggan' AS modul_key
    UNION ALL SELECT 'kendaraan'
) AS modules;
