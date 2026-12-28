<?php
$username_log        = null;
$waktu_mulai_request = microtime(true);
$external_api_status = null;

function get_client_ip(): string
{
    $xff = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';
    if ($xff !== '') {
        return trim(explode(',', $xff)[0]);
    }
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

function catat_log(int $status): void
{
    global $db, $username_log, $waktu_mulai_request, $external_api_status;

    try {
        $method   = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $path     = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $ip       = get_client_ip();
        $durasiMs = (int) round((microtime(true) - $waktu_mulai_request) * 1000);

        $sql = "INSERT INTO log_api
                  (method, path, status_code, ip_address, username, durasi_ms, external_api_status)
                VALUES (?, ?, ?, ?, ?, ?, ?)";
        $stmt = $db->prepare($sql);
        $stmt->execute([
            $method,
            $path,
            $status,
            $ip,
            $username_log,
            $durasiMs,
            $external_api_status,
        ]);
    } catch (Throwable $e) {
        // Jangan gagalkan respons utama jika pencatatan log bermasalah
    }
}

function kirim(array $data, int $status = 200): void
{
    catat_log($status);
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

function ambil_token(): ?string
{
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if ($header === '' && function_exists('apache_request_headers')) {
        $headers = apache_request_headers();
        $header  = $headers['Authorization'] ?? $headers['authorization'] ?? '';
    }
    if (preg_match('/^Bearer\s+(\S+)$/i', trim($header), $cocok)) {
        return $cocok[1];
    }
    return null;
}

function wajib_login(): array
{
    global $jwt_secret, $username_log;

    $token   = ambil_token();
    $payload = $token ? cek_token($token, $jwt_secret) : null;

    if (!$payload || empty($payload['exp']) || time() >= (int) $payload['exp']) {
        header('WWW-Authenticate: Bearer');
        kirim(['status' => 'error', 'pesan' => 'Token tidak ada, tidak valid, atau sudah kedaluwarsa'], 401);
    }

    $username_log = $payload['username'] ?? null;
    return $payload;
}

function wajib_role(array $pengguna, array $roles): void
{
    if (!in_array($pengguna['role'] ?? '', $roles, true)) {
        kirim(['status' => 'error', 'pesan' => 'Akses ditolak untuk peran ini'], 403);
    }
}

function batasi_request(): void
{
    global $db, $batas_umum;

    $ip        = get_client_ip();
    $batasWaktu = date('Y-m-d H:i:s', time() - 60);
    $stmt      = $db->prepare("SELECT COUNT(*) FROM log_api WHERE ip_address = ? AND waktu >= ?");
    $stmt->execute([$ip, $batasWaktu]);
    if ((int) $stmt->fetchColumn() >= $batas_umum) {
        header('Retry-After: 60');
        kirim(['status' => 'error', 'pesan' => 'Terlalu banyak request. Coba lagi 1 menit lagi'], 429);
    }
}