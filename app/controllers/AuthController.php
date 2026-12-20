<?php

require_once __DIR__ . '/../core/ApiHelpers.php';

class AuthController
{
    public function __construct(private PDO $pdo)
    {
    }

    public function login(): void
    {
        $input = api_request_data();
        $username = trim((string)($input['username'] ?? ''));
        $password = (string)($input['password'] ?? '');
        if ($username === '' || $password === '') {
            api_response(['success' => false, 'message' => 'Username dan password wajib diisi.'], 400);
        }

        $statement = $this->pdo->prepare(
            'SELECT u.id, u.username, u.password, u.nama, u.id_role, u.status_aktif, r.nama_role
             FROM `user` u JOIN role r ON r.id = u.id_role
             WHERE u.username = :username LIMIT 1'
        );
        $statement->execute(['username' => $username]);
        $user = $statement->fetch();
        if (!$user || (int)$user['status_aktif'] !== 1
            || (!password_verify($password, $user['password']) && !hash_equals((string)$user['password'], $password))) {
            api_response(['success' => false, 'message' => 'Username atau password salah.'], 401);
        }

        if (!password_verify($password, $user['password'])) {
            $updatePassword = $this->pdo->prepare('UPDATE `user` SET password = :password WHERE id = :id');
            $updatePassword->execute([
                'password' => password_hash($password, PASSWORD_DEFAULT),
                'id' => (int)$user['id'],
            ]);
        }

        $updateLogin = $this->pdo->prepare('UPDATE `user` SET terakhir_login = NOW() WHERE id = :id');
        $updateLogin->execute(['id' => (int)$user['id']]);
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$user['id'];
        $_SESSION['role'] = (string)$user['nama_role'];

        $permissions = $this->loadPermissions((int)$user['id']);
        api_response([
            'success' => true,
            'message' => 'Login berhasil.',
            'data' => [
                'user' => [
                    'id_user' => (int)$user['id'],
                    'nama_lengkap' => $user['nama'],
                    'username' => $user['username'],
                    'role' => $user['nama_role'],
                ],
                'permissions' => $permissions,
            ],
        ]);
    }

    public function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $parameters = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $parameters['path'], $parameters['domain'], $parameters['secure'], $parameters['httponly']);
        }
        session_destroy();
        api_response(['success' => true, 'message' => 'Logout berhasil.']);
    }

    private function loadPermissions(int $userId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT h.modul_key, h.boleh_lihat, h.boleh_tambah, h.boleh_ubah, h.boleh_hapus
             FROM hak_akses h JOIN `user` u ON u.id_role = h.id_role
             WHERE u.id = :user_id ORDER BY h.modul_key'
        );
        $statement->execute(['user_id' => $userId]);
        return $statement->fetchAll();
    }
}
