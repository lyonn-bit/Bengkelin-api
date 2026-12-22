<?php

require_once __DIR__ . '/../core/ApiHelpers.php';

class PelangganController
{
    public function __construct(private PDO $pdo)
    {
    }

    public function index(): void
    {
        api_require_any_permission($this->pdo, ['pelanggan', 'pelayanan'], 'lihat');

        if (isset($_GET['id']) && $_GET['id'] !== '') {
            $id = api_positive_int($_GET['id'], 'id');
            $statement = $this->pdo->prepare(
                'SELECT id, nama, nomor_telepon, alamat, nomor_identitas, tanggal_daftar
                 FROM pelanggan WHERE id = :id LIMIT 1'
            );
            $statement->execute(['id' => $id]);
            $customer = $statement->fetch();
            if (!$customer) {
                api_response(['success' => false, 'message' => 'Data pelanggan tidak ditemukan.'], 404);
            }
            api_response(['success' => true, 'data' => $customer]);
        }

        $conditions = [];
        $parameters = [];
        $query = trim((string)($_GET['q'] ?? ''));
        if ($query !== '') {
            $conditions[] = '(nama LIKE :q_nama OR nomor_telepon LIKE :q_telp OR nomor_identitas LIKE :q_identitas OR alamat LIKE :q_alamat)';
            $like = '%' . $query . '%';
            $parameters['q_nama'] = $like;
            $parameters['q_telp'] = $like;
            $parameters['q_identitas'] = $like;
            $parameters['q_alamat'] = $like;
        }

        $limit = $this->resolveLimit($_GET['limit'] ?? 200);
        $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
        $statement = $this->pdo->prepare(
            "SELECT id, nama, nomor_telepon, alamat, nomor_identitas, tanggal_daftar
             FROM pelanggan $where ORDER BY id DESC LIMIT :row_limit"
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
        api_require_permission($this->pdo, 'pelanggan', 'tambah');
        $data = $this->validatedCustomer(api_request_data());

        $statement = $this->pdo->prepare(
            'INSERT INTO pelanggan (nama, nomor_telepon, alamat, nomor_identitas, tanggal_daftar)
             VALUES (:nama, :nomor_telepon, :alamat, :nomor_identitas, :tanggal_daftar)'
        );
        try {
            $statement->execute([
                'nama' => $data['nama'],
                'nomor_telepon' => $data['nomor_telepon'],
                'alamat' => $data['alamat'],
                'nomor_identitas' => $data['nomor_identitas'],
                'tanggal_daftar' => $data['tanggal_daftar'] ?? date('Y-m-d'),
            ]);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                api_response(['success' => false, 'message' => 'Nomor identitas sudah terdaftar.'], 409);
            }
            throw $exception;
        }

        api_response([
            'success' => true,
            'message' => 'Data pelanggan berhasil ditambahkan.',
            'data' => ['id' => (int)$this->pdo->lastInsertId()],
        ], 201);
    }

    public function update(): void
    {
        api_require_permission($this->pdo, 'pelanggan', 'ubah');
        $raw = api_request_data();
        $id = api_positive_int($raw['id'] ?? null, 'id');
        $data = $this->validatedCustomer($raw);

        $statement = $this->pdo->prepare(
            'UPDATE pelanggan
             SET nama = :nama, nomor_telepon = :nomor_telepon,
                 alamat = :alamat, nomor_identitas = :nomor_identitas
             WHERE id = :id'
        );
        try {
            $statement->execute([
                'id' => $id,
                'nama' => $data['nama'],
                'nomor_telepon' => $data['nomor_telepon'],
                'alamat' => $data['alamat'],
                'nomor_identitas' => $data['nomor_identitas'],
            ]);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                api_response(['success' => false, 'message' => 'Nomor identitas sudah digunakan pelanggan lain.'], 409);
            }
            throw $exception;
        }

        if ($statement->rowCount() === 0 && !$this->exists($id)) {
            api_response(['success' => false, 'message' => 'Data pelanggan tidak ditemukan.'], 404);
        }

        api_response(['success' => true, 'message' => 'Data pelanggan berhasil diperbarui.']);
    }

    public function delete(): void
    {
        api_require_permission($this->pdo, 'pelanggan', 'hapus');
        $id = api_positive_int($_GET['id'] ?? null, 'id');

        $statement = $this->pdo->prepare('DELETE FROM pelanggan WHERE id = :id');
        try {
            $statement->execute(['id' => $id]);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                api_response([
                    'success' => false,
                    'message' => 'Pelanggan sudah memiliki data pelayanan atau transaksi dan tidak dapat dihapus.',
                ], 409);
            }
            throw $exception;
        }

        if ($statement->rowCount() === 0) {
            api_response(['success' => false, 'message' => 'Data pelanggan tidak ditemukan.'], 404);
        }

        api_response(['success' => true, 'message' => 'Data pelanggan berhasil dihapus.']);
    }

    private function validatedCustomer(array $data): array
    {
        $nama = trim((string)($data['nama'] ?? ''));
        $telepon = trim((string)($data['nomor_telepon'] ?? ''));
        $alamat = trim((string)($data['alamat'] ?? ''));
        $identitas = trim((string)($data['nomor_identitas'] ?? ''));
        $tanggalDaftar = trim((string)($data['tanggal_daftar'] ?? ''));

        if ($nama === '' || $telepon === '') {
            api_response(['success' => false, 'message' => 'Nama dan nomor telepon wajib diisi.'], 400);
        }
        if (strlen($identitas) > 30) {
            api_response(['success' => false, 'message' => 'Nomor identitas maksimal 30 karakter.'], 400);
        }
        if ($tanggalDaftar !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggalDaftar)) {
            api_response(['success' => false, 'message' => 'Format tanggal_daftar harus YYYY-MM-DD.'], 400);
        }

        return [
            'nama' => $nama,
            'nomor_telepon' => $telepon,
            'alamat' => $alamat === '' ? null : $alamat,
            'nomor_identitas' => $identitas === '' ? null : $identitas,
            'tanggal_daftar' => $tanggalDaftar === '' ? null : $tanggalDaftar,
        ];
    }

    private function exists(int $id): bool
    {
        $statement = $this->pdo->prepare('SELECT 1 FROM pelanggan WHERE id = :id');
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
