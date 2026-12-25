<?php

require_once __DIR__ . '/koneksi.php';
require_once __DIR__ . '/fungsi.php';

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-API-Key');
header('Access-Control-Max-Age: 86400');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

// Hapus prefix folder server jika menggunakan Laragon.
$scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));

if ($scriptDir !== '/' && $scriptDir !== '.') {
    if (str_starts_with($path, $scriptDir)) {
        $path = substr($path, strlen($scriptDir));
    }
}

$path = '/' . trim($path, '/');

if ($path === '/') {
    kirim([
        'success' => true,
        'message' => 'API Film aktif.',
        'version' => 'v1'
    ]);
}

// Endpoint utama API versi 1.
if ($path === '/api/v1') {
    kirim([
        'success' => true,
        'message' => 'API Film aktif.',
        'version' => 'v1'
    ], 200);
}

// Pastikan semua endpoint menggunakan prefix /api/v1/
if (!str_starts_with($path, '/api/v1/')) {
    kirim([
        'success' => false,
        'message' => 'Endpoint tidak ditemukan.'
    ], 404);
}

$endpoint = substr($path, strlen('/api/v1/'));
$segments = explode('/', trim($endpoint, '/'));

$resource = $segments[0] ?? '';
$id = $segments[1] ?? null;
$subResource = $segments[2] ?? null;

if ($id !== null && !ctype_digit($id)) {
    kirim([
        'success' => false,
        'message' => 'ID harus berupa angka.'
    ], 400);
}

try {
    wajib_api_key();
    batasi_request($pdo);
    catat_request_masuk($pdo);

    /*
    |--------------------------------------------------------------------------
    | REGISTER
    |--------------------------------------------------------------------------
    */
    if ($resource === 'register' && $method === 'POST' && $id === null) {
        $data = ambil_json();

        $username = trim((string) ($data['username'] ?? ''));
        $password = (string) ($data['password'] ?? '');

        $errors = [];

        if (
            strlen($username) < 3 ||
            strlen($username) > 50 ||
            !preg_match('/^[a-zA-Z0-9_]+$/', $username)
        ) {
            $errors['username'] = 'Username 3-50 karakter, hanya huruf, angka, dan underscore.';
        }

        if (strlen($password) < 8) {
            $errors['password'] = 'Password minimal 8 karakter.';
        }

        if ($errors) {
            kirim([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors' => $errors
            ], 422);
        }

        $stmt = $pdo->prepare(
            "INSERT INTO users (username, password, role)
             VALUES (?, ?, 'user')"
        );

        try {
            $stmt->execute([
                $username,
                password_hash($password, PASSWORD_DEFAULT)
            ]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                kirim([
                    'success' => false,
                    'message' => 'Username sudah digunakan.'
                ], 409);
            }

            throw $e;
        }

        audit(
            $pdo,
            'REGISTER',
            'users',
            (int) $pdo->lastInsertId(),
            'SUCCESS',
            'Pendaftaran akun baru.'
        );

        kirim([
            'success' => true,
            'message' => 'Registrasi berhasil.'
        ], 201);
    }

    /*
    |--------------------------------------------------------------------------
    | LOGIN
    |--------------------------------------------------------------------------
    */
    if ($resource === 'login' && $method === 'POST' && $id === null) {
        $data = ambil_json();

        $username = trim((string) ($data['username'] ?? ''));
        $password = (string) ($data['password'] ?? '');

        if ($username === '' || $password === '') {
            kirim([
                'success' => false,
                'message' => 'Username dan password wajib diisi.'
            ], 422);
        }

        $stmt = $pdo->prepare(
            "SELECT id, username, password, role
             FROM users WHERE username = ? LIMIT 1"
        );

        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password'])) {
            kirim([
                'success' => false,
                'message' => 'Username atau password salah.'
            ], 401);
        }

        $tokens = buat_pasangan_token($user);

        audit(
            $pdo,
            'LOGIN',
            'users',
            (int) $user['id'],
            'SUCCESS',
            'Pengguna berhasil login.'
        );

        kirim([
            'success' => true,
            'message' => 'Login berhasil.',
            'user' => [
                'id' => (int) $user['id'],
                'username' => $user['username'],
                'role' => $user['role']
            ],
            'tokens' => $tokens
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | REFRESH TOKEN
    |--------------------------------------------------------------------------
    */
    if ($resource === 'refresh' && $method === 'POST' && $id === null) {
        $data = ambil_json();
        $refreshToken = (string) ($data['refresh_token'] ?? '');

        $payload = cek_token($refreshToken);

        if (!$payload || $payload['type'] !== 'refresh') {
            kirim([
                'success' => false,
                'message' => 'Refresh token tidak valid.'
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
                'message' => 'Refresh token telah dicabut.'
            ], 401);
        }

        $stmt = $pdo->prepare(
            "SELECT id, username, role FROM users WHERE id = ?"
        );

        $stmt->execute([$payload['sub']]);
        $user = $stmt->fetch();

        if (!$user) {
            kirim([
                'success' => false,
                'message' => 'Pengguna tidak ditemukan.'
            ], 404);
        }

        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare(
                "INSERT INTO token_blacklist (jti, sid, user_id, expires_at)
                 VALUES (?, ?, ?, FROM_UNIXTIME(?))"
            );

            $stmt->execute([
                $payload['jti'],
                $payload['sid'],
                $payload['sub'],
                $payload['exp']
            ]);

            $tokens = buat_pasangan_token($user);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        kirim([
            'success' => true,
            'message' => 'Token berhasil diperbarui.',
            'tokens' => $tokens
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | SEMUA ENDPOINT DI BAWAH INI MEMERLUKAN LOGIN
    |--------------------------------------------------------------------------
    */
    $user = wajib_login($pdo);

    /*
    |--------------------------------------------------------------------------
    | LOGOUT
    |--------------------------------------------------------------------------
    */
    if ($resource === 'logout' && $method === 'POST' && $id === null) {
        $token = cek_token(ambil_token());

        $stmt = $pdo->prepare(
            "INSERT INTO token_blacklist (jti, sid, user_id, expires_at)
             VALUES (?, ?, ?, FROM_UNIXTIME(?))"
        );

        $stmt->execute([
            $token['jti'],
            $token['sid'],
            $token['sub'],
            $token['exp']
        ]);

        audit(
            $pdo,
            'LOGOUT',
            'users',
            (int) $user['sub'],
            'SUCCESS',
            'Pengguna logout.'
        );

        kirim([
            'success' => true,
            'message' => 'Logout berhasil.'
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | PROFILE
    |--------------------------------------------------------------------------
    */
    if ($resource === 'me' && $id === null && $subResource === null) {
        if ($method !== 'GET') {
            header('Allow: GET');
            kirim([
                'success' => false,
                'message' => 'Method tidak diizinkan.'
            ], 405);
        }

        kirim([
            'success' => true,
            'data' => [
                'id' => (int) $user['sub'],
                'username' => $user['username'],
                'role' => $user['role']
            ]
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | CHANGE PASSWORD
    |--------------------------------------------------------------------------
    */
    if (
        $resource === 'me' &&
        $id === 'password' &&
        $subResource === null
    ) {
        if ($method !== 'PUT') {
            header('Allow: PUT');
            kirim([
                'success' => false,
                'message' => 'Method tidak diizinkan.'
            ], 405);
        }

        $data = ambil_json();
        $passwordLama = (string) ($data['password_lama'] ?? '');
        $passwordBaru = (string) ($data['password_baru'] ?? '');

        if (strlen($passwordBaru) < 8) {
            kirim([
                'success' => false,
                'message' => 'Password baru minimal 8 karakter.'
            ], 422);
        }

        $stmt = $pdo->prepare(
            "SELECT password FROM users WHERE id = ?"
        );

        $stmt->execute([$user['sub']]);
        $account = $stmt->fetch();

        if (!$account || !password_verify($passwordLama, $account['password'])) {
            kirim([
                'success' => false,
                'message' => 'Password lama salah.'
            ], 401);
        }

        $stmt = $pdo->prepare(
            "UPDATE users SET password = ? WHERE id = ?"
        );

        $stmt->execute([
            password_hash($passwordBaru, PASSWORD_DEFAULT),
            $user['sub']
        ]);

        audit(
            $pdo,
            'CHANGE_PASSWORD',
            'users',
            (int) $user['sub'],
            'SUCCESS',
            'Password pengguna diubah.'
        );

        kirim([
            'success' => true,
            'message' => 'Password berhasil diubah.'
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | FILMS
    |--------------------------------------------------------------------------
    */
    if ($resource === 'films') {
        if ($id === null) {
            // GET /films
            if ($method === 'GET') {
                $stmt = $pdo->query(
                    "SELECT id, kode_film, judul, genre,
                            durasi_menit, rating, created_at
                     FROM film ORDER BY id DESC"
                );

                kirim([
                    'success' => true,
                    'data' => $stmt->fetchAll()
                ]);
            }

            // POST /films
            if ($method === 'POST') {
                wajib_admin($user);
                $data = cek_input_film(ambil_json());

                $stmt = $pdo->prepare(
                    "INSERT INTO film
                     (kode_film, judul, genre, durasi_menit, rating)
                     VALUES (?, ?, ?, ?, ?)"
                );

                try {
                    $stmt->execute(array_values($data));
                } catch (PDOException $e) {
                    if ($e->getCode() === '23000') {
                        kirim([
                            'success' => false,
                            'message' => 'Kode film sudah digunakan.'
                        ], 409);
                    }

                    throw $e;
                }

                $filmId = (int) $pdo->lastInsertId();

                audit(
                    $pdo,
                    'CREATE',
                    'film',
                    $filmId,
                    'SUCCESS',
                    json_encode($data, JSON_UNESCAPED_UNICODE)
                );

                kirim([
                    'success' => true,
                    'message' => 'Film berhasil ditambahkan.',
                    'data' => ['id' => $filmId] + $data
                ], 201);
            }

            header('Allow: GET, POST');

            kirim([
                'success' => false,
                'message' => 'Method tidak diizinkan.'
            ], 405);
        }

        // GET /films/{id}
        if ($method === 'GET') {
            $stmt = $pdo->prepare(
                "SELECT id, kode_film, judul, genre,
                        durasi_menit, rating, created_at
                 FROM film WHERE id = ?"
            );

            $stmt->execute([(int) $id]);
            $film = $stmt->fetch();

            if (!$film) {
                kirim([
                    'success' => false,
                    'message' => 'Film tidak ditemukan.'
                ], 404);
            }

            kirim([
                'success' => true,
                'data' => $film
            ]);
        }

        // PUT /films/{id}
        if ($method === 'PUT') {
            wajib_admin($user);
            $data = cek_input_film(ambil_json());

            $stmt = $pdo->prepare(
                "SELECT id FROM film WHERE id = ?"
            );

            $stmt->execute([(int) $id]);

            if (!$stmt->fetch()) {
                kirim([
                    'success' => false,
                    'message' => 'Film tidak ditemukan.'
                ], 404);
            }

            $stmt = $pdo->prepare(
                "UPDATE film
                 SET kode_film = ?, judul = ?, genre = ?,
                     durasi_menit = ?, rating = ?
                 WHERE id = ?"
            );

            try {
                $stmt->execute([
                    $data['kode_film'],
                    $data['judul'],
                    $data['genre'],
                    $data['durasi_menit'],
                    $data['rating'],
                    (int) $id
                ]);
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') {
                    kirim([
                        'success' => false,
                        'message' => 'Kode film sudah digunakan.'
                    ], 409);
                }

                throw $e;
            }

            audit(
                $pdo,
                'UPDATE',
                'film',
                (int) $id,
                'SUCCESS',
                json_encode($data, JSON_UNESCAPED_UNICODE)
            );

            kirim([
                'success' => true,
                'message' => 'Film berhasil diperbarui.',
                'data' => ['id' => (int) $id] + $data
            ]);
        }

        // DELETE /films/{id}
        if ($method === 'DELETE') {
            wajib_admin($user);

            $stmt = $pdo->prepare(
                "DELETE FROM film WHERE id = ?"
            );

            $stmt->execute([(int) $id]);

            if ($stmt->rowCount() === 0) {
                kirim([
                    'success' => false,
                    'message' => 'Film tidak ditemukan.'
                ], 404);
            }

            audit(
                $pdo,
                'DELETE',
                'film',
                (int) $id,
                'SUCCESS',
                'Data film dihapus.'
            );

            kirim([
                'success' => true,
                'message' => 'Film berhasil dihapus.'
            ]);
        }

        header('Allow: GET, PUT, DELETE');

        kirim([
            'success' => false,
            'message' => 'Method tidak diizinkan.'
        ], 405);
    }

    /*
    |--------------------------------------------------------------------------
    | API LOGS - ADMIN
    |--------------------------------------------------------------------------
    */
    if ($resource === 'logs' && $id === null) {
        wajib_admin($user);

        if ($method !== 'GET') {
            header('Allow: GET');
            kirim([
                'success' => false,
                'message' => 'Method tidak diizinkan.'
            ], 405);
        }

        $stmt = $pdo->query(
            "SELECT id, waktu, method, path, status, ip, username, pesan
             FROM log_api ORDER BY id DESC LIMIT 100"
        );

        kirim([
            'success' => true,
            'data' => $stmt->fetchAll()
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | UNKNOWN ROUTE
    |--------------------------------------------------------------------------
    */
    kirim([
        'success' => false,
        'message' => 'Endpoint tidak ditemukan.'
    ], 404);

} catch (PDOException $e) {
    error_log('Database error: ' . $e->getMessage());

    if ($e->getCode() === '23000') {
        kirim([
            'success' => false,
            'message' => 'Data bertentangan dengan aturan database.'
        ], 409);
    }

    kirim([
        'success' => false,
        'message' => 'Terjadi kesalahan pada database.'
    ], 500);

} catch (Throwable $e) {
    error_log('API error: ' . $e->getMessage());

    kirim([
        'success' => false,
        'message' => 'Terjadi kesalahan internal server.'
    ], 500);
}
