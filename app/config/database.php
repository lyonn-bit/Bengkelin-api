<?php

$host = getenv('BENGKELIN_DB_HOST') ?: '127.0.0.1';
$port = getenv('BENGKELIN_DB_PORT') ?: '3306';
$name = getenv('BENGKELIN_DB_NAME') ?: 'bengkelin';
$user = getenv('BENGKELIN_DB_USER') ?: 'root';
$password = getenv('BENGKELIN_DB_PASSWORD') ?: '';

$dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $name);
$pdo = new PDO($dsn, $user, $password, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
