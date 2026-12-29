<?php
// Spiele, Captain-Zugänge und Ergebnisbestätigung (Schritt 2).

const BESTAETIGUNG_NACH_SEKUNDEN = 172800; // 48 Stunden

// Captain-Token aus dem Header lesen (Authorization: Bearer … oder X-Captain-Token)
function bearer_token(): string {
    $h = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if (preg_match('/^Bearer\s+([A-Za-z0-9]{64})$/', $h, $m)) {
        return $m[1];
    }
    $x = $_SERVER['HTTP_X_CAPTAIN_TOKEN'] ?? '';
    return preg_match('/^[A-Za-z0-9]{64}$/', $x) ? $x : '';
}

// Gibt den aktiven Captain zurück oder beendet die Anfrage mit 401
function captain_auth(PDO $pdo): array {
    $t = bearer_token();
    if ($t === '') {
        fail('Kein Captain-Zugang', 401);
    }
    $st = $pdo->prepare("SELECT id, team_id, name, active FROM captains WHERE token_hash = ?");
    $st->execute([hash('sha256', $t)]);
    $c = $st->fetch();
    if (!$c || (int)$c['active'] !== 1) {
        fail('Captain-Zugang ungültig oder gesperrt', 401);
    }
    return $c;
}

// Scores prüfen: 18 Löcher (36 mit Stechen), je bis zu 4 Brutto-Schläge (1–20) oder null
function clean_scores($raw): array {
    if (!is_array($raw) || !in_array(count($raw), [18, 36], true)) {
        fail('Scores: 18 Löcher (36 mit Stechen) erwartet');
    }
    $out = [];
    foreach ($raw as $h => $hole) {
        if (!is_array($hole) || count($hole) > 4) {
            fail('Scores: ungültige Lochdaten (Loch ' . ($h + 1) . ')');
        }
        $row = [];
        foreach ($hole as $v) {
            if ($v === null || $v === '') {
                $row[] = null;
                continue;
            }
            $n = filter_var($v, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 20]]);
            if ($n === false) {
                fail('Scores: Schlagzahl muss zwischen 1 und 20 liegen (Loch ' . ($h + 1) . ')');
            }
            $row[] = $n;
        }
        $out[] = $row;
    }
    return $out;
}

function match_row(PDO $pdo, string $id): array {
    $st = $pdo->prepare("SELECT * FROM matches WHERE id = ?");
    $st->execute([$id]);
    $m = $st->fetch();
    if (!$m) {
        fail('Spiel nicht gefunden', 404);
    }
    return $m;
}

function match_public(array $m): array {
    // Termin: bestätigt, sobald Datum, Tee-Time und Spielort (Anlage) feststehen
    $termin_ok = ($m['termin_datum'] ?? '') !== '' && ($m['termin_zeit'] ?? '') !== '' && ($m['facility_id'] ?? '') !== '';
    return [
        'id' => $m['id'],
        'group_id' => $m['group_id'],
        'home_team' => $m['home_team'],
        'away_team' => $m['away_team'],
        'facility_id' => $m['facility_id'],
        'termin_datum' => $m['termin_datum'] ?? '',
        'termin_zeit' => $m['termin_zeit'] ?? '',
        'termin_status' => $termin_ok ? 'bestaetigt' : 'unbestaetigt',
        'status' => $m['status'],
        'scores' => $m['scores'] ? json_decode($m['scores'], true) : null,
        'entered_at' => (int)$m['entered_at'],
        'confirmed_at' => (int)$m['confirmed_at'],
    ];
}

// Neuer Captain-Zugang für ein Team. Gibt den Klartext-Token nur einmal zurück.
function captain_create(PDO $pdo, string $teamId, string $name): string {
    $token = bin2hex(random_bytes(32));
    $pdo->prepare("INSERT INTO captains (id, team_id, token_hash, name, active, created) VALUES (?, ?, ?, ?, 1, ?)")
        ->execute([new_id(), $teamId, hash('sha256', $token), substr($name, 0, 100), time()]);
    return $token;
}

// Spiele vom Admin übernehmen (aus dem Spielplan der App). Bestehende Ergebnisse bleiben erhalten.
function matches_sync(PDO $pdo, array $liste): int {
    $pdo->beginTransaction();
    $ids = [];
    foreach ($liste as $m) {
        $id = (string)($m['id'] ?? '');
        if ($id === '' || empty($m['home_team']) || empty($m['away_team'])) {
            $pdo->rollBack();
            fail('Spiel ohne ID oder Team');
        }
        $ids[] = $id;
        $exists = $pdo->prepare("SELECT status FROM matches WHERE id = ?");
        $exists->execute([$id]);
        $row = $exists->fetch();
        if ($row) {
            // Paarung nur ändern, solange noch nichts eingetragen ist
            // Anlage und Termin gehören dem Heim-Captain bzw. dem Admin auf dem Server und werden hier nicht überschrieben
            if ($row['status'] === 'offen') {
                $pdo->prepare("UPDATE matches SET group_id = ?, home_team = ?, away_team = ? WHERE id = ?")
                    ->execute([(string)($m['group_id'] ?? ''), (string)$m['home_team'], (string)$m['away_team'], $id]);
            }
        } else {
            $pdo->prepare("INSERT INTO matches (id, group_id, home_team, away_team, facility_id, status) VALUES (?, ?, ?, ?, ?, 'offen')")
                ->execute([$id, (string)($m['group_id'] ?? ''), (string)$m['home_team'], (string)$m['away_team'], (string)($m['facility_id'] ?? '')]);
        }
        // Neue Spiele: Termin aus dem Spielplan übernehmen. Bei bestehenden Spielen bleibt der Termin unverändert.
        if (!$row) {
            $fix = is_array($m['fixed'] ?? null) ? $m['fixed'] : [];
            $datum = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($fix['date'] ?? '')) ? (string)$fix['date'] : '';
            $zeit = preg_match('/^\d{2}:\d{2}$/', (string)($fix['time'] ?? '')) ? (string)$fix['time'] : '';
            $pdo->prepare("UPDATE matches SET termin_datum = ?, termin_zeit = ? WHERE id = ?")->execute([$datum, $zeit, $id]);
        }
    }
    // Offene Spiele, die im Spielplan nicht mehr vorkommen, entfernen
    $offen = $pdo->query("SELECT id FROM matches WHERE status = 'offen'")->fetchAll();
    foreach ($offen as $o) {
        if (!in_array($o['id'], $ids, true)) {
            $pdo->prepare("DELETE FROM matches WHERE id = ?")->execute([$o['id']]);
        }
    }
    $pdo->commit();
    return count($ids);
}

// Termin, Tee-Time und Spielort festlegen: Heim-Captain (solange das Ergebnis nicht bestätigt ist) oder Admin
function match_termin_set(PDO $pdo, string $id, array $body, ?array $captain, bool $admin): void {
    $m = match_row($pdo, $id);
    if (!$admin) {
        if ($m['status'] === 'bestaetigt') {
            fail('Das Ergebnis ist bestätigt, der Termin kann nur vom Admin geändert werden', 403);
        }
        if ($captain['team_id'] !== $m['home_team']) {
            fail('Den Termin legt der Captain des Heimteams fest', 403);
        }
    }
    // Der Admin darf Datum und Tee-Time leer lassen (Termin offen). Eine leere Anlage behält den bisherigen Wert.
    $datum = trim((string)($body['datum'] ?? ''));
    $zeit = trim((string)($body['zeit'] ?? ''));
    $fac = trim((string)($body['facility_id'] ?? ''));
    if (!$admin && ($datum === '' || $zeit === '')) {
        fail('Datum und Tee-Time werden vom Heim-Captain festgelegt');
    }
    if ($datum !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $datum)) {
        fail('Datum ist ungültig');
    }
    if ($zeit !== '' && !preg_match('/^\d{2}:\d{2}$/', $zeit)) {
        fail('Tee-Time ist ungültig');
    }
    if ($fac === '') {
        $fac = (string)$m['facility_id'];
    }
    if ($fac === '' || strlen($fac) > 40) {
        fail('Spielort fehlt');
    }
    $pdo->prepare("UPDATE matches SET termin_datum = ?, termin_zeit = ?, facility_id = ? WHERE id = ?")
        ->execute([$datum, $zeit, $fac, $id]);
    audit($pdo, $admin ? 'admin' : 'captain', 'termin_gesetzt', $id, $datum . ' ' . $zeit . ' ' . $fac);
}

// Captain speichert Scores für das Heimspiel. Admin darf jederzeit ändern (wird protokolliert).
function match_save_scores(PDO $pdo, string $id, array $body, ?array $captain, bool $admin): void {
    $m = match_row($pdo, $id);
    if ($m['status'] === 'bestaetigt' && !$admin) {
        fail('Dieses Ergebnis ist bestätigt und kann nur vom Admin geändert werden', 403);
    }
    if (!$admin) {
        if ($captain['team_id'] !== $m['home_team']) {
            fail('Nur der Captain des Heimteams trägt die Scores ein', 403);
        }
    }
    $scores = clean_scores($body['scores'] ?? null);
    $now = time();
    $by = $admin ? 'admin' : $captain['id'];
    $pdo->prepare("UPDATE matches SET scores = ?, status = 'eingetragen', entered_by = ?, entered_at = ?, confirmed_by = '', confirmed_at = 0 WHERE id = ?")
        ->execute([json_encode($scores), $by, $now, $id]);
    audit($pdo, $admin ? 'admin' : 'captain', 'scores_eingetragen', $id, $by);
}

// Gegner-Captain bestätigt. Admin darf erst 48 Stunden nach dem Eintragen bestätigen.
function match_confirm(PDO $pdo, string $id, ?array $captain, bool $admin): void {
    $m = match_row($pdo, $id);
    if ($m['status'] !== 'eingetragen') {
        fail('Nur eingetragene Ergebnisse können bestätigt werden', 409);
    }
    if ($admin) {
        if (time() - (int)$m['entered_at'] < BESTAETIGUNG_NACH_SEKUNDEN) {
            fail('Der Admin kann erst 48 Stunden nach dem Eintragen bestätigen', 403);
        }
        $by = 'admin-48h';
        audit($pdo, 'admin', 'bestaetigt_durch_admin', $id, 'nach 48 Stunden');
    } else {
        if ($captain['team_id'] !== $m['away_team']) {
            fail('Bestätigen kann nur der Captain des Gegners', 403);
        }
        if ($captain['id'] === $m['entered_by']) {
            fail('Das Ergebnis darf nicht von derselben Person bestätigt werden', 403);
        }
        $by = $captain['id'];
        audit($pdo, 'captain', 'bestaetigt', $id, $by);
    }
    $pdo->prepare("UPDATE matches SET status = 'bestaetigt', confirmed_by = ?, confirmed_at = ? WHERE id = ?")
        ->execute([$by, time(), $id]);
}

// Spiele eines Captains: eigene Heim- und Auswärtsspiele mit Rechten
function captain_matches(PDO $pdo, array $captain): array {
    $st = $pdo->prepare("SELECT * FROM matches WHERE home_team = ? OR away_team = ? ORDER BY group_id, id");
    $st->execute([$captain['team_id'], $captain['team_id']]);
    $out = [];
    foreach ($st->fetchAll() as $m) {
        $heim = $m['home_team'] === $captain['team_id'];
        $pub = match_public($m);
        $pub['rolle'] = $heim ? 'heim' : 'gast';
        $pub['darf_eintragen'] = $heim && $m['status'] !== 'bestaetigt';
        $pub['darf_bestaetigen'] = !$heim && $m['status'] === 'eingetragen' && $m['entered_by'] !== $captain['id'];
        $out[] = $pub;
    }
    return $out;
}
