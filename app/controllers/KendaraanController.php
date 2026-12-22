<?php

require_once __DIR__ . '/../core/ApiHelpers.php';

class KendaraanController
{
    public function __construct(private PDO $pdo)
    {
    }

    public function index(): void
    {
        api_require_any_permission($this->pdo, ['kendaraan', 'pelayanan'], 'lihat');

        $conditions = [];
        $parameters = [];

        if (isset($_GET['id_pelanggan']) && $_GET['id_pelanggan'] !== '') {
            $conditions[] = 'k.id_pelanggan = :customer_id';
            $parameters['customer_id'] = api_positive_int($_GET['id_pelanggan'], 'id_pelanggan');
        }

        $query = trim((string)($_GET['q'] ?? ''));
        if ($query !== '') {
            $conditions[] = '(k.nomor_polisi LIKE :q_nopol OR k.merek_motor LIKE :q_merek OR k.tipe_motor LIKE :q_tipe OR p.nama LIKE :q_pemilik)';
            $like = '%' . $query . '%';
            $parameters['q_nopol'] = $like;
            $parameters['q_merek'] = $like;
            $parameters['q_tipe'] = $like;
            $parameters['q_pemilik'] = $like;
        }

        $limit = $this->resolveLimit($_GET['limit'] ?? 200);
        $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
        $orderBy = isset($parameters['customer_id']) ? 'k.nomor_polisi ASC' : 'k.id DESC';

        $statement = $this->pdo->prepare(
            "SELECT k.id, k.id_pelanggan, k.nomor_polisi, k.merek_motor, k.tipe_motor,
                    p.nama AS nama_pemilik
             FROM kendaraan k
             JOIN pelanggan p ON p.id = k.id_pelanggan
             $where
             ORDER BY $orderBy
             LIMIT :row_limit"
        );
        foreach ($parameters as $key => $value) {
            $statement->bindValue(':' . $key, $value);
        }
        $statement->bindValue(':row_limit', $limit, PDO::PARAM_INT);
        $statement->execute();

        api_response(['success' => true, 'data' => $statement->fetchAll()]);
    }

    public function store(): void
    {
        api_require_permission($this->pdo, 'kendaraan', 'tambah');
        $data = $this->validatedVehicle(api_request_data());
        $this->ensureOwnerExists($data['id_pelanggan']);

        $statement = $this->pdo->prepare(
            'INSERT INTO kendaraan (id_pelanggan, nomor_polisi, merek_motor, tipe_motor)
             VALUES (:id_pelanggan, :nomor_polisi, :merek_motor, :tipe_motor)'
        );
        try {
            $statement->execute($data);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                api_response(['success' => false, 'message' => 'Nomor polisi sudah terdaftar.'], 409);
            }
            throw $exception;
        }

        api_response([
            'success' => true,
            'message' => 'Data kendaraan berhasil ditambahkan.',
            'data' => ['id' => (int)$this->pdo->lastInsertId()],
        ], 201);
    }

    public function update(): void
    {
        api_require_permission($this->pdo, 'kendaraan', 'ubah');
        $raw = api_request_data();
        $id = api_positive_int($raw['id'] ?? null, 'id');
        $data = $this->validatedVehicle($raw);
        $this->ensureOwnerExists($data['id_pelanggan']);
        $data['id'] = $id;

        $statement = $this->pdo->prepare(
            'UPDATE kendaraan
             SET id_pelanggan = :id_pelanggan, nomor_polisi = :nomor_polisi,
                 merek_motor = :merek_motor, tipe_motor = :tipe_motor
             WHERE id = :id'
        );
        try {
            $statement->execute($data);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                api_response(['success' => false, 'message' => 'Nomor polisi sudah digunakan kendaraan lain.'], 409);
            }
            throw $exception;
        }

        if ($statement->rowCount() === 0 && !$this->exists($id)) {
            api_response(['success' => false, 'message' => 'Data kendaraan tidak ditemukan.'], 404);
        }

        api_response(['success' => true, 'message' => 'Data kendaraan berhasil diperbarui.']);
    }

    public function delete(): void
    {
        api_require_permission($this->pdo, 'kendaraan', 'hapus');
        $id = api_positive_int($_GET['id'] ?? null, 'id');

        $statement = $this->pdo->prepare('DELETE FROM kendaraan WHERE id = :id');
        try {
            $statement->execute(['id' => $id]);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                api_response([
                    'success' => false,
                    'message' => 'Kendaraan sudah digunakan pada riwayat pelayanan dan tidak dapat dihapus.',
                ], 409);
            }
            throw $exception;
        }

        if ($statement->rowCount() === 0) {
            api_response(['success' => false, 'message' => 'Data kendaraan tidak ditemukan.'], 404);
        }

        api_response(['success' => true, 'message' => 'Data kendaraan berhasil dihapus.']);
    }

    private function validatedVehicle(array $data): array
    {
        $ownerId = api_positive_int($data['id_pelanggan'] ?? null, 'id_pelanggan');
        $nopol = strtoupper(trim((string)($data['nomor_polisi'] ?? '')));
        $merek = trim((string)($data['merek_motor'] ?? ''));
        $tipe = trim((string)($data['tipe_motor'] ?? ''));

        if ($nopol === '' || $merek === '' || $tipe === '') {
            api_response(['success' => false, 'message' => 'Nomor polisi, merek, dan tipe motor wajib diisi.'], 400);
        }

        return [
            'id_pelanggan' => $ownerId,
            'nomor_polisi' => $nopol,
            'merek_motor' => $merek,
            'tipe_motor' => $tipe,
        ];
    }

    private function ensureOwnerExists(int $ownerId): void
    {
        $statement = $this->pdo->prepare('SELECT 1 FROM pelanggan WHERE id = :id LIMIT 1');
        $statement->execute(['id' => $ownerId]);
        if (!$statement->fetchColumn()) {
            api_response(['success' => false, 'message' => 'Pemilik (pelanggan) tidak ditemukan.'], 404);
        }
    }

    private function exists(int $id): bool
    {
        $statement = $this->pdo->prepare('SELECT 1 FROM kendaraan WHERE id = :id');
        $statement->execute(['id' => $id]);
        return (bool)$statement->fetchColumn();
    }

    private function resolveLimit($value): int
    {
        $limit = filter_var($value, FILTER_VALIDATE_INT);
        if ($limit === false || $limit < 1) {
            return 200;
        }
        return min($limit, 1000);
    }
}
