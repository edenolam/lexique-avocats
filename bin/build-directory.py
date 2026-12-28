"""Build an isolated CNB snapshot. Only office addresses go to IGN."""
import csv
import datetime
import io
import pathlib
import re
import sqlite3
import subprocess
import sys
import unicodedata


def normalize(value):
    text = unicodedata.normalize("NFKD", value.upper().replace("Œ", "OE").replace("Æ", "AE"))
    return " ".join(re.sub("[^A-Z0-9]+", " ", text.encode("ascii", "ignore").decode()).split())


def geocode(addresses):
    result = {}
    for start in range(0, len(addresses), 2000):
        batch = addresses[start:start+2000]
        stream = io.StringIO()
        writer = csv.writer(stream)
        writer.writerow(["id", "adresse"])
        for i, (street, postcode, city) in enumerate(batch):
            writer.writerow([i, " ".join((street, postcode, city))])
        raw = subprocess.check_output([
            "curl", "-fsS", "--max-time", "150", "--retry", "3",
            "-F", "data=@-;filename=addresses.csv", "-F", "columns=adresse",
            "-F", "encoding=utf-8", "https://data.geopf.fr/geocodage/search/csv"
        ], input=stream.getvalue().encode())
        rows = list(csv.DictReader(io.StringIO(raw.decode("utf-8-sig"))))
        if sorted(int(r["id"]) for r in rows) != list(range(len(batch))):
            raise ValueError("Réponse IGN incomplète")
        for r in rows:
            address = batch[int(r["id"])]
            if (r["result_type"] == "housenumber" and r["result_postcode"] == address[1]
                    and float(r["result_score"] or 0) >= 0.75):
                lat, lon = float(r["latitude"]), float(r["longitude"])
                if -90 <= lat <= 90 and -180 <= lon <= 180:
                    result[address] = (lat, lon)
        print(start + len(batch), "adresses traitées,", len(result), "retenues", flush=True)
    return result


def build(source, date, output):
    datetime.datetime.strptime(date, "%Y-%m-%d")
    records = []
    skipped = 0
    with open(source, encoding="cp1252", errors="replace", newline="") as stream:
        reader = csv.reader(stream, delimiter=";")
        header = next(reader)
        if header[:3] + [header[5]] + header[7:14] != [
            "NomBarreau", "avNom", "avPrenom", "cbAdresse1", "cbCp", "cbVille",
            "spLibelle1", "spLibelle2", "spLibelle3", "acDateSerment", "avLang"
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
            key = normalize(city).split(" CEDEX")[0]
            address = (normalize(row[5]), postal, key)
            try:
                oath = datetime.datetime.strptime(row[12].strip(), "%Y%m%d").date().isoformat()
            except ValueError:
                oath = None
            languages = ", ".join(dict.fromkeys(v.strip() for v in row[13].split(",") if v.strip()))
            records.append((address, (bar, last, first, postal, city, key,
                            "|".join(filter(None, specialties)), date, normalize(first + " " + last),
                            row[5].strip(), oath, languages)))
    addresses = sorted({a for a, _ in records if all(a) and re.fullmatch("[0-9]{5}", a[1])})
    coords = geocode(addresses)
    pathlib.Path(output).touch(mode=0o600, exist_ok=False)
    db = sqlite3.connect(str(output))
    db.execute("""CREATE TABLE directory (
        bar_name TEXT, last_name TEXT, first_name TEXT, postal_code TEXT,
        city TEXT, city_key TEXT, specialties TEXT, snapshot TEXT, name_key TEXT,
        street TEXT, oath_date TEXT, languages TEXT, latitude REAL, longitude REAL)""")
    db.executemany("INSERT INTO directory VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
                   (data + coords.get(address, (None, None)) for address, data in records))
    db.execute("CREATE INDEX names ON directory(last_name,first_name)")
    db.execute("CREATE INDEX cities ON directory(city_key,last_name,first_name)")
    db.execute("CREATE INDEX geo ON directory(latitude,longitude)")
    db.commit()
    print("Entrées, barreaux, géocodées :", db.execute(
        "SELECT count(*), count(DISTINCT bar_name), count(latitude) FROM directory").fetchone(),
          "Exclues :", skipped)
    db.close()


if __name__ == "__main__":
    build(*sys.argv[1:])
