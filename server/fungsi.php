<?php

require_once __DIR__ . '/jwt.php';

$username_log = null;

function kirim(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    try {
        echo json_encode(
            $data,
            JSON_UNESCAPED_UNICODE |
            JSON_UNESCAPED_SLASHES |
            JSON_THROW_ON_ERROR
        );
    } catch (JsonException $e) {
        http_response_code(500);
        echo '{"success":false,"message":"Gagal membuat respons JSON."}';
    }

    exit;
}

function ambil_json(): array
{
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';

    if (
        !str_contains(strtolower($contentType), 'application/json')
    ) {
        kirim([
            'success' => false,
            'message' => 'Content-Type harus application/json.'
        ], 415);
    }

    $raw = file_get_contents('php://input');

    try {
        $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        kirim([
            'success' => false,
            'message' => 'Format JSON tidak valid.'
        ], 400);
    }

    if (!is_array($data)) {
        kirim([
            'success' => false,
            'message' => 'Body JSON harus berupa object.'
        ], 400);
    }

    return $data;
}

function ambil_header(string $nama): ?string
{
    $key = 'HTTP_' . strtoupper(str_replace('-', '_', $nama));

    return $_SERVER[$key] ?? null;
}

function wajib_api_key(): void
{
    $key = ambil_header('X-API-Key');

    if (!$key || !hash_equals(API_KEY, $key)) {
        header('WWW-Authenticate: ApiKey');

        kirim([
            'success' => false,
            'message' => 'API Key tidak valid atau tidak tersedia.'
        ], 401);
    }
}

function ambil_token(): ?string
{
    $header = ambil_header('Authorization');

    if (!$header && function_exists('getallheaders')) {
        $headers = getallheaders();
        $header = $headers['Authorization'] ?? $headers['authorization'] ?? null;
    }

    if (!$header || !preg_match('/^Bearer\s+(.+)$/i', $header, $matches)) {
        return null;
    }

    return trim($matches[1]);
}

function catat_log(
    PDO $pdo,
    int $status,
    string $pesan = ''
): void {
    global $username_log;

    try {
        $stmt = $pdo->prepare(
            "INSERT INTO log_api
            (waktu, method, path, status, ip, username, pesan)
            VALUES (NOW(), ?, ?, ?, ?, ?, ?)"
        );

        $stmt->execute([
            $_SERVER['REQUEST_METHOD'] ?? '',
            $_SERVER['REQUEST_URI'] ?? '',
            $status,
            $_SERVER['REMOTE_ADDR'] ?? '',
            $username_log,
            substr($pesan, 0, 500)
        ]);
    } catch (Throwable $e) {
        error_log('Gagal mencatat log API: ' . $e->getMessage());
    }
}

function audit(
    PDO $pdo,
    string $aksi,
    string $resource,
    ?int $resourceId,
    string $hasil,
    string $ringkasan = ''
): void {
    global $username_log;

    try {
        $stmt = $pdo->prepare(
            "INSERT INTO audit_log
            (waktu, aksi, resource, resource_id, actor, ip, hasil, ringkasan)
            VALUES (NOW(), ?, ?, ?, ?, ?, ?, ?)"
        );

        $stmt->execute([
            $aksi,
            $resource,
            $resourceId,
            $username_log,
            $_SERVER['REMOTE_ADDR'] ?? '',
            $hasil,
            substr($ringkasan, 0, 1000)
        ]);
    } catch (Throwable $e) {
        error_log('Gagal mencatat audit: ' . $e->getMessage());
    }
}

function wajib_login(PDO $pdo): array
{
    global $username_log;

    $token = ambil_token();

    if (!$token) {
        header('WWW-Authenticate: Bearer');

        kirim([
            'success' => false,
            'message' => 'Token Bearer diperlukan.'
        ], 401);
    }

    $payload = cek_token($token);

    if (!$payload || $payload['type'] !== 'access') {
        kirim([
            'success' => false,
            'message' => 'Token tidak valid atau kedaluwarsa.'
        ], 401);
    }

    $stmt = $pdo->prepare(
        "SELECT id FROM token_blacklist
         WHERE jti = ? OR sid = ? LIMIT 1"
    );

    $stmt->execute([$payload['jti'], $payload['sid']]);

    if ($stmt->fetch()) {
        kirim([
            'success' => false,
            'message' => 'Token telah dicabut.'
        ], 401);
    }

    $username_log = $payload['username'];

    return $payload;
}

function wajib_role(array $user, string $role): void
{
    if (($user['role'] ?? '') !== $role) {
        kirim([
            'success' => false,
            'message' => 'Kamu tidak memiliki hak akses.'
        ], 403);
    }
}

function wajib_admin(array $user): void
{
    wajib_role($user, 'admin');
}

function buat_pasangan_token(array $user): array
{
    $sid = bin2hex(random_bytes(16));

    $base = [
        'sub' => (int) $user['id'],
        'username' => $user['username'],
        'role' => $user['role'],
        'sid' => $sid,
        'iat' => time()
    ];

    $access = $base;
    $access['jti'] = bin2hex(random_bytes(16));
    $access['type'] = 'access';
    $access['exp'] = time() + ACCESS_TOKEN_TTL;

    $refresh = $base;
    $refresh['jti'] = bin2hex(random_bytes(16));
    $refresh['type'] = 'refresh';
    $refresh['exp'] = time() + REFRESH_TOKEN_TTL;

    return [
        'access_token' => buat_token($access),
        'refresh_token' => buat_token($refresh),
        'token_type' => 'Bearer',
        'expires_in' => ACCESS_TOKEN_TTL
    ];
}

function cek_input_film(array $data): array
{
    $errors = [];

    $kode = trim((string) ($data['kode_film'] ?? ''));
    $judul = trim((string) ($data['judul'] ?? ''));
    $genre = trim((string) ($data['genre'] ?? ''));
    $durasi = filter_var(
        $data['durasi_menit'] ?? null,
        FILTER_VALIDATE_INT
    );

    $rating = filter_var(
        $data['rating'] ?? null,
        FILTER_VALIDATE_FLOAT
    );

    if ($kode === '' || strlen($kode) > 30) {
        $errors['kode_film'] = 'Kode film wajib diisi, maksimal 30 karakter.';
    }

    if ($judul === '' || strlen($judul) > 150) {
        $errors['judul'] = 'Judul wajib diisi, maksimal 150 karakter.';
    }

    if ($genre === '' || strlen($genre) > 80) {
        $errors['genre'] = 'Genre wajib diisi, maksimal 80 karakter.';
    }

    if ($durasi === false || $durasi <= 0) {
        $errors['durasi_menit'] = 'Durasi harus berupa bilangan bulat positif.';
    }

    if (
        $rating === false ||
        !is_finite((float) $rating) ||
        $rating < 0 ||
        $rating > 10
    ) {
        $errors['rating'] = 'Rating harus berupa angka antara 0 sampai 10.';
    }

    if ($errors) {
        kirim([
            'success' => false,
            'message' => 'Validasi data gagal.',
            'errors' => $errors
        ], 422);
    }

    return [
        'kode_film' => $kode,
        'judul' => $judul,
        'genre' => $genre,
        'durasi_menit' => $durasi,
        'rating' => (float) $rating
    ];
}

function batasi_request(PDO $pdo): void
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';

    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM log_api
         WHERE ip = ? AND waktu >= DATE_SUB(NOW(), INTERVAL 1 MINUTE)"
    );

    $stmt->execute([$ip]);

    if ((int) $stmt->fetchColumn() >= RATE_LIMIT) {
        header('Retry-After: 60');

        kirim([
            'success' => false,
            'message' => 'Terlalu banyak request. Coba lagi setelah 60 detik.'
        ], 429);
    }


    function catat_request_masuk(PDO $pdo): void
    {
        global $username_log;

        try {
            $stmt = $pdo->prepare(
                "INSERT INTO log_api
                (waktu, method, path, status, ip, username, pesan)
                VALUES (NOW(), ?, ?, 200, ?, ?, ?)"
            );

            $stmt->execute([
                $_SERVER['REQUEST_METHOD'] ?? '',
                $_SERVER['REQUEST_URI'] ?? '',
                $_SERVER['REMOTE_ADDR'] ?? '',
                $username_log,
                'Request diterima.'
            ]);
        } catch (Throwable $e) {
            error_log('Request log gagal: ' . $e->getMessage());
        }
    }

}
