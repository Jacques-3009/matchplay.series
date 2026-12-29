-- Einmalig in phpMyAdmin (Datenbank d0498611) ausführen: Termin-Felder für Spiele.
-- Bestehende Spiele bekommen leere Werte; der Termin wird beim nächsten Speichern aus dem Spielplan übernommen.
ALTER TABLE matches
  ADD COLUMN termin_datum VARCHAR(10) NOT NULL DEFAULT '',
  ADD COLUMN termin_zeit VARCHAR(5) NOT NULL DEFAULT '';
