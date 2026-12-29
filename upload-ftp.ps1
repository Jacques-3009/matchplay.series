# Lädt die sieben Web-Dateien aus dem Ordner "upload" per FTPS auf den All-Inkl-Webspace.
# Aufruf:  .\upload-ftp.ps1            (Zielordner "html")
#          .\upload-ftp.ps1 -Zielordner "absolute-matchplay.de"
# Das Passwort wird abgefragt und nicht gespeichert.

param(
    [string]$Server = "w022ad76.kasserver.com",
    [string]$User = "w022ad76",
    [string]$Zielordner = "absolute-matchplay.de"
)

$ErrorActionPreference = "Stop"
$quelle = Join-Path $PSScriptRoot "upload"
$dateien = @(
    "index.html",
    "manifest.webmanifest",
    "sw.js",
    "matchplay-icon-192.png",
    "matchplay-icon-512.png",
    "matchplay-apple-touch-icon.png",
    "plz-de.json",
    "finale-marrakesch.jpg"
)

# Pruefen, ob alle Dateien da sind, bevor etwas hochgeladen wird
foreach ($d in $dateien) {
    if (-not (Test-Path (Join-Path $quelle $d))) { throw "Datei fehlt: $d" }
}

$sec = Read-Host "FTP-Passwort fuer $User" -AsSecureString
$bstr = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($sec)
$pw = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($bstr)
[Runtime.InteropServices.Marshal]::ZeroFreeBSTR($bstr)

try {
    foreach ($d in $dateien) {
        $pfad = Join-Path $quelle $d
        $url = "ftp://$Server/$Zielordner/$d"
        Write-Host "Lade hoch: $d"
        & curl.exe --ssl-reqd --ftp-create-dirs --user "${User}:$pw" -T "$pfad" $url
        if ($LASTEXITCODE -ne 0) { throw "Upload fehlgeschlagen: $d (curl-Code $LASTEXITCODE)" }
    }
    Write-Host "Fertig. Jetzt https://absolute-matchplay.de im Browser pruefen."
}
finally {
    $pw = $null
}
