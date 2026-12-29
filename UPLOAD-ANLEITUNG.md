# Upload-Anleitung: Golf Absolute Matchplay Series 2027

Ziel: Die App läuft unter **https://absolute-matchplay.de** und lässt sich auf den Homescreen legen.

## 1. Diese Dateien hochladen

Aus dem Ordner `J:\APPS\Golf Absolute Matchplay Series 2027\`:

| Datei | Zweck |
|---|---|
| `index.html` | die App |
| `manifest.webmanifest` | Name, Farben, Icons für den Homescreen |
| `sw.js` | Offline-Betrieb |
| `matchplay-icon-192.png`, `matchplay-icon-512.png`, `matchplay-apple-touch-icon.png` | App-Symbole (Matchplay-Icon) |
| `plz-de.json` | PLZ-Koordinaten für die Entfernungsregel |
| `finale-marrakesch.jpg` | Titelbild im Reiter „Finale 2027“ |

**Nicht hochladen:** `export_foremat.py`, `anlagen-export.json`, diese Anleitung. Sie sind nur für den Betrieb am eigenen Rechner.

## 2. Webspace und Domain beim Hoster einrichten

1. Beim Hoster (All-Inkl oder Strato) einloggen.
2. Die Domain **absolute-matchplay.de** dem Webspace zuordnen. Die Domain ist bereits bestellt.
3. Im Kundenmenü ein **SSL-Zertifikat** für die Domain aktivieren (meist „Let’s Encrypt“ oder „kostenloses SSL“). Die App braucht https, sonst lässt sie sich nicht auf den Homescreen legen.
4. Warten, bis die Domain erreichbar ist (oft wenige Minuten, bei neuen Domains bis zu 24 Stunden).

## 3. Dateien übertragen

Am einfachsten über den **Dateimanager** im Kundenmenü des Hosters, alternativ per **SFTP** (z. B. mit FileZilla).

1. Zielordner: das Hauptverzeichnis der Domain (meist `html`, `htdocs` oder `public_html`). Dort liegt dann `index.html` direkt.
2. Alle sieben Dateien aus Abschnitt 1 hochladen.
3. Prüfen, ob die Dateinamen exakt stimmen (Kleinschreibung beachten).

## 4. Prüfen

1. Im Browser **https://absolute-matchplay.de** öffnen. Die App muss erscheinen, mit Schloss-Symbol in der Adressleiste.
2. Auf dem Handy den Link öffnen.
3. Homescreen anlegen:
   - **iPhone:** Safari öffnen, Teilen-Symbol, „Zum Home-Bildschirm“.
   - **Android:** Chrome öffnen, Menü, „App installieren“ oder „Zum Startbildschirm hinzufügen“.
4. Die App vom Homescreen starten. Sie muss ohne Browserleiste laufen.

## 5. Daten vom lokalen Test übernehmen

Die Daten liegen im Browser, und jede Adresse hat ihren eigenen Speicher. Die lokal eingetragenen Teams und Ergebnisse kommen deshalb **nicht automatisch** auf den Server.

1. Lokal: Reiter **Sicherung**, „Exportieren (JSON)“.
2. Auf der Live-Adresse: Reiter **Sicherung**, die Datei importieren.

## 6. Bekannte Einschränkungen

- **PLZ-Tabelle:** Die Datei `plz-de.json` wird noch nicht automatisch geladen. Unter „Teams & Gruppen“ muss sie bei jedem Öffnen der App erneut hochgeladen werden.
- **Fotos und Daten im Browser:** Scorekarten-Fotos und alle Eingaben liegen im Browser des jeweiligen Geräts. Ein gemeinsamer Datenbestand für alle Teilnehmer braucht eine Serverdatenbank. Das ist noch nicht gebaut.
- **E-Mails:** Automatische Mails nach der Anmeldung sind noch nicht eingerichtet, siehe Absprache.

## 7. Nach dem Upload

- Die App bei jeder Änderung neu hochladen. Dann erkennt der Browser die Änderung beim nächsten Öffnen.
- Vor jedem Update eine Sicherung exportieren.
