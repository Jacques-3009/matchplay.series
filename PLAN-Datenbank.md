# Plan: Gemeinsame Datenbank und Live-Scoring

Stand: 29.12.2026. Dieser Plan beschreibt den Zielzustand. Umgesetzt ist noch nichts.

## 1. Ziel

- Alle Geräte sehen denselben Stand (Desktop, Handy, Tablet).
- Nur berechtigte Personen ändern Daten.
- Jeder mit Link oder QR-Code kann das Live-Scoring verfolgen, ohne etwas ändern zu können.

## 2. Rollen

| Rolle | Zugang | Darf |
|---|---|---|
| **Admin** | E-Mail und Passwort (ein einziges Konto), kein PIN-Feld | Anlagen, Spieler, Teams, Gruppen, Auslosung, Regelwerk, Finale, Kalkulation bearbeiten. Captain-Links erzeugen und sperren. Ergebnisse bestätigen, wenn der Gegner-Captain nicht reagiert. |
| **Team Captain** | Persönlicher Link oder QR-Code (Token), ohne Passwort | Scores für **Heimspiele** seines Teams eintragen. Ergebnisse des **Gegners** bestätigen. |
| **Gast / Zuschauer** | Link oder QR-Code zur Live-Ansicht, ohne Anmeldung | Nur lesen. |

Der Token des Captains ist ein langer Zufallswert. Auf dem Server wird nur sein Hash gespeichert, nie der Klartext. Der Admin kann einen Token jederzeit neu erzeugen und damit den alten sperren.

## 3. Status eines Spiels

```
offen  ->  eingetragen  ->  bestätigt
             (Heim-Captain)   (Gegner-Captain oder Admin)
```

- **offen:** noch keine Scores.
- **eingetragen:** der Heim-Captain hat die Scores gespeichert. Das Ergebnis ist vorläufig.
- **bestätigt:** der Gegner-Captain hat bestätigt, oder der Admin hat es nach Rücksprache bestätigt. Erst jetzt zählt das Ergebnis in Tabelle und Finalqualifikation.
- Nach „eingetragen“ kann der Heim-Captain korrigieren, solange der Gegner nicht bestätigt hat. Nach „bestätigt“ ändert nur der Admin, und jede Änderung wird im Protokoll vermerkt.

## 4. Datenmodell (MySQL, All-Inkl)

Die Datenbank heißt `d0498611`, Host `localhost`. PHP-Version laut Kundenmenü 8.5.

**Tabelle `setup`** (eine Zeile mit JSON)
- Anlagen, Spieler, Teams, Gruppen, Einstellungen, Regelwerk-Daten.
- Schreibzugriff: nur Admin.
- Das ist die bisherige Datenstruktur der App. Sie bleibt größtenteils gleich, so dass der Umbau klein bleibt.

**Tabelle `matches`**
- `id`, `group_id`, `home_team`, `away_team`, `facility_id`
- `status` (offen, eingetragen, bestätigt)
- `scores` (JSON mit den Brutto-Scores je Loch)
- `entered_by`, `entered_at`, `confirmed_by`, `confirmed_at`
- Schreibzugriff nach Rolle: Heim-Captain für Scores, Gegner-Captain für Bestätigung, Admin für alles.

**Tabelle `captains`**
- `team_id`, `token_hash`, `name`, `active`, `created_at`

**Tabelle `admin`**
- `email`, `password_hash` (bcrypt über `password_hash()` in PHP)

**Tabelle `audit`**
- `zeit`, `rolle`, `aktion`, `match_id`, `detail`. Jede Änderung wird protokolliert.

**Scorekarten-Fotos** sind im ersten Umbau nicht vorgesehen. Das Live-Scoring kommt ohne sie aus. Falls Fotos später als Beleg fürs Archiv oder bei Streit gebraucht werden, kommen sie als eigene Funktion dazu: als Dateien in einem geschützten Ordner auf dem Webspace, ohne Größenlimit, mit einem Verweis in der Datenbank.

## 5. Schnittstelle (PHP, Datei `api.php`)

**Admin**
- `POST /api/admin/login`, `POST /api/admin/logout`
- `GET /api/setup`, `PUT /api/setup`
- `POST /api/admin/captain/{team}` erzeugt einen neuen Captain-Link
- `POST /api/admin/match/{id}/confirm` bestätigt bei Bedarf für den Gegner-Captain

**Captain**
- `GET /api/captain/matches` liefert die Spiele des Captains
- `PUT /api/captain/match/{id}/scores` speichert die Scores (nur Heim-Captain)
- `POST /api/captain/match/{id}/confirm` bestätigt (nur Gegner-Captain)

**Öffentlich**
- `GET /api/live` liefert Spiele, Status und Scores ohne Captain-Daten und ohne Tokens

Der Captain-Token wird im **Header** `Authorization: Bearer …` übertragen, nicht in der Adresse. So landet er nicht in Protokollen des Servers. Der QR-Code enthält den Link mit dem Token im Teil nach dem `#`. Dieser Teil wird nicht an den Server gesendet, die App liest ihn selbst aus.

## 6. Sicherheit

- Nur HTTPS. Das Zertifikat von Let's Encrypt ist beantragt.
- Die Datenbank-Zugangsdaten liegen in einer Konfigurationsdatei außerhalb des öffentlichen Webordners. Sie stehen nicht im Upload-Ordner und nicht im Projekt.
- Login-Versuche werden begrenzt, z. B. 5 Fehlversuche pro 15 Minuten.
- Tokens sind lang und zufällig, und sie lassen sich sperren.
- Das Datenbank-Passwort und das FTP-Passwort stehen im Chatverlauf. Beide sollten geändert werden, bevor das System live geht.
- Die App prüft nichts mehr im Browser. Alle Berechtigungen prüft der Server.

## 7. Live-Ansicht

- Eigene Seite, z. B. `absolute-matchplay.de/live.html`, ohne Anmeldung und ohne Bearbeitungsfunktion.
- Zeigt Spiele mit Status „eingetragen“ oder „bestätigt“, und den aktuellen Stand je Loch.
- QR-Code zeigt auf die Live-Seite. Den QR-Code erzeugt der Admin im Bereich Spielplan.

## 8. Umbau der App

1. Beim Start den Stand vom Server laden. Der Browser behält eine lokale Kopie, damit die App auch ohne Netz startet.
2. Beim Speichern die Daten an den Server senden. Schlägt das fehl, bleibt die Änderung als „wartet auf Senden“ lokal stehen und wird später übertragen.
3. Scoring-Ansicht für Captains: nur ihre Spiele, nur ihre Eingabe.
4. Admin-Ansicht: Login statt PIN.

Die Offline-Warteschlange ist wichtig, weil auf dem Platz oft kein Netz besteht.

## 9. Einführung in Schritten

1. **Datenbank und Schnittstelle:** Tabellen anlegen, Admin-Konto einrichten, Login und Setup-Endpunkte testen. Prüfung mit curl und dem Browser.
2. **Captain-Links und Scoring-Workflow:** Tokens erzeugen, eintragen, bestätigen. Test mit zwei Testteams.
3. **Live-Ansicht** mit QR-Code.
4. **App-Umbau:** Server-Anbindung, Offline-Warteschlange, Captain-Ansicht.
5. **Start-Stand:** Aktuellen Desktop-Stand einmal einspielen. Danach gibt es nur noch den Server als Hauptdatenquelle.
6. **Test am Platz:** mit zwei Handys durchspielen, inklusive Netzausfall.

## 10. Offene Punkte

- **Fotos:** entschieden. Keine Fotoabgabe im ersten Umbau. Bei Bedarf später als Zusatzfunktion (siehe Abschnitt 4).
- **Ergebnis ohne Bestätigung:** entschieden. Der Admin darf 48 Stunden nach dem Eintragen des Heim-Captains bestätigen. Der Eintrag wird im Protokoll vermerkt.
- **Mehrere Captains:** Ist ein Captain pro Team ausreichend, oder braucht es einen Vertreter mit eigenem Link?
- **Datenspeicherung im Browser:** Soll die Offline-Warteschlange nach dem erfolgreichen Senden gelöscht werden? Vorschlag: ja.

## 11. Nicht im Umfang

- Eine eigene Anmeldung für Spieler mit Passwort.
- Automatische E-Mails. Die sind laut UPLOAD-ANLEITUNG noch offen.
- Phase 1 (Club-KO) bleibt außerhalb der App.
