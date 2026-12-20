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
            'SELECT p.id, p.tanggal, p.nomor_antrean, p.waktu_masuk, p.status, p.qty,
                    c.nama AS nama_pelanggan, v.nomor_polisi, v.merek_motor, v.tipe_motor,
                    b.merek_ban, b.tipe_ban, b.ukuran_ban
             FROM pelayanan p
             JOIN pelanggan c ON c.id = p.id_pelanggan
             JOIN kendaraan v ON v.id = p.id_kendaraan
             JOIN produk b ON b.id = p.id_produk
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
}
