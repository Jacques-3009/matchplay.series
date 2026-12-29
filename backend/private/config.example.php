<?php
// VORLAGE. Auf dem Server als private/config.php ablegen (ausserhalb des Webordners)
// und die Platzhalter eintragen. Diese Datei niemals mit echten Werten hochladen oder teilen.
return [
    // All-Inkl MySQL: Host localhost, Datenbank und Login wie im Kundenmenü
    'db_dsn'  => 'mysql:host=localhost;dbname=d0498611;charset=utf8mb4',
    'db_user' => 'd0498611',
    'db_pass' => 'DATENBANK_PASSWORT_HIER',

    // Langer Zufallswert (mindestens 24 Zeichen) für setup.php. Nach der Einrichtung setup.php löschen.
    'setup_token' => 'ZUFALLSWERT_MINDESTENS_24_ZEICHEN',
];
