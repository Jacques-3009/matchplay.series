<?php
// Datenbankverbindung, Tabellen und Hilfsfunktionen.
// Die Konfiguration liegt außerhalb des öffentlichen Ordners: ../../private/config.php
// relativ zum Ordner backend/ (also neben dem Webordner absolute-matchplay.de).

function cfg(): array {
    static $c = null;
    if ($c === null) {
        $file = dirname(__DIR__, 3) . '/private/config.php';
        if (!is_file($file)) {
            http_response_code(500);
            exit('Konfiguration fehlt: private/config.php');
        }
        $c = require $file;
    }
    return $c;
}

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $c = cfg();
        $pdo = new PDO($c['db_dsn'], $c['db_user'] ?? null, $c['db_pass'] ?? null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }
    return $pdo;
}

// Nur bei der Ersteinrichtung (setup.php) aufrufen, nicht bei jeder Anfrage.
function ensure_schema(PDO $pdo): void {
    $stmts = [
        "CREATE TABLE IF NOT EXISTS setup (
            id INT PRIMARY KEY,
            data LONGTEXT NOT NULL,
            updated INT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS admin (
            id INT PRIMARY KEY,
            email VARCHAR(190) NOT NULL,
            password_hash VARCHAR(255) NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS login_fail (
            id VARCHAR(40) PRIMARY KEY,
            ip VARCHAR(45) NOT NULL,
            zeit INT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS audit (
            id VARCHAR(40) PRIMARY KEY,
            zeit INT NOT NULL,
            rolle VARCHAR(20) NOT NULL,
            aktion VARCHAR(60) NOT NULL,
            ref VARCHAR(60) NOT NULL DEFAULT '',
            detail TEXT
        )",
        "CREATE TABLE IF NOT EXISTS captains (
            id VARCHAR(40) PRIMARY KEY,
            team_id VARCHAR(40) NOT NULL,
            token_hash CHAR(64) NOT NULL,
            name VARCHAR(100) NOT NULL DEFAULT '',
            active INT NOT NULL DEFAULT 1,
            created INT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS matches (
            id VARCHAR(40) PRIMARY KEY,
            group_id VARCHAR(40) NOT NULL DEFAULT '',
            home_team VARCHAR(40) NOT NULL,
            away_team VARCHAR(40) NOT NULL,
            facility_id VARCHAR(40) NOT NULL DEFAULT '',
            termin_datum VARCHAR(10) NOT NULL DEFAULT '',
            termin_zeit VARCHAR(5) NOT NULL DEFAULT '',
            status VARCHAR(20) NOT NULL DEFAULT 'offen',
            scores LONGTEXT,
            entered_by VARCHAR(40) NOT NULL DEFAULT '',
            entered_at INT NOT NULL DEFAULT 0,
            confirmed_by VARCHAR(40) NOT NULL DEFAULT '',
            confirmed_at INT NOT NULL DEFAULT 0
        )",
        "CREATE TABLE IF NOT EXISTS einladung (
            id INT PRIMARY KEY,
            token_hash CHAR(64) NOT NULL,
            created INT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS anmeldungen (
            id VARCHAR(40) PRIMARY KEY,
            created INT NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'offen',
            team_name VARCHAR(100) NOT NULL DEFAULT '',
            payload LONGTEXT NOT NULL
        )",
    ];
    foreach ($stmts as $s) {
        $pdo->exec($s);
    }
}

function new_id(): string {
    return bin2hex(random_bytes(16));
}

function audit(PDO $pdo, string $rolle, string $aktion, string $ref = '', string $detail = ''): void {
    $st = $pdo->prepare("INSERT INTO audit (id, zeit, rolle, aktion, ref, detail) VALUES (?, ?, ?, ?, ?, ?)");
    $st->execute([new_id(), time(), $rolle, $aktion, $ref, $detail]);
}
