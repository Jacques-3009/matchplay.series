<?php
// Einmalige Ersteinrichtung: Tabellen anlegen und das Admin-Konto erstellen.
// Nach der Einrichtung diese Datei vom Server löschen.
// Aufruf: https://absolute-matchplay.de/backend/setup.php?token=<setup_token aus config.php>

require __DIR__ . '/lib/db.php';
require __DIR__ . '/lib/http.php';

$c = cfg();
$token = (string)($_GET['token'] ?? $_POST['token'] ?? '');
$cfgToken = (string)($c['setup_token'] ?? '');
if (strlen($cfgToken) < 24 || !hash_equals($cfgToken, $token)) {
    http_response_code(403);
    exit('Zugriff verweigert.');
}

$pdo = db();
ensure_schema($pdo);
$hasAdmin = (int)$pdo->query("SELECT COUNT(*) AS n FROM admin")->fetch()['n'] > 0;
$msg = '';

if (!$hasAdmin && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $pw = (string)($_POST['password'] ?? '');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $msg = 'E-Mail-Adresse ungültig.';
    } elseif (strlen($pw) < 12) {
        $msg = 'Passwort: mindestens 12 Zeichen.';
    } else {
        $pdo->prepare("INSERT INTO admin (id, email, password_hash) VALUES (1, ?, ?)")
            ->execute([$email, password_hash($pw, PASSWORD_DEFAULT)]);
        audit($pdo, 'system', 'admin_angelegt');
        $hasAdmin = true;
        $msg = 'Admin-Konto angelegt. Bitte setup.php jetzt vom Server löschen.';
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Ersteinrichtung</title>
</head>
<body style="font-family:sans-serif;max-width:520px;margin:40px auto;padding:0 16px">
<h1>Ersteinrichtung Matchplay-Datenbank</h1>
<p>Tabellen: angelegt.</p>
<?php if ($msg !== ''): ?>
  <p><b><?= htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') ?></b></p>
<?php endif; ?>
<?php if ($hasAdmin): ?>
  <p>Ein Admin-Konto ist bereits eingerichtet. Diese Seite ist jetzt nicht mehr nötig und sollte gelöscht werden.</p>
<?php else: ?>
  <form method="post" action="?token=<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
    <p><label>Admin-E-Mail<br><input type="email" name="email" required style="width:100%"></label></p>
    <p><label>Passwort (mindestens 12 Zeichen)<br><input type="password" name="password" minlength="12" required style="width:100%"></label></p>
    <p><button type="submit">Admin-Konto anlegen</button></p>
  </form>
<?php endif; ?>
</body>
</html>
