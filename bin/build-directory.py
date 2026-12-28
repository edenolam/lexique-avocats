"""Build a new, private SQLite snapshot from the original CNB CSV."""
import csv
import datetime
import pathlib
import sqlite3
import sys

source, date, output = sys.argv[1:]
datetime.date.fromisoformat(date)
pathlib.Path(output).touch(mode=0o600, exist_ok=False)
db = sqlite3.connect(output)
db.execute("""CREATE TABLE directory (
    bar_name TEXT, last_name TEXT, first_name TEXT, postal_code TEXT,
    city TEXT, city_key TEXT, specialties TEXT, snapshot TEXT)""")
skipped = 0
with open(source, encoding="cp1252", errors="replace", newline="") as stream:
    reader = csv.reader(stream, delimiter=";")
    header = next(reader)
    if header[:3] + header[7:12] != [
        "NomBarreau", "avNom", "avPrenom", "cbCp", "cbVille",
        "spLibelle1", "spLibelle2", "spLibelle3"
    ]:
        raise ValueError("Format CNB inconnu")
    for row in reader:
        if len(row) != 14:
            raise ValueError(f"Ligne invalide {reader.line_num}")
        fields = [v.strip() for v in row[:3] + row[7:12]]
        if not all(fields[:3]) or "�" in "".join(fields):
            skipped += 1
            continue
        bar, last, first, postal, city, *specialties = fields
        key = city.upper().replace("-", " ").split(" CEDEX")[0].strip()
        db.execute("INSERT INTO directory VALUES (?,?,?,?,?,?,?,?)", (
            bar, last, first, postal, city, key, "|".join(filter(None, specialties)), date
        ))
db.execute("CREATE INDEX names ON directory(last_name,first_name)")
db.execute("CREATE INDEX cities ON directory(city_key,last_name,first_name)")
db.commit()
print("Entrées, barreaux :", db.execute(
    "SELECT count(*), count(DISTINCT bar_name) FROM directory").fetchone(), "Exclues :", skipped)
db.close()
