<?php

function api_response(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function api_request_data(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }

    $data = json_decode($raw, true);
    if (!is_array($data)) {
        api_response(['success' => false, 'message' => 'Format JSON tidak valid.'], 400);
    }

    return $data;
}

function api_require_permission(PDO $pdo, string $module, string $action): int
{
    if (empty($_SESSION['user_id'])) {
        api_response(['success' => false, 'message' => 'Silakan login terlebih dahulu.'], 401);
    }

    $account = $pdo->prepare(
        'SELECT u.id_role, u.status_aktif, r.nama_role
         FROM `user` u JOIN role r ON r.id = u.id_role WHERE u.id = :user_id LIMIT 1'
    );
    $account->execute(['user_id' => (int)$_SESSION['user_id']]);
    $user = $account->fetch();
    if (!$user || (int)$user['status_aktif'] !== 1) {
        $_SESSION = [];
        session_destroy();
        api_response(['success' => false, 'message' => 'Sesi tidak aktif. Silakan login kembali.'], 401);
    }

    $_SESSION['role'] = (string)$user['nama_role'];
    if (strtolower((string)$user['nama_role']) === 'admin') {
        return (int)$_SESSION['user_id'];
    }

    $columns = [
        'lihat' => 'boleh_lihat',
        'tambah' => 'boleh_tambah',
        'ubah' => 'boleh_ubah',
        'hapus' => 'boleh_hapus',
    ];
    if (!isset($columns[$action])) {
        api_response(['success' => false, 'message' => 'Aksi tidak dikenali.'], 400);
    }

    $statement = $pdo->prepare(
        'SELECT h.' . $columns[$action] . '
         FROM hak_akses h
         WHERE h.id_role = :role_id AND h.modul_key = :module
         LIMIT 1'
    );
    $statement->execute([
        'role_id' => (int)$user['id_role'],
        'module' => $module,
    ]);

    if ((int)$statement->fetchColumn() !== 1) {
        api_response(['success' => false, 'message' => 'Anda tidak memiliki izin untuk aksi ini.'], 403);
    }

    return (int)$_SESSION['user_id'];
}

function api_require_any_permission(PDO $pdo, array $modules, string $action): int
{
    if (empty($_SESSION['user_id'])) {
        api_response(['success' => false, 'message' => 'Silakan login terlebih dahulu.'], 401);
    }

    $account = $pdo->prepare(
        'SELECT u.id_role, u.status_aktif, r.nama_role
         FROM `user` u JOIN role r ON r.id = u.id_role WHERE u.id = :user_id LIMIT 1'
    );
    $account->execute(['user_id' => (int)$_SESSION['user_id']]);
    $user = $account->fetch();
    if (!$user || (int)$user['status_aktif'] !== 1) {
        $_SESSION = [];
        session_destroy();
        api_response(['success' => false, 'message' => 'Sesi tidak aktif. Silakan login kembali.'], 401);
    }

    $_SESSION['role'] = (string)$user['nama_role'];
    if (strtolower((string)$user['nama_role']) === 'admin') {
        return (int)$_SESSION['user_id'];
    }

    $columns = [
        'lihat' => 'boleh_lihat',
        'tambah' => 'boleh_tambah',
        'ubah' => 'boleh_ubah',
        'hapus' => 'boleh_hapus',
    ];
    if (!isset($columns[$action])) {
        api_response(['success' => false, 'message' => 'Aksi tidak dikenali.'], 400);
    }
    if (empty($modules)) {
        api_response(['success' => false, 'message' => 'Anda tidak memiliki izin untuk aksi ini.'], 403);
    }

    $placeholders = implode(', ', array_fill(0, count($modules), '?'));
    $statement = $pdo->prepare(
        'SELECT MAX(h.' . $columns[$action] . ')
         FROM hak_akses h
         WHERE h.id_role = ? AND h.modul_key IN (' . $placeholders . ')'
    );
    $statement->execute(array_merge([(int)$user['id_role']], array_values($modules)));

    if ((int)$statement->fetchColumn() !== 1) {
        api_response(['success' => false, 'message' => 'Anda tidak memiliki izin untuk aksi ini.'], 403);
    }

    return (int)$_SESSION['user_id'];
}

function api_positive_int($value, string $label): int
{
    $number = filter_var($value, FILTER_VALIDATE_INT);
    if ($number === false || $number < 1) {
        api_response(['success' => false, 'message' => $label . ' harus berupa bilangan positif.'], 400);
    }

    return $number;
}
