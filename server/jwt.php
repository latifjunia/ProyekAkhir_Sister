<?php

require_once __DIR__ . '/config.php';

function base64url_encode(string $data): string
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function base64url_decode(string $data)
{
    $padding = strlen($data) % 4;

    if ($padding > 0) {
        $data .= str_repeat('=', 4 - $padding);
    }

    return base64_decode(strtr($data, '-_', '+/'), true);
}

function buat_token(array $payload): string
{
    $header = [
        'typ' => 'JWT',
        'alg' => 'HS256'
    ];

    $headerEncoded = base64url_encode(
        json_encode($header, JSON_THROW_ON_ERROR)
    );

    $payloadEncoded = base64url_encode(
        json_encode($payload, JSON_THROW_ON_ERROR)
    );

    $signature = hash_hmac(
        'sha256',
        $headerEncoded . '.' . $payloadEncoded,
        JWT_SECRET,
        true
    );

    return $headerEncoded . '.' .
        $payloadEncoded . '.' .
        base64url_encode($signature);
}

function cek_token(string $token)
{
    $parts = explode('.', $token);

    if (count($parts) !== 3) {
        return false;
    }

    [$headerPart, $payloadPart, $signaturePart] = $parts;

    $headerJson = base64url_decode($headerPart);
    $payloadJson = base64url_decode($payloadPart);
    $signature = base64url_decode($signaturePart);

    if ($headerJson === false || $payloadJson === false || $signature === false) {
        return false;
    }

    $header = json_decode($headerJson, true);
    $payload = json_decode($payloadJson, true);

    if (!is_array($header) || !is_array($payload)) {
        return false;
    }

    if (($header['alg'] ?? '') !== 'HS256') {
        return false;
    }

    $expected = hash_hmac(
        'sha256',
        $headerPart . '.' . $payloadPart,
        JWT_SECRET,
        true
    );

    if (!hash_equals($expected, $signature)) {
        return false;
    }

    if (
        !isset($payload['sub'], $payload['username'], $payload['role'],
            $payload['iat'], $payload['exp'], $payload['jti'],
            $payload['sid'], $payload['type'])
    ) {
        return false;
    }

    if ($payload['exp'] < time()) {
        return false;
    }

    if (!in_array($payload['role'], ['admin', 'user'], true)) {
        return false;
    }

    if (!in_array($payload['type'], ['access', 'refresh'], true)) {
        return false;
    }

    return $payload;
}
