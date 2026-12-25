<?php

/*
|--------------------------------------------------------------------------
| PHP cURL API Test Client
|--------------------------------------------------------------------------
| Jalankan:
| php test_client.php
*/

$baseUrl = getenv('API_BASE_URL') ?: 'http://127.0.0.1:8000/api/v1';

$apiKey = getenv('API_KEY');

if (!$apiKey) {
    exit("API_KEY belum diatur pada environment.\n");
}

$accessToken = null;

function requestApi(
    string $method,
    string $endpoint,
    ?array $body = null,
    ?string $token = null
): array {
    global $baseUrl, $apiKey;

    $url = rtrim($baseUrl, '/') . '/' . ltrim($endpoint, '/');

    $headers = [
        'Accept: application/json',
        'X-API-Key: ' . $apiKey
    ];

    if ($body !== null) {
        $headers[] = 'Content-Type: application/json';
    }

    if ($token !== null) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }

    $ch = curl_init($url);

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_FOLLOWLOCATION => false
    ]);

    if ($body !== null) {
        curl_setopt(
            $ch,
            CURLOPT_POSTFIELDS,
            json_encode($body, JSON_THROW_ON_ERROR)
        );
    }

    $response = curl_exec($ch);
    $curlError = curl_error($ch);
    $curlNo = curl_errno($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    curl_close($ch);

    if ($response === false) {
        return [
            'transport_error' => true,
            'curl_errno' => $curlNo,
            'message' => $curlError
        ];
    }

    try {
        $json = json_decode($response, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        $json = [
            'raw_response' => $response,
            'json_error' => $e->getMessage()
        ];
    }

    return [
        'transport_error' => false,
        'http_status' => $httpCode,
        'response' => $json
    ];
}

function tampilkan(string $judul, array $hasil): void
{
    echo "\n====================================\n";
    echo $judul . "\n";
    echo "====================================\n";

    echo json_encode(
        $hasil,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
    ) . "\n";
}

// 1. Cek API
tampilkan(
    '1. Cek API',
    requestApi('GET', '')
);

// 2. Login
$login = requestApi('POST', 'login', [
    'username' => getenv('TEST_USERNAME') ?: 'admin',
    'password' => getenv('TEST_PASSWORD') ?: 'password'
]);

tampilkan('2. Login', $login);

if (
    $login['transport_error'] ||
    !isset($login['response']['tokens']['access_token'])
) {
    exit("Login gagal. Pemeriksaan berikutnya dihentikan.\n");
}

$accessToken = $login['response']['tokens']['access_token'];

// 3. Profil
tampilkan(
    '3. Profil pengguna',
    requestApi('GET', 'me', null, $accessToken)
);

// 4. Daftar film
tampilkan(
    '4. Daftar film',
    requestApi('GET', 'films', null, $accessToken)
);

// 5. Tambah film
$filmBaru = [
    'kode_film' => 'TEST' . date('His'),
    'judul' => 'Film Pengujian API',
    'genre' => 'Drama',
    'durasi_menit' => 100,
    'rating' => 8.5
];

$create = requestApi(
    'POST',
    'films',
    $filmBaru,
    $accessToken
);

tampilkan('5. Tambah film', $create);

$filmId = $create['response']['data']['id'] ?? null;

// 6. Detail film
if ($filmId) {
    tampilkan(
        '6. Detail film',
        requestApi('GET', 'films/' . $filmId, null, $accessToken)
    );

    // 7. Update film
    $filmBaru['judul'] = 'Film Pengujian API Diperbarui';

    tampilkan(
        '7. Update film',
        requestApi(
            'PUT',
            'films/' . $filmId,
            $filmBaru,
            $accessToken
        )
    );

    // 8. Hapus film
    tampilkan(
        '8. Hapus film',
        requestApi(
            'DELETE',
            'films/' . $filmId,
            null,
            $accessToken
        )
    );
}

// 9. Logout
tampilkan(
    '9. Logout',
    requestApi('POST', 'logout', [], $accessToken)
);

echo "\nPengujian selesai.\n";
