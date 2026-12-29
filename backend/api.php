<?php
// Schnittstelle der App. Aufruf: api.php?r=<aktion>
// Schritt 1: Einrichtung (setup), Anmeldung (login/logout/me).
// Spiele, Captains und Live-Ansicht folgen in Schritt 2 und 3.

require __DIR__ . '/lib/db.php';
require __DIR__ . '/lib/http.php';

$r = $_GET['r'] ?? '';
$m = $_SERVER['REQUEST_METHOD'];
$pdo = db();

switch ($r) {

    // Gesamter Datenstand der App (Anlagen, Spieler, Teams, Regelwerk-Daten).
    // Lesen ist öffentlich, Schreiben nur für den Admin.
    case 'setup':
        if ($m === 'GET') {
            $row = $pdo->query("SELECT data, updated FROM setup WHERE id = 1")->fetch();
            json_out([
                'data' => $row ? json_decode($row['data'], true) : null,
                'updated' => $row ? (int)$row['updated'] : 0,
            ]);
        }
        if ($m === 'PUT') {
            require_admin();
            $body = body_json();
            if (!isset($body['data']) || !is_array($body['data'])) {
                fail('Ungültige Daten');
            }
            $json = json_encode($body['data'], JSON_UNESCAPED_UNICODE);
            if ($json === false || strlen($json) > 5000000) {
                fail('Daten zu groß oder ungültig');
            }
            $now = time();
            $pdo->prepare("DELETE FROM setup WHERE id = 1")->execute();
            $pdo->prepare("INSERT INTO setup (id, data, updated) VALUES (1, ?, ?)")->execute([$json, $now]);
            audit($pdo, 'admin', 'setup_gespeichert');
            json_out(['ok' => true, 'updated' => $now]);
        }
        fail('Methode nicht erlaubt', 405);

    case 'login':
        if ($m !== 'POST') {
            fail('Methode nicht erlaubt', 405);
        }
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $st = $pdo->prepare("SELECT COUNT(*) AS n FROM login_fail WHERE ip = ? AND zeit > ?");
        $st->execute([$ip, time() - 900]);
        if ((int)$st->fetch()['n'] >= 5) {
            fail('Zu viele Fehlversuche. Bitte 15 Minuten warten.', 429);
        }
        $body = body_json();
        $adm = $pdo->query("SELECT email, password_hash FROM admin WHERE id = 1")->fetch();
        $ok = $adm
            && isset($body['email'], $body['password'])
            && hash_equals(strtolower($adm['email']), strtolower(trim((string)$body['email'])))
            && password_verify((string)$body['password'], $adm['password_hash']);
        if (!$ok) {
            $pdo->prepare("INSERT INTO login_fail (id, ip, zeit) VALUES (?, ?, ?)")->execute([new_id(), $ip, time()]);
            usleep(800000);
            fail('E-Mail oder Passwort falsch', 401);
        }
        session_start_secure();
        session_regenerate_id(true);
        $_SESSION['admin'] = true;
        audit($pdo, 'admin', 'login');
        json_out(['ok' => true]);

    case 'logout':
        session_start_secure();
        $_SESSION = [];
        session_destroy();
        json_out(['ok' => true]);

    case 'me':
        session_start_secure();
        json_out(['admin' => !empty($_SESSION['admin'])]);

    default:
        fail('Unbekannte Anfrage', 404);
}
