<?php

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

session_name('BENGKELINSESSID');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

require_once __DIR__ . '/../app/controllers/AuthController.php';
require_once __DIR__ . '/../app/controllers/DirectoryController.php';
require_once __DIR__ . '/../app/controllers/KendaraanController.php';
require_once __DIR__ . '/../app/controllers/PelangganController.php';
require_once __DIR__ . '/../app/controllers/PelayananController.php';
require_once __DIR__ . '/../app/controllers/ProductController.php';
require_once __DIR__ . '/../app/controllers/TransaksiController.php';
require_once __DIR__ . '/../app/controllers/UserController.php';

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/';
$basePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
if ($basePath !== '' && stripos($path, $basePath) === 0) {
    $path = substr($path, strlen($basePath));
}
$path = rtrim($path, '/') ?: '/';
$method = $_SERVER['REQUEST_METHOD'];

try {
    require_once __DIR__ . '/../app/config/database.php';

    if ($path === '/api/health' && $method === 'GET') {
        $pdo->query('SELECT 1');
        api_response(['success' => true, 'message' => 'API dan database terhubung.']);
    }

    if ($path === '/api/login' && $method === 'POST') {
        (new AuthController($pdo))->login();
    }
    if ($path === '/api/logout' && $method === 'POST') {
        (new AuthController($pdo))->logout();
    }
    if ($path === '/api/produk') {
        $controller = new ProductController($pdo);
        if ($method === 'GET') {
            $controller->index();
        }
        if ($method === 'POST') {
            $data = api_request_data();
            if (($data['action'] ?? '') === 'update_stok') {
                $controller->updateStock($data);
            }
            $controller->store($data);
        }
        if ($method === 'PUT') {
            $controller->update();
        }
        if ($method === 'DELETE') {
            $controller->delete();
        }
    }
    if ($path === '/api/users') {
        $controller = new UserController($pdo);
        if ($method === 'GET') {
            $controller->index();
        }
        if ($method === 'POST') {
            $controller->store();
        }
        if ($method === 'PUT') {
            $controller->update();
        }
    }
    if ($path === '/api/permissions') {
        $controller = new UserController($pdo);
        if ($method === 'GET') {
            $controller->permissions();
        }
        if ($method === 'POST') {
            $controller->savePermissions();
        }
    }
    if ($path === '/api/pelanggan') {
        $controller = new PelangganController($pdo);
        if ($method === 'GET') {
            $controller->index();
        }
        if ($method === 'POST') {
            $controller->store();
        }
        if ($method === 'PUT') {
            $controller->update();
        }
        if ($method === 'DELETE') {
            $controller->delete();
        }
    }
    if ($path === '/api/kendaraan') {
        $controller = new KendaraanController($pdo);
        if ($method === 'GET') {
            $controller->index();
        }
        if ($method === 'POST') {
            $controller->store();
        }
        if ($method === 'PUT') {
            $controller->update();
        }
        if ($method === 'DELETE') {
            $controller->delete();
        }
    }
    if ($path === '/api/pelayanan') {
        $controller = new PelayananController($pdo);
        if ($method === 'GET') {
            $controller->index();
        }
        if ($method === 'POST') {
            $controller->store();
        }
        if ($method === 'PUT') {
            $controller->updateStatus();
        }
    }
    if ($path === '/api/pelayanan/antrean' && $method === 'GET') {
        (new PelayananController($pdo))->nextQueue();
    }
    if ($path === '/api/transaksi') {
        $controller = new TransaksiController($pdo);
        if ($method === 'GET') {
            $controller->index();
        }
        if ($method === 'POST') {
            $controller->store();
        }
        if ($method === 'PUT') {
            $controller->updatePayment();
        }
        if ($method === 'DELETE') {
            $controller->cancel();
        }
    }

    api_response(['success' => false, 'message' => 'Endpoint tidak ditemukan.'], 404);
} catch (Throwable $exception) {
    error_log((string)$exception);
    api_response(['success' => false, 'message' => 'Terjadi kesalahan pada server.'], 500);
}