<?php
require_once __DIR__ . '/koneksi.php';
require_once __DIR__ . '/jwt.php';
require_once __DIR__ . '/fungsi.php';

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$path   = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$folder = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
if ($folder !== '/' && $folder !== '.' && str_starts_with($path, $folder)) {
    $path = substr($path, strlen($folder));
}
$seg    = explode('/', trim($path, '/'));
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$raw    = file_get_contents('php://input');
$input  = ($raw === '' || $raw === false) ? [] : json_decode($raw, true);
if ($raw !== '' && $raw !== false && !is_array($input)) {
    kirim(['status' => 'error', 'pesan' => 'Format JSON tidak valid'], 400);
}

batasi_request();

try {
    // --- F1: POST /auth/register ---
    if ($seg[0] === 'auth' && ($seg[1] ?? '') === 'register' && $method === 'POST') {
        $nama     = trim((string) ($input['nama'] ?? ''));
        $username = trim((string) ($input['username'] ?? ''));
        $email    = trim((string) ($input['email'] ?? ''));
        $password = (string) ($input['password'] ?? '');

        $errors = [];
        if ($nama === '') $errors['nama'] = 'Nama wajib diisi';
        if (!preg_match('/^[A-Za-z0-9]{4,30}$/', $username)) $errors['username'] = 'Username 4-30 huruf/angka';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Email tidak valid';
        if (strlen($password) < 8) $errors['password'] = 'Password minimal 8 karakter';
        if ($errors) kirim(['status' => 'error', 'pesan' => 'Validasi gagal', 'errors' => $errors], 422);

        $cek = $db->prepare("SELECT id FROM users WHERE username = ? OR email = ? LIMIT 1");
        $cek->execute([$username, $email]);
        if ($cek->fetch()) kirim(['status' => 'error', 'pesan' => 'Username atau email sudah terdaftar'], 409);

        $hash = password_hash($password, PASSWORD_DEFAULT);
        $ins  = $db->prepare("INSERT INTO users (nama, username, email, password_hash, role) VALUES (?, ?, ?, ?, 'wisatawan')");
        $ins->execute([$nama, $username, $email, $hash]);

        kirim([
            'status' => 'sukses',
            'pesan'  => 'Registrasi berhasil',
            'data'   => ['id' => (int) $db->lastInsertId(), 'nama' => $nama, 'username' => $username, 'email' => $email, 'role' => 'wisatawan'],
        ], 201);
    }

    // --- F3: POST /auth/login ---
    if ($seg[0] === 'auth' && ($seg[1] ?? '') === 'login' && $method === 'POST') {
        $loginId      = trim((string) ($input['username'] ?? $input['email'] ?? ''));
        $password     = (string) ($input['password'] ?? '');
        $username_log = $loginId !== '' ? $loginId : null;

        $ip = get_client_ip();
        $rl = $db->prepare("SELECT COUNT(*) FROM log_api WHERE ip_address = ? AND path LIKE '%/auth/login' AND status_code = 401 AND waktu >= DATE_SUB(NOW(), INTERVAL 60 SECOND)");
        $rl->execute([$ip]);
        if ((int) $rl->fetchColumn() >= $batas_login) {
            header('Retry-After: 60');
            kirim(['status' => 'error', 'pesan' => 'Terlalu banyak percobaan login. Coba lagi 1 menit lagi'], 429);
        }

        if ($loginId === '' || $password === '') {
            kirim(['status' => 'error', 'pesan' => 'Kredensial login tidak valid'], 401);
        }

        $stmt = $db->prepare("SELECT id, nama, username, email, password_hash, role FROM users WHERE username = ? OR email = ? LIMIT 1");
        $stmt->execute([$loginId, $loginId]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            kirim(['status' => 'error', 'pesan' => 'Kredensial login tidak valid'], 401);
        }

        $token = buat_token([
            'sub'      => (int) $user['id'],
            'username' => $user['username'],
            'role'     => $user['role'],
        ], $jwt_secret, $jwt_berlaku);

        kirim([
            'status'        => 'sukses',
            'pesan'         => 'Login berhasil',
            'token'         => $token,
            'tipe'          => 'Bearer',
            'berlaku_detik' => $jwt_berlaku,
            'user'          => ['id' => (int) $user['id'], 'nama' => $user['nama'], 'username' => $user['username'], 'role' => $user['role']],
        ]);
    }

    // --- Healthcheck publik ---
    if ($seg[0] === '') {
        kirim(['status' => 'sukses', 'pesan' => 'API Wisata aktif']);
    }

    // --- Endpoint di bawah ini wajib JWT ---
    $pengguna = wajib_login();

    // GET /auth/me
    if ($seg[0] === 'auth' && ($seg[1] ?? '') === 'me' && $method === 'GET') {
        kirim(['status' => 'sukses', 'data' => [
            'id' => $pengguna['sub'], 'username' => $pengguna['username'],
            'role' => $pengguna['role'], 'exp' => $pengguna['exp'],
        ]]);
    }

    // F2: GET /users & PATCH /users/{id}/role (admin)
    if ($seg[0] === 'users' && $method === 'GET' && empty($seg[1])) {
        wajib_role($pengguna, ['admin']);
        $rows = $db->query("SELECT id, nama, username, email, role, created_at FROM users ORDER BY id ASC")->fetchAll();
        kirim(['status' => 'sukses', 'data' => $rows]);
    }
    if ($seg[0] === 'users' && ctype_digit($seg[1] ?? '') && ($seg[2] ?? '') === 'role' && $method === 'PATCH') {
        wajib_role($pengguna, ['admin']);
        $roleBaru = (string) ($input['role'] ?? '');
        if (!in_array($roleBaru, ['admin', 'pengelola', 'wisatawan'], true)) {
            kirim(['status' => 'error', 'pesan' => 'Role tidak valid'], 422);
        }
        $idTarget = (int) $seg[1];
        $cek = $db->prepare("SELECT id FROM users WHERE id = ?");
        $cek->execute([$idTarget]);
        if (!$cek->fetch()) kirim(['status' => 'error', 'pesan' => 'Pengguna tidak ditemukan'], 404);
        $upd = $db->prepare("UPDATE users SET role = ? WHERE id = ?");
        $upd->execute([$roleBaru, $idTarget]);
        kirim(['status' => 'sukses', 'pesan' => 'Role diperbarui', 'data' => ['id' => $idTarget, 'role' => $roleBaru]]);
    }

    // F4 & F6: /wisata + /wisata/{id}/cuaca
    if ($seg[0] === 'wisata') {
        if (!empty($seg[1]) && !ctype_digit($seg[1])) {
            kirim(['status' => 'error', 'pesan' => 'ID harus berupa angka'], 400);
        }

        // GET /wisata/{id}/cuaca
        if (!empty($seg[1]) && ($seg[2] ?? '') === 'cuaca' && $method === 'GET') {
            $id = (int) $seg[1];
            $stmt = $db->prepare("SELECT id, nama, lokasi, latitude, longitude FROM wisata WHERE id = ?");
            $stmt->execute([$id]);
            $w = $stmt->fetch();
            if (!$w) kirim(['status' => 'error', 'pesan' => 'Destinasi tidak ditemukan'], 404);

            $lat = $w['latitude'] ?? -7.0;
            $lon = $w['longitude'] ?? 110.4;
            $url = $weather_url . '?' . http_build_query([
                'latitude' => $lat, 'longitude' => $lon, 'current_weather' => 'true',
            ]);

            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => $timeout_eksternal,
                CURLOPT_CONNECTTIMEOUT => $timeout_eksternal,
            ]);
            $resp = curl_exec($ch);
            $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err  = curl_error($ch);
            curl_close($ch);

            $cacheDir  = dirname(__DIR__) . '/storage/cache';
            $cacheFile = $cacheDir . "/cuaca_{$id}.json";
            if (!is_dir($cacheDir)) @mkdir($cacheDir, 0775, true);

            if ($resp !== false && $code >= 200 && $code < 300) {
                $decoded = json_decode($resp, true);
                $cw = $decoded['current_weather'] ?? null;
                if ($cw) {
                    $external_api_status = 'ok';
                    $payload = [
                        'wisata_id' => $id, 'nama' => $w['nama'],
                        'suhu_c' => $cw['temperature'] ?? null, 'kecepatan_angin_kmh' => $cw['windspeed'] ?? null,
                        'sumber' => 'Open-Meteo (https://api.open-meteo.com)', 'mode' => 'live',
                    ];
                    @file_put_contents($cacheFile, json_encode($payload));
                    kirim(['status' => 'sukses', 'data' => $payload]);
                }
            }

            $external_api_status = 'fallback:' . ($err ?: "http_$code");
            if (is_file($cacheFile)) {
                $cached = json_decode((string) file_get_contents($cacheFile), true);
                if (is_array($cached)) {
                    $cached['mode'] = 'cache_fallback';
                    kirim(['status' => 'sukses', 'pesan' => 'Layanan cuaca eksternal sedang gangguan, memakai cache', 'data' => $cached]);
                }
            }
            kirim(['status' => 'error', 'pesan' => 'Layanan cuaca eksternal tidak tersedia', 'sumber' => 'Open-Meteo'], 503);
        }

        // GET /wisata (paginasi, ?q=, ?sort=)
        if ($method === 'GET' && empty($seg[1])) {
            $page  = max(1, (int) ($_GET['page'] ?? 1));
            $limit = min(50, max(1, (int) ($_GET['limit'] ?? 10)));
            $off   = ($page - 1) * $limit;
            $q     = trim((string) ($_GET['q'] ?? ''));
            $sortMap = ['id' => 'id ASC', 'nama' => 'nama ASC', 'harga' => 'harga_tiket ASC', 'terbaru' => 'created_at DESC'];
            $orderBy = $sortMap[$_GET['sort'] ?? 'id'] ?? 'id ASC';

            $where = '';
            $params = [];
            if ($q !== '') {
                $where = "WHERE nama LIKE ? OR lokasi LIKE ?";
                $params = ["%$q%", "%$q%"];
            }
            $totalStmt = $db->prepare("SELECT COUNT(*) FROM wisata $where");
            $totalStmt->execute($params);
            $total = (int) $totalStmt->fetchColumn();

            $stmt = $db->prepare("SELECT * FROM wisata $where ORDER BY $orderBy LIMIT $limit OFFSET $off");
            $stmt->execute($params);
            kirim(['status' => 'sukses', 'meta' => ['page' => $page, 'limit' => $limit, 'total' => $total], 'data' => $stmt->fetchAll()]);
        }

        // GET /wisata/{id}
        if ($method === 'GET' && !empty($seg[1])) {
            $stmt = $db->prepare("SELECT * FROM wisata WHERE id = ?");
            $stmt->execute([(int) $seg[1]]);
            $row = $stmt->fetch();
            if (!$row) kirim(['status' => 'error', 'pesan' => 'Destinasi tidak ditemukan'], 404);
            kirim(['status' => 'sukses', 'data' => $row]);
        }

        // POST /wisata (admin/pengelola)
        if ($method === 'POST' && empty($seg[1])) {
            wajib_role($pengguna, ['admin', 'pengelola']);
            $nama   = trim((string) ($input['nama'] ?? ''));
            $lokasi = trim((string) ($input['lokasi'] ?? ''));
            $harga  = (int) ($input['harga_tiket'] ?? 0);
            if ($nama === '' || $lokasi === '' || $harga < 0) {
                kirim(['status' => 'error', 'pesan' => 'nama, lokasi, dan harga_tiket wajib valid'], 422);
            }
            $stmt = $db->prepare("INSERT INTO wisata (nama, lokasi, latitude, longitude, harga_tiket, deskripsi, dibuat_oleh) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$nama, $lokasi, $input['latitude'] ?? null, $input['longitude'] ?? null, $harga, $input['deskripsi'] ?? null, (int) $pengguna['sub']]);
            kirim(['status' => 'sukses', 'pesan' => 'Destinasi ditambahkan', 'id' => (int) $db->lastInsertId()], 201);
        }

        // PUT/PATCH/DELETE /wisata/{id}
        if (in_array($method, ['PUT', 'PATCH', 'DELETE'], true) && !empty($seg[1])) {
            wajib_role($pengguna, ['admin', 'pengelola']);
            $id = (int) $seg[1];
            if ($method === 'DELETE') {
                $del = $db->prepare("DELETE FROM wisata WHERE id = ?");
                $del->execute([$id]);
                if ($del->rowCount() === 0) kirim(['status' => 'error', 'pesan' => 'Destinasi tidak ditemukan'], 404);
                kirim(['status' => 'sukses', 'pesan' => 'Destinasi dihapus']);
            }
            $nama   = trim((string) ($input['nama'] ?? ''));
            $lokasi = trim((string) ($input['lokasi'] ?? ''));
            $harga  = (int) ($input['harga_tiket'] ?? 0);
            if ($nama === '' || $lokasi === '' || $harga < 0) {
                kirim(['status' => 'error', 'pesan' => 'Data wisata tidak valid'], 422);
            }
            $upd = $db->prepare("UPDATE wisata SET nama = ?, lokasi = ?, harga_tiket = ?, deskripsi = ? WHERE id = ?");
            $upd->execute([$nama, $lokasi, $harga, $input['deskripsi'] ?? null, $id]);
            if ($upd->rowCount() === 0) kirim(['status' => 'error', 'pesan' => 'Destinasi tidak ditemukan'], 404);
            kirim(['status' => 'sukses', 'pesan' => 'Destinasi diperbarui']);
        }
    }

    // F4 & F2: /ulasan (kepemilikan data untuk wisatawan)
    if ($seg[0] === 'ulasan') {
        $id = $seg[1] ?? null;
        if ($id !== null && !ctype_digit($id)) kirim(['status' => 'error', 'pesan' => 'ID harus angka'], 400);

        if ($method === 'GET' && $id === null) {
            $rows = $db->query("SELECT u.*, w.nama AS nama_wisata, usr.username FROM ulasan u JOIN wisata w ON u.wisata_id = w.id JOIN users usr ON u.user_id = usr.id ORDER BY u.id DESC")->fetchAll();
            kirim(['status' => 'sukses', 'data' => $rows]);
        }
        if ($method === 'POST' && $id === null) {
            $wisataId = (int) ($input['wisata_id'] ?? 0);
            $rating   = (int) ($input['rating'] ?? 0);
            if ($wisataId <= 0 || $rating < 1 || $rating > 5) {
                kirim(['status' => 'error', 'pesan' => 'wisata_id dan rating (1-5) wajib valid'], 422);
            }
            $cek = $db->prepare("SELECT id FROM wisata WHERE id = ?");
            $cek->execute([$wisataId]);
            if (!$cek->fetch()) kirim(['status' => 'error', 'pesan' => 'Destinasi tidak ditemukan'], 404);
            $ins = $db->prepare("INSERT INTO ulasan (wisata_id, user_id, rating, komentar) VALUES (?, ?, ?, ?)");
            $ins->execute([$wisataId, (int) $pengguna['sub'], $rating, $input['komentar'] ?? null]);
            kirim(['status' => 'sukses', 'pesan' => 'Ulasan ditambahkan', 'id' => (int) $db->lastInsertId()], 201);
        }
        if (in_array($method, ['PUT', 'PATCH', 'DELETE'], true) && $id !== null) {
            $stmt = $db->prepare("SELECT * FROM ulasan WHERE id = ?");
            $stmt->execute([(int) $id]);
            $ul = $stmt->fetch();
            if (!$ul) kirim(['status' => 'error', 'pesan' => 'Ulasan tidak ditemukan'], 404);

            $isOwner = ((int) $ul['user_id'] === (int) $pengguna['sub']);
            if ($pengguna['role'] !== 'admin' && !$isOwner) {
                kirim(['status' => 'error', 'pesan' => 'Hanya pemilik ulasan atau admin yang boleh mengubah/menghapus'], 403);
            }

            if ($method === 'DELETE') {
                $db->prepare("DELETE FROM ulasan WHERE id = ?")->execute([(int) $id]);
                kirim(['status' => 'sukses', 'pesan' => 'Ulasan dihapus']);
            }
            $rating = (int) ($input['rating'] ?? $ul['rating']);
            if ($rating < 1 || $rating > 5) kirim(['status' => 'error', 'pesan' => 'Rating harus 1-5'], 422);
            $db->prepare("UPDATE ulasan SET rating = ?, komentar = ? WHERE id = ?")
               ->execute([$rating, $input['komentar'] ?? $ul['komentar'], (int) $id]);
            kirim(['status' => 'sukses', 'pesan' => 'Ulasan diperbarui']);
        }
    }

    // F5: GET /logs khusus admin dengan filter & paginasi
    if ($seg[0] === 'logs' && $method === 'GET') {
        wajib_role($pengguna, ['admin']);
        $page   = max(1, (int) ($_GET['page'] ?? 1));
        $limit  = min(100, max(1, (int) ($_GET['limit'] ?? 20)));
        $off    = ($page - 1) * $limit;
        $conds  = [];
        $params = [];
        if (!empty($_GET['status']) && ctype_digit((string) $_GET['status'])) {
            $conds[]  = 'status_code = ?';
            $params[] = (int) $_GET['status'];
        }
        if (!empty($_GET['username'])) {
            $conds[]  = 'username = ?';
            $params[] = trim((string) $_GET['username']);
        }
        $where = $conds ? 'WHERE ' . implode(' AND ', $conds) : '';
        $stmt  = $db->prepare("SELECT * FROM log_api $where ORDER BY id DESC LIMIT $limit OFFSET $off");
        $stmt->execute($params);
        kirim(['status' => 'sukses', 'meta' => ['page' => $page, 'limit' => $limit], 'data' => $stmt->fetchAll()]);
    }

    kirim(['status' => 'error', 'pesan' => 'Alamat tidak ditemukan'], 404);
} catch (PDOException $e) {
    kirim(['status' => 'error', 'pesan' => 'Terjadi kesalahan pada database'], 500);
}