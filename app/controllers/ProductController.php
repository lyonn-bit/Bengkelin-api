<?php

require_once __DIR__ . '/../core/ApiHelpers.php';

class ProductController
{
    public function __construct(private PDO $pdo)
    {
    }

    public function index(): void
    {
        api_require_permission($this->pdo, 'produk', 'lihat');

        $conditions = [];
        $parameters = [];
        $query = trim((string)($_GET['q'] ?? ''));
        if ($query !== '') {
            $conditions[] = '(p.kode_ban LIKE :query_code OR p.merek_ban LIKE :query_brand OR p.jenis_ban LIKE :query_type OR p.ukuran_ban LIKE :query_size)';
            $like = '%' . $query . '%';
            $parameters['query_code'] = $like;
            $parameters['query_brand'] = $like;
            $parameters['query_type'] = $like;
            $parameters['query_size'] = $like;
        }

        $type = trim((string)($_GET['jenis'] ?? 'Semua'));
        if ($type !== '' && strcasecmp($type, 'Semua') !== 0) {
            $conditions[] = 'p.jenis_ban = :type';
            $parameters['type'] = $type;
        }

        if (($_GET['status_stok'] ?? '') === 'low') {
            $conditions[] = 'p.stok <= p.stok_minimum';
        }

        $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
        $statement = $this->pdo->prepare(
            "SELECT p.id AS id_ban, p.kode_ban, p.merek_ban AS merk_ban, p.ukuran_ban,
                    p.jenis_ban, p.compound, p.harga_ban AS harga_jual, p.stok,
                    p.stok_minimum, p.spesifikasi_info,
                    IF(p.stok <= p.stok_minimum, 'Rendah', 'Aman') AS status_stok
             FROM produk p $where ORDER BY p.id DESC"
        );
        $statement->execute($parameters);
        api_response(['success' => true, 'data' => $statement->fetchAll()]);
    }

    public function store(?array $data = null): void
    {
        api_require_permission($this->pdo, 'produk', 'tambah');
        $data = $this->validatedProduct($data ?? api_request_data());
        unset($data['id_ban']);

        $statement = $this->pdo->prepare(
            'INSERT INTO produk
             (kode_ban, merek_ban, tipe_ban, jenis_ban, ukuran_ban, compound, harga_ban, stok, stok_minimum, spesifikasi_info)
             VALUES (:kode, :brand, :type, :type_copy, :size, :compound, :price, :stock, :minimum, :info)'
        );
        $data['type_copy'] = $data['type'];
        try {
            $statement->execute($data);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                api_response(['success' => false, 'message' => 'Kode produk sudah digunakan.'], 409);
            }
            throw $exception;
        }
        api_response(['success' => true, 'message' => 'Produk berhasil ditambahkan.', 'data' => ['id_ban' => (int)$this->pdo->lastInsertId()]], 201);
    }

    public function update(): void
    {
        api_require_permission($this->pdo, 'produk', 'ubah');
        $data = $this->validatedProduct(api_request_data());
        $data['id'] = api_positive_int($data['id_ban'] ?? null, 'id_ban');
        unset($data['id_ban']);

        $data['type_copy'] = $data['type'];
        $statement = $this->pdo->prepare(
            'UPDATE produk
             SET kode_ban = :kode, merek_ban = :brand, tipe_ban = :type, jenis_ban = :type_copy,
                 ukuran_ban = :size, compound = :compound, harga_ban = :price, stok = :stock,
                 stok_minimum = :minimum, spesifikasi_info = :info
             WHERE id = :id'
        );
        try {
            $statement->execute($data);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                api_response(['success' => false, 'message' => 'Kode produk sudah digunakan.'], 409);
            }
            throw $exception;
        }
        if ($statement->rowCount() === 0 && !$this->exists($data['id'])) {
            api_response(['success' => false, 'message' => 'Produk tidak ditemukan.'], 404);
        }

        api_response(['success' => true, 'message' => 'Produk berhasil diperbarui.']);
    }

    public function updateStock(?array $data = null): void
    {
        api_require_permission($this->pdo, 'produk', 'ubah');
        $data = $data ?? api_request_data();
        $id = api_positive_int($data['id_ban'] ?? null, 'id_ban');
        $quantity = filter_var($data['qty'] ?? null, FILTER_VALIDATE_INT);
        $mode = (string)($data['mode'] ?? '');
        if ($quantity === false || $quantity < 0 || !in_array($mode, ['add', 'sub', 'set'], true)) {
            api_response(['success' => false, 'message' => 'Mode atau jumlah stok tidak valid.'], 400);
        }

        $this->pdo->beginTransaction();
        try {
            $select = $this->pdo->prepare('SELECT stok FROM produk WHERE id = :id FOR UPDATE');
            $select->execute(['id' => $id]);
            $current = $select->fetchColumn();
            if ($current === false) {
                $this->pdo->rollBack();
                api_response(['success' => false, 'message' => 'Produk tidak ditemukan.'], 404);
            }

            $current = (int)$current;
            $stock = match ($mode) {
                'add' => $current + $quantity,
                'sub' => $current - $quantity,
                default => $quantity,
            };
            if ($stock < 0) {
                $this->pdo->rollBack();
                api_response(['success' => false, 'message' => 'Stok tidak mencukupi.'], 409);
            }

            $update = $this->pdo->prepare('UPDATE produk SET stok = :stock WHERE id = :id');
            $update->execute(['stock' => $stock, 'id' => $id]);
            if ($stock !== $current) {
                $history = $this->pdo->prepare(
                    "INSERT INTO stok (id_produk, tanggal, jenis, qty, sumber, keterangan)
                     VALUES (:product_id, CURDATE(), :type, :quantity, 'Manual', :note)"
                );
                $history->execute([
                    'product_id' => $id,
                    'type' => $stock > $current ? 'Masuk' : 'Keluar',
                    'quantity' => abs($stock - $current),
                    'note' => 'Pembaruan stok dari aplikasi',
                ]);
            }
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }

        api_response(['success' => true, 'message' => 'Stok berhasil diperbarui.', 'data' => ['stok' => $stock]]);
    }

    public function delete(): void
    {
        api_require_permission($this->pdo, 'produk', 'hapus');
        $id = api_positive_int($_GET['id_ban'] ?? null, 'id_ban');
        $statement = $this->pdo->prepare('DELETE FROM produk WHERE id = :id');
        try {
            $statement->execute(['id' => $id]);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                api_response(['success' => false, 'message' => 'Produk sudah digunakan pada pelayanan atau transaksi dan tidak dapat dihapus.'], 409);
            }
            throw $exception;
        }

        if ($statement->rowCount() === 0) {
            api_response(['success' => false, 'message' => 'Produk tidak ditemukan.'], 404);
        }
        api_response(['success' => true, 'message' => 'Produk berhasil dihapus.']);
    }

    private function validatedProduct(array $data): array
    {
        $id = $data['id_ban'] ?? null;
        $fields = [
            'kode' => trim((string)($data['kode_ban'] ?? '')),
            'brand' => trim((string)($data['merk_ban'] ?? '')),
            'type' => trim((string)($data['jenis_ban'] ?? '')),
            'size' => trim((string)($data['ukuran_ban'] ?? '')),
            'compound' => trim((string)($data['compound'] ?? 'Standard')),
            'price' => filter_var($data['harga_jual'] ?? null, FILTER_VALIDATE_FLOAT),
            'stock' => filter_var($data['stok'] ?? null, FILTER_VALIDATE_INT),
            'minimum' => filter_var($data['stok_minimum'] ?? 5, FILTER_VALIDATE_INT),
            'info' => trim((string)($data['spesifikasi_info'] ?? '')),
        ];

        if (in_array('', [$fields['kode'], $fields['brand'], $fields['type'], $fields['size'], $fields['compound']], true)
            || $fields['price'] === false || $fields['price'] < 0
            || $fields['stock'] === false || $fields['stock'] < 0
            || $fields['minimum'] === false || $fields['minimum'] < 0) {
            api_response(['success' => false, 'message' => 'Data produk tidak valid atau belum lengkap.'], 400);
        }

        return [
            'id_ban' => $id,
            'kode' => $fields['kode'],
            'brand' => $fields['brand'],
            'type' => $fields['type'],
            'size' => $fields['size'],
            'compound' => $fields['compound'],
            'price' => $fields['price'],
            'stock' => $fields['stock'],
            'minimum' => $fields['minimum'],
            'info' => $fields['info'] === '' ? null : $fields['info'],
        ];
    }

    private function exists(int $id): bool
    {
        $statement = $this->pdo->prepare('SELECT 1 FROM produk WHERE id = :id');
        $statement->execute(['id' => $id]);
        return (bool)$statement->fetchColumn();
    }
}
