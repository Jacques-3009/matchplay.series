<?php
// Einladungslink und Team-Anmeldung (öffentlich), Freigabe durch den Admin.
// Der Einladungs-Token wird nur als Hash gespeichert. Aufbewahrung siehe anmeldungen_aufraeumen().

// Einladung ohne Frist: ein aktiver Link, neuer Link ersetzt den alten
function einladung_status(PDO $pdo): array {
    $r = $pdo->query("SELECT created FROM einladung WHERE id = 1")->fetch();
    return ['aktiv' => (bool)$r, 'erstellt' => $r ? (int)$r['created'] : 0];
}

function einladung_neu(PDO $pdo): string {
    $token = bin2hex(random_bytes(32));
    $pdo->prepare("DELETE FROM einladung WHERE id = 1")->execute();
    $pdo->prepare("INSERT INTO einladung (id, token_hash, created) VALUES (1, ?, ?)")
        ->execute([hash('sha256', $token), time()]);
    audit($pdo, 'admin', 'einladung_erzeugt', '', '');
    return $token;
}

// Prüft den Token aus der Anmeldeseite
function einladung_pruefen(PDO $pdo, string $token): void {
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        fail('Einladung ungültig', 404);
    }
    $r = $pdo->query("SELECT token_hash FROM einladung WHERE id = 1")->fetch();
    if (!$r || !hash_equals($r['token_hash'], hash('sha256', $token))) {
        fail('Einladung ungültig oder nicht mehr aktiv', 404);
    }
}

// Ein Spieler der Anmeldung: alle Pflichtangaben prüfen
function anmeldung_spieler(array $p, int $nr): array {
    $n = function (string $key, int $max) use ($p, $nr): string {
        $v = trim((string)($p[$key] ?? ''));
        if ($v === '' || strlen($v) > $max) {
            fail("Spieler $nr: Angabe „$key“ fehlt oder ist zu lang");
        }
        return $v;
    };
    $hcp = $p['hcp'] ?? null;
    if (!is_numeric($hcp) || (float)$hcp < -10 || (float)$hcp > 54) {
        fail("Spieler $nr: HCP-Index ist ungültig");
    }
    $plz = trim((string)($p['plz'] ?? ''));
    if (!preg_match('/^\d{5}$/', $plz)) {
        fail("Spieler $nr: PLZ muss fünfstellig sein");
    }
    $email = trim((string)($p['email'] ?? ''));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        fail("Spieler $nr: E-Mail-Adresse ist ungültig");
    }
    $handy = trim((string)($p['handy'] ?? ''));
    if (!preg_match('/^\+?[0-9 \/\-()]{6,25}$/', $handy)) {
        fail("Spieler $nr: Handynummer ist ungültig");
    }
    $tee = (string)($p['tee'] ?? '');
    if (!in_array($tee, ['gelb', 'rot'], true)) {
        fail("Spieler $nr: Abschlag gelb oder rot wählen");
    }
    return [
        'nachname' => $n('nachname', 60),
        'vorname' => $n('vorname', 60),
        'hcp' => (float)$hcp,
        'anlage' => $n('anlage', 40),
        'plz' => $plz,
        'email' => $email,
        'handy' => $handy,
        'tee' => $tee,
    ];
}

// Öffentliche Anmeldung eines Teams mit zwei Spielern
function anmeldung_speichern(PDO $pdo, array $body): void {
    einladung_pruefen($pdo, (string)($body['token'] ?? ''));
    if (empty($body['einwilligung'])) {
        fail('Bitte der Verarbeitung der Angaben zustimmen');
    }
    $spieler = $body['spieler'] ?? null;
    if (!is_array($spieler) || count($spieler) !== 2) {
        fail('Bitte genau zwei Spieler angeben');
    }
    $team = trim((string)($body['teamname'] ?? ''));
    if (strlen($team) > 100) {
        fail('Teamname ist zu lang');
    }
    $clean = [anmeldung_spieler($spieler[0], 1), anmeldung_spieler($spieler[1], 2)];
    $payload = ['teamname' => $team, 'spieler' => $clean, 'einwilligung_zeit' => time()];
    $pdo->prepare("INSERT INTO anmeldungen (id, created, status, team_name, payload) VALUES (?, ?, 'offen', ?, ?)")
        ->execute([new_id(), time(), substr($team, 0, 100), json_encode($payload, JSON_UNESCAPED_UNICODE)]);
    audit($pdo, 'anmeldung', 'anmeldung_eingegangen', '', '');
}

// Aufbewahrung:
// - Abgelehnte Anmeldungen werden 90 Tage nach Eingang gelöscht.
// - Offene und freigegebene Anmeldungen bleiben bis zur Entscheidung des Organisators erhalten.
//   Spätestens 90 Tage nach Ende der Gruppenphase (05.09.2027) werden sie gelöscht.
// - Übernommene Anmeldungen verlieren 90 Tage nach Eingang E-Mail und Handy; Name und HCP bleiben als Teamdaten.
function anmeldungen_aufraeumen(PDO $pdo): void {
    $grenze = time() - 90 * 86400;
    $pdo->prepare("DELETE FROM anmeldungen WHERE created < ? AND status = 'abgelehnt'")
        ->execute([$grenze]);
    $endeSerie = strtotime('2027-09-05') + 90 * 86400;
    if (time() >= $endeSerie) {
        $pdo->exec("DELETE FROM anmeldungen WHERE status IN ('offen', 'freigegeben')");
    }
    $st = $pdo->prepare("SELECT id, payload FROM anmeldungen WHERE created < ? AND status = 'uebernommen'");
    $st->execute([$grenze]);
    foreach ($st->fetchAll() as $r) {
        $p = json_decode((string)$r['payload'], true) ?: [];
        if (!isset($p['spieler']) || !is_array($p['spieler'])) {
            continue;
        }
        $geaendert = false;
        foreach ($p['spieler'] as $i => $s) {
            if (array_key_exists('email', $s) || array_key_exists('handy', $s)) {
                unset($p['spieler'][$i]['email'], $p['spieler'][$i]['handy']);
                $geaendert = true;
            }
        }
        if ($geaendert) {
            $pdo->prepare("UPDATE anmeldungen SET payload = ? WHERE id = ?")
                ->execute([json_encode($p, JSON_UNESCAPED_UNICODE), $r['id']]);
        }
    }
}

// Alle Anmeldungen für den Admin
function anmeldungen_liste(PDO $pdo): array {
    anmeldungen_aufraeumen($pdo);
    $out = [];
    foreach ($pdo->query("SELECT * FROM anmeldungen ORDER BY created DESC")->fetchAll() as $r) {
        $p = json_decode((string)$r['payload'], true) ?: [];
        $out[] = [
            'id' => $r['id'],
            'created' => (int)$r['created'],
            'status' => $r['status'],
            'team_name' => $r['team_name'],
            'spieler' => $p['spieler'] ?? [],
        ];
    }
    return $out;
}

// Status einer Anmeldung setzen (offen, freigegeben, abgelehnt, uebernommen)
function anmeldung_status_setzen(PDO $pdo, string $id, string $status): void {
    if (!in_array($status, ['offen', 'freigegeben', 'abgelehnt', 'uebernommen'], true)) {
        fail('Unbekannter Status');
    }
    $st = $pdo->prepare("UPDATE anmeldungen SET status = ? WHERE id = ?");
    $st->execute([$status, $id]);
    if ($st->rowCount() === 0) {
        fail('Anmeldung nicht gefunden', 404);
    }
    audit($pdo, 'admin', 'anmeldung_' . $status, $id, '');
}
