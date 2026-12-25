<?php

function env_value(string $name, $default = null)
{
    $value = getenv($name);
    return ($value === false || $value === '') ? $default : $value;
}

define('DB_HOST', env_value('DB_HOST', '127.0.0.1'));
define('DB_PORT', env_value('DB_PORT', '3308'));
define('DB_NAME', env_value('DB_NAME', 'film_db'));
define('DB_USER', env_value('DB_USER', 'root'));
define('DB_PASS', env_value('DB_PASS', ''));

define('JWT_SECRET', env_value('JWT_SECRET', ''));
define('API_KEY', env_value('API_KEY', ''));

define('ACCESS_TOKEN_TTL', (int) env_value('ACCESS_TOKEN_TTL', 300));
define('REFRESH_TOKEN_TTL', (int) env_value('REFRESH_TOKEN_TTL', 86400));
define('RATE_LIMIT', (int) env_value('RATE_LIMIT', 60));

if (JWT_SECRET === '' || API_KEY === '') {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');

    echo json_encode([
        'success' => false,
        'message' => 'Konfigurasi keamanan server belum tersedia.'
    ]);

    exit;
}
