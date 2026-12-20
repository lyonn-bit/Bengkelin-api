<?php

require_once __DIR__ . '/../core/ApiHelpers.php';

class DirectoryController
{
    public function __construct(private PDO $pdo)
    {
    }

    public function customers(): void
    {
        api_require_permission($this->pdo, 'pelayanan', 'lihat');
        $statement = $this->pdo->query('SELECT id, nama, nomor_telepon FROM pelanggan ORDER BY nama');
        api_response(['success' => true, 'data' => $statement->fetchAll()]);
    }

    public function vehicles(): void
    {
        api_require_permission($this->pdo, 'pelayanan', 'lihat');
        $customerId = api_positive_int($_GET['id_pelanggan'] ?? null, 'id_pelanggan');
        $statement = $this->pdo->prepare(
            'SELECT id, nomor_polisi, merek_motor, tipe_motor
             FROM kendaraan WHERE id_pelanggan = :customer_id ORDER BY nomor_polisi'
        );
        $statement->execute(['customer_id' => $customerId]);
        api_response(['success' => true, 'data' => $statement->fetchAll()]);
    }
}
