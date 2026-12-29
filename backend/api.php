<?php
// Schnittstelle der App. Aufruf: api.php?r=<aktion>
// Schritt 1: Datenstand (setup), Admin-Anmeldung (login/logout/me)
// Schritt 2: Spiele, Captain-Zugänge, Eintragen und Bestätigen der Ergebnisse

require __DIR__ . '/lib/db.php';
require __DIR__ . '/lib/http.php';
require __DIR__ . '/lib/matches.php';
require __DIR__ . '/lib/anmeldung.php';

$r = $_GET['r'] ?? '';
$m = $_SERVER['REQUEST_METHOD'];
$pdo = db();

// Wer fragt an? Ein Captain-Token im Header gilt vorrangig (Captain-Aktion, auch wenn im selben
// Browser eine Admin-Sitzung besteht). Ohne Token zählt die Admin-Sitzung.
function caller(PDO $pdo, bool $erlaubeCaptain = true): array {
    if ($erlaubeCaptain && bearer_token() !== '') {
        return ['admin' => false, 'captain' => captain_auth($pdo)];
    }
    session_start_secure();
    if (!empty($_SESSION['admin'])) {
        return ['admin' => true, 'captain' => null];
    }
    fail('Nicht angemeldet', 401);
    return [];
}

switch ($r) {

    // Gesamter Datenstand der App. Lesen öffentlich, Schreiben nur Admin.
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

    // Spiele: Admin liest und übernimmt den Spielplan
    case 'matches':
        require_admin();
        if ($m === 'GET') {
            $rows = $pdo->query("SELECT * FROM matches ORDER BY group_id, id")->fetchAll();
            json_out(['matches' => array_map('match_public', $rows)]);
        }
        if ($m === 'PUT') {
            $body = body_json();
            if (!isset($body['matches']) || !is_array($body['matches'])) {
                fail('Ungültige Spielliste');
            }
            $n = matches_sync($pdo, $body['matches']);
            audit($pdo, 'admin', 'spielplan_uebernommen', '', (string)$n);
            json_out(['ok' => true, 'anzahl' => $n]);
        }
        fail('Methode nicht erlaubt', 405);

    // Captain-Zugänge: Admin erzeugt, zeigt und sperrt sie
    case 'captains':
        require_admin();
        if ($m === 'GET') {
            $rows = $pdo->query("SELECT id, team_id, name, active, created FROM captains ORDER BY team_id, created")->fetchAll();
            json_out(['captains' => $rows]);
        }
        if ($m === 'POST') {
            $body = body_json();
            $team = trim((string)($body['team_id'] ?? ''));
            if ($team === '') {
                fail('Team fehlt');
            }
            $token = captain_create($pdo, $team, trim((string)($body['name'] ?? '')));
            audit($pdo, 'admin', 'captain_angelegt', $team);
            // Der Klartext-Token wird nur hier einmal ausgegeben
            json_out(['ok' => true, 'token' => $token]);
        }
        fail('Methode nicht erlaubt', 405);

    case 'captain_delete':
        require_admin();
        if ($m !== 'POST') {
            fail('Methode nicht erlaubt', 405);
        }
        $body = body_json();
        $pdo->prepare("DELETE FROM captains WHERE id = ?")->execute([(string)($body['id'] ?? '')]);
        audit($pdo, 'admin', 'captain_geloescht', (string)($body['id'] ?? ''));
        json_out(['ok' => true]);

    // Captain: eigene Daten und eigene Spiele
    case 'captain_me':
        $c = captain_auth($pdo);
        json_out(['team_id' => $c['team_id'], 'name' => $c['name']]);

    case 'captain_matches':
        if ($m !== 'GET') {
            fail('Methode nicht erlaubt', 405);
        }
        $c = captain_auth($pdo);
        json_out(['matches' => captain_matches($pdo, $c)]);

    // Ergebnis eintragen (Heim-Captain) oder korrigieren (Admin)
    case 'match_scores':
        if ($m !== 'PUT') {
            fail('Methode nicht erlaubt', 405);
        }
        $who = caller($pdo);
        match_save_scores($pdo, (string)($_GET['id'] ?? ''), body_json(), $who['captain'], $who['admin']);
        json_out(['ok' => true]);

    // Einladungslink: Status (GET) und neuen Link erzeugen (POST), nur Admin
    case 'einladung':
        require_admin();
        if ($m === 'GET') {
            json_out(einladung_status($pdo));
        }
        if ($m === 'POST') {
            json_out(['token' => einladung_neu($pdo)]);
        }
        fail('Methode nicht erlaubt', 405);

    // Öffentlich: Team mit zwei Spielern anmelden (Token aus dem Einladungslink)
    case 'anmeldung':
        if ($m !== 'POST') {
            fail('Methode nicht erlaubt', 405);
        }
        anmeldung_speichern($pdo, body_json());
        json_out(['ok' => true]);

    // Admin: Anmeldungen ansehen und freigeben / ablehnen
    case 'anmeldungen':
        require_admin();
        if ($m !== 'GET') {
            fail('Methode nicht erlaubt', 405);
        }
        json_out(['anmeldungen' => anmeldungen_liste($pdo)]);

    case 'anmeldung_status':
        require_admin();
        if ($m !== 'POST') {
            fail('Methode nicht erlaubt', 405);
        }
        $b = body_json();
        anmeldung_status_setzen($pdo, (string)($_GET['id'] ?? ''), (string)($b['status'] ?? ''));
        json_out(['ok' => true]);

    // Termin, Tee-Time und Spielort (Heim-Captain, solange nicht bestätigt; Admin immer)
    case 'match_termin':
        if ($m !== 'PUT') {
            fail('Methode nicht erlaubt', 405);
        }
        $who = caller($pdo);
        match_termin_set($pdo, (string)($_GET['id'] ?? ''), body_json(), $who['captain'], $who['admin']);
        json_out(['ok' => true]);

    // Ergebnis bestätigen (Gegner-Captain) oder nach 48 Stunden (Admin)
    case 'match_confirm':
        if ($m !== 'POST') {
            fail('Methode nicht erlaubt', 405);
        }
        $who = caller($pdo);
        match_confirm($pdo, (string)($_GET['id'] ?? ''), $who['captain'], $who['admin']);
        json_out(['ok' => true]);

    // Live-Ansicht: öffentlich, nur Lesen. Nur eingetragene oder bestätigte Spiele.
    // match_public() enthält keine Captain-Daten und keine Tokens.
    case 'live':
        if ($m !== 'GET') {
            fail('Methode nicht erlaubt', 405);
        }
        $rows = $pdo->query("SELECT * FROM matches WHERE status IN ('eingetragen', 'bestaetigt') ORDER BY group_id, id")->fetchAll();
        json_out(['matches' => array_map('match_public', $rows), 'stand' => time()]);

    default:
        fail('Unbekannte Anfrage', 404);
}
