<?php
// Antwort-, Sitzungs- und Eingabe-Hilfen.

function json_out($data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function fail(string $msg, int $code = 400): void {
    json_out(['error' => $msg], $code);
}

// Sitzung: nur Cookie, kein Zugriff aus JavaScript, nur gleiche Seite
function session_start_secure(): void {
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name('gasid');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']),
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    session_start();
}

function require_admin(): void {
    session_start_secure();
    if (empty($_SESSION['admin'])) {
        fail('Nicht angemeldet', 401);
    }
}

function body_json(): array {
    $raw = file_get_contents('php://input');
    $d = json_decode($raw ?: 'null', true);
    return is_array($d) ? $d : [];
}
