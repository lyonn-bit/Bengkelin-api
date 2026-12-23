<?php

require_once __DIR__ . '/../core/ApiHelpers.php';

class PelayananController
{
    public function __construct(private PDO $pdo)
    {
    }

    public function index(): void
    {
        api_require_permission($this->pdo, 'pelayanan', 'lihat');
        $statement = $this->pdo->query(
            'SELECT p.id AS id_pelayanan, p.id, p.id_pelanggan, p.tanggal, p.nomor_antrean, p.waktu_masuk,
                    p.waktu_panggil, p.waktu_mulai, p.waktu_selesai, p.status, p.qty,
                    c.nama AS nama_pelanggan, v.nomor_polisi, v.merek_motor, v.tipe_motor,
                    CONCAT(b.merek_ban, \' \', b.tipe_ban, \' \', b.ukuran_ban) AS produk_ban,
                    b.merek_ban, b.tipe_ban, b.ukuran_ban, t.id AS id_transaksi
             FROM pelayanan p
             JOIN pelanggan c ON c.id = p.id_pelanggan
             JOIN kendaraan v ON v.id = p.id_kendaraan
             JOIN produk b ON b.id = p.id_produk
             LEFT JOIN transaksi t
                    ON t.id_pelayanan = p.id AND t.status_pembayaran <> \'Dibatalkan\'
             ORDER BY p.tanggal DESC, p.id DESC'
        );
        api_response(['success' => true, 'data' => $statement->fetchAll()]);
    }

    public function nextQueue(): void
    {
        api_require_permission($this->pdo, 'pelayanan', 'lihat');
        $statement = $this->pdo->query(
            "SELECT MAX(CAST(SUBSTRING(nomor_antrean, 2) AS UNSIGNED))
             FROM pelayanan WHERE tanggal = CURDATE() AND nomor_antrean REGEXP '^A[0-9]+$'"
        );
        $next = (int)$statement->fetchColumn() + 1;
        api_response(['success' => true, 'data' => ['nomor_antrean' => sprintf('A%03d', $next)]]);
    }

    public function store(): void
    {
        api_require_permission($this->pdo, 'pelayanan', 'tambah');
        $data = api_request_data();
        $customerId = api_positive_int($data['id_pelanggan'] ?? null, 'id_pelanggan');
        $vehicleId = api_positive_int($data['id_kendaraan'] ?? null, 'id_kendaraan');
        $productId = api_positive_int($data['id_produk'] ?? null, 'id_produk');
        $quantity = api_positive_int($data['qty'] ?? null, 'qty');
        $queue = trim((string)($data['nomor_antrean'] ?? ''));
        if ($queue === '' || strlen($queue) > 20) {
            api_response(['success' => false, 'message' => 'Nomor antrean tidak valid.'], 400);
        }

        $vehicle = $this->pdo->prepare('SELECT 1 FROM kendaraan WHERE id = :vehicle AND id_pelanggan = :customer');
        $vehicle->execute(['vehicle' => $vehicleId, 'customer' => $customerId]);
        if (!$vehicle->fetchColumn()) {
            api_response(['success' => false, 'message' => 'Kendaraan tidak terdaftar untuk pelanggan tersebut.'], 400);
        }

        $product = $this->pdo->prepare('SELECT stok FROM produk WHERE id = :id');
        $product->execute(['id' => $productId]);
        $stock = $product->fetchColumn();
        if ($stock === false || $quantity > (int)$stock) {
            api_response(['success' => false, 'message' => 'Produk tidak ditemukan atau stok tidak mencukupi.'], 409);
        }

        $statement = $this->pdo->prepare(
            "INSERT INTO pelayanan
             (tanggal, id_pelanggan, id_kendaraan, id_produk, qty, nomor_antrean, waktu_masuk, status)
             VALUES (CURDATE(), :customer, :vehicle, :product, :quantity, :queue, CURTIME(), 'Menunggu')"
        );
        $statement->execute([
            'customer' => $customerId,
            'vehicle' => $vehicleId,
            'product' => $productId,
            'quantity' => $quantity,
            'queue' => $queue,
        ]);

        api_response(['success' => true, 'message' => 'Pelayanan berhasil didaftarkan.', 'data' => ['id' => (int)$this->pdo->lastInsertId()]], 201);
    }

    public function updateStatus(): void
    {
        $userId = api_require_permission($this->pdo, 'pelayanan', 'ubah');
        $data = api_request_data();
        $serviceId = api_positive_int($data['id_pelayanan'] ?? null, 'id_pelayanan');
        $status = trim((string)($data['status'] ?? ''));
        $transitions = [
            'Dikerjakan' => 'Menunggu',
            'Selesai' => 'Dikerjakan',
        ];
        if (!isset($transitions[$status])) {
            api_response(['success' => false, 'message' => 'Status pelayanan tidak valid.'], 400);
        }

        $statement = $this->pdo->prepare(
            'UPDATE pelayanan
             SET status = :status,
                 waktu_panggil = CASE WHEN :called_status = \'Dikerjakan\' THEN COALESCE(waktu_panggil, CURTIME()) ELSE waktu_panggil END,
                 waktu_mulai = CASE WHEN :started_status = \'Dikerjakan\' THEN COALESCE(waktu_mulai, CURTIME()) ELSE waktu_mulai END,
                 waktu_selesai = CASE WHEN :finished_status = \'Selesai\' THEN CURTIME() ELSE waktu_selesai END,
                 id_mekanik = CASE WHEN :mechanic_status = \'Dikerjakan\' THEN :user_id ELSE id_mekanik END
             WHERE id = :id AND status = :expected_status'
        );
        $statement->execute([
            'status' => $status,
            'called_status' => $status,
            'started_status' => $status,
            'finished_status' => $status,
            'mechanic_status' => $status,
            'user_id' => $userId,
            'id' => $serviceId,
            'expected_status' => $transitions[$status],
        ]);
        if ($statement->rowCount() !== 1) {
            $exists = $this->pdo->prepare('SELECT status FROM pelayanan WHERE id = :id');
            $exists->execute(['id' => $serviceId]);
            $currentStatus = $exists->fetchColumn();
            if ($currentStatus === false) {
                api_response(['success' => false, 'message' => 'Data pelayanan tidak ditemukan.'], 404);
            }
            api_response([
                'success' => false,
                'message' => 'Status pelayanan saat ini "' . $currentStatus . '" tidak dapat diubah menjadi "' . $status . '".',
            ], 409);
        }

        api_response(['success' => true, 'message' => 'Status pelayanan berhasil diperbarui.']);
    }
}
