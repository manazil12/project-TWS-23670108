<?php
// Memuat file .env jika ada (tanpa menimpa environment variable OS/Docker)
$envFile = dirname(__DIR__) . '/.env';
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$k, $v] = array_pad(explode('=', $line, 2), 2, '');
        $k = trim($k);
        $v = trim($v);
        if ((str_starts_with($v, '"') && str_ends_with($v, '"')) ||
            (str_starts_with($v, "'") && str_ends_with($v, "'"))) {
            $v = substr($v, 1, -1);
        }
        if (getenv($k) === false) {
            putenv("$k=$v");
            $_ENV[$k] = $v;
        }
    }
}

$host    = getenv('DB_HOST') ?: '127.0.0.1';
$port    = getenv('DB_PORT') ?: '3306';
$nama_db = getenv('DB_NAME') ?: 'project_wisata';
$user    = getenv('DB_USER') ?: 'root';
$pass    = getenv('DB_PASS') ?: '';

$jwt_secret      = getenv('JWT_SECRET') ?: '9f4c2a8e7b1d6035a9c4e2f81b7d3064c8e2a4f61b9d73508e2c4a6f1d3b5970';
$jwt_berlaku     = min(3600, max(60, (int) (getenv('JWT_TTL_SECONDS') ?: 3600)));
$weather_url     = getenv('WEATHER_API_URL') ?: 'https://api.open-meteo.com/v1/forecast';
$timeout_eksternal = min(5, max(1, (int) (getenv('EXTERNAL_TIMEOUT_SECONDS') ?: 5)));

$batas_login = 9999;
$batas_umum  = 9999;

try {
    $dsn = "mysql:host=$host;port=$port;dbname=$nama_db;charset=utf8mb4";
    $db  = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['status' => 'error', 'pesan' => 'Tidak bisa terhubung ke database']);
    exit;
}