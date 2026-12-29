"""Exportiert die Golfplätze aus FOREMAT in eine JSON-Datei für die Golf Absolute Matchplay App.

Aufruf (PowerShell, im Projektordner):
    python export_foremat.py
    python export_foremat.py "J:\\APPS\\FOREMAT\\data\\foremat-php.db"

Die FOREMAT-Datenbank wird nur kopiert und gelesen, nie verändert.
Ergebnis: anlagen-export.json im selben Ordner wie dieses Skript.
"""
import datetime
import json
import os
import shutil
import sqlite3
import sys
import tempfile

HERE = os.path.dirname(os.path.abspath(__file__))
SRC = sys.argv[1] if len(sys.argv) > 1 else r"J:\APPS\FOREMAT\data\foremat-php.db"
OUT = os.path.join(HERE, "anlagen-export.json")


def main():
    if not os.path.exists(SRC):
        sys.exit(f"Datenbank nicht gefunden: {SRC}")
    tmp = os.path.join(tempfile.gettempdir(), "foremat_export_copy.db")
    shutil.copyfile(SRC, tmp)
    con = sqlite3.connect(tmp)
    courses = []
    for cid, raw in con.execute("select id, json from foremat_courses"):
        c = json.loads(raw)
        name = c.get("name") or cid
        # Beispielplatz von FOREMAT nicht übernehmen
        if cid == "demo" or "erfundene" in name.lower():
            continue
        holes = c.get("holes") or []
        tees = []
        for t in c.get("tees") or []:
            tees.append({
                "name": t.get("name", ""),
                "gender": t.get("gender", ""),
                "cr": t.get("cr"),
                "slope": t.get("slope"),
                "par": t.get("par"),
            })
        courses.append({
            "forematId": cid,
            "name": name,
            "holes": len(holes),
            "par": sum(h.get("par", 0) for h in holes),
            "si": [h.get("si") for h in holes],
            "tees": tees,
        })
    con.close()
    try:
        os.remove(tmp)
    except OSError:
        pass
    data = {"exportedAt": datetime.datetime.now().isoformat(timespec="seconds"), "source": "FOREMAT", "courses": courses}
    with open(OUT, "w", encoding="utf-8") as fh:
        json.dump(data, fh, ensure_ascii=False, indent=2)
    print(f"{len(courses)} Plätze exportiert nach: {OUT}")
    for c in courses:
        print(f"  - {c['name']} ({c['holes']} Loch, {len(c['tees'])} Abschläge)")


if __name__ == "__main__":
    main()
