<?php

require_once __DIR__ . '/../core/ApiHelpers.php';

class UserController
{
    public function __construct(private PDO $pdo)
    {
    }

    public function index(): void
    {
        api_require_permission($this->pdo, 'users', 'lihat');
        $statement = $this->pdo->query(
            'SELECT u.id AS id_user, u.nama AS nama_lengkap, u.username,
                    r.nama_role AS role, u.status_aktif
             FROM `user` u JOIN role r ON r.id = u.id_role
             ORDER BY u.id'
        );
        api_response(['success' => true, 'data' => $statement->fetchAll()]);
    }

    public function store(): void
    {
        api_require_permission($this->pdo, 'users', 'tambah');
        $data = api_request_data();
        [$name, $username, $roleId] = $this->validateUser($data);
        $password = (string)($data['password'] ?? '');
        if ($password === '') {
            api_response(['success' => false, 'message' => 'Password wajib diisi untuk pengguna baru.'], 400);
        }

        $statement = $this->pdo->prepare(
            'INSERT INTO `user` (id_role, username, password, nama, status_aktif)
             VALUES (:role_id, :username, :password, :name, :active)'
        );
        try {
            $statement->execute([
                'role_id' => $roleId,
                'username' => $username,
                'password' => password_hash($password, PASSWORD_DEFAULT),
                'name' => $name,
                'active' => (int)($data['status_aktif'] ?? 1) === 1 ? 1 : 0,
            ]);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                api_response(['success' => false, 'message' => 'Username sudah digunakan.'], 409);
            }
            throw $exception;
        }
        api_response(['success' => true, 'message' => 'Pengguna berhasil ditambahkan.'], 201);
    }

    public function update(): void
    {
        api_require_permission($this->pdo, 'users', 'ubah');
        $data = api_request_data();
        $id = api_positive_int($data['id_user'] ?? null, 'id_user');
        [$name, $username, $roleId] = $this->validateUser($data);

        $sql = 'UPDATE `user` SET id_role = :role_id, username = :username, nama = :name, status_aktif = :active';
        $parameters = [
            'role_id' => $roleId,
            'username' => $username,
            'name' => $name,
            'active' => (int)($data['status_aktif'] ?? 1) === 1 ? 1 : 0,
            'id' => $id,
        ];
        if (isset($data['password']) && trim((string)$data['password']) !== '') {
            $sql .= ', password = :password';
            $parameters['password'] = password_hash((string)$data['password'], PASSWORD_DEFAULT);
        }
        $sql .= ' WHERE id = :id';

        $statement = $this->pdo->prepare($sql);
        try {
            $statement->execute($parameters);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                api_response(['success' => false, 'message' => 'Username sudah digunakan.'], 409);
            }
            throw $exception;
        }
        if ($statement->rowCount() === 0 && !$this->userExists($id)) {
            api_response(['success' => false, 'message' => 'Pengguna tidak ditemukan.'], 404);
        }
        api_response(['success' => true, 'message' => 'Pengguna berhasil diperbarui.']);
    }

    public function permissions(): void
    {
        api_require_permission($this->pdo, 'users', 'lihat');
        $statement = $this->pdo->query(
            'SELECT h.id AS id_akses, r.nama_role AS role, h.modul_key,
                    h.boleh_lihat, h.boleh_tambah, h.boleh_ubah, h.boleh_hapus
             FROM hak_akses h JOIN role r ON r.id = h.id_role
             ORDER BY r.id, h.modul_key'
        );
        api_response(['success' => true, 'data' => $statement->fetchAll()]);
    }

    public function savePermissions(): void
    {
        api_require_permission($this->pdo, 'users', 'ubah');
        $data = api_request_data();
        if (!isset($data['permissions']) || !is_array($data['permissions'])) {
            api_response(['success' => false, 'message' => 'Daftar hak akses tidak valid.'], 400);
        }

        $modules = ['users', 'produk', 'pelayanan', 'transaksi', 'pelanggan', 'kendaraan'];
        $roleStatement = $this->pdo->prepare('SELECT id FROM role WHERE nama_role = :role');
        $save = $this->pdo->prepare(
            'INSERT INTO hak_akses (id_role, modul_key, boleh_lihat, boleh_tambah, boleh_ubah, boleh_hapus)
             VALUES (:role_id, :module, :view, :add, :edit, :delete)
             ON DUPLICATE KEY UPDATE boleh_lihat = VALUES(boleh_lihat),
                 boleh_tambah = VALUES(boleh_tambah), boleh_ubah = VALUES(boleh_ubah), boleh_hapus = VALUES(boleh_hapus)'
        );

        $this->pdo->beginTransaction();
        try {
            foreach ($data['permissions'] as $permission) {
                if (!is_array($permission) || !in_array($permission['modul_key'] ?? '', $modules, true)) {
                    throw new InvalidArgumentException('Modul hak akses tidak valid.');
                }
                $roleStatement->execute(['role' => trim((string)($permission['role'] ?? ''))]);
                $roleId = $roleStatement->fetchColumn();
                if ($roleId === false) {
                    throw new InvalidArgumentException('Role tidak ditemukan.');
                }
                $save->execute([
                    'role_id' => (int)$roleId,
                    'module' => $permission['modul_key'],
                    'view' => (int)!empty($permission['boleh_lihat']),
                    'add' => (int)!empty($permission['boleh_tambah']),
                    'edit' => (int)!empty($permission['boleh_ubah']),
                    'delete' => (int)!empty($permission['boleh_hapus']),
                ]);
            }
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ($exception instanceof InvalidArgumentException) {
                api_response(['success' => false, 'message' => $exception->getMessage()], 400);
            }
            throw $exception;
        }

        api_response(['success' => true, 'message' => 'Hak akses berhasil disimpan.']);
    }

    private function validateUser(array $data): array
    {
        $name = trim((string)($data['nama_lengkap'] ?? ''));
        $username = trim((string)($data['username'] ?? ''));
        $role = trim((string)($data['role'] ?? ''));
        if ($name === '' || $username === '' || $role === '') {
            api_response(['success' => false, 'message' => 'Nama, username, dan role wajib diisi.'], 400);
        }

        $statement = $this->pdo->prepare('SELECT id FROM role WHERE nama_role = :role');
        $statement->execute(['role' => $role]);
        $roleId = $statement->fetchColumn();
        if ($roleId === false) {
            api_response(['success' => false, 'message' => 'Role tidak ditemukan.'], 400);
        }

        return [$name, $username, (int)$roleId];
    }

    private function userExists(int $id): bool
    {
        $statement = $this->pdo->prepare('SELECT 1 FROM `user` WHERE id = :id');
        $statement->execute(['id' => $id]);
        return (bool)$statement->fetchColumn();
    }
}
