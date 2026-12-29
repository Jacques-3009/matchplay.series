-- Einladungslink und Team-Anmeldung. Einmal in phpMyAdmin ausführen (Datenbank d0498611).
CREATE TABLE IF NOT EXISTS einladung (
    id INT PRIMARY KEY,
    token_hash CHAR(64) NOT NULL,
    created INT NOT NULL
);

CREATE TABLE IF NOT EXISTS anmeldungen (
    id VARCHAR(40) PRIMARY KEY,
    created INT NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'offen',
    team_name VARCHAR(100) NOT NULL DEFAULT '',
    payload LONGTEXT NOT NULL
);
