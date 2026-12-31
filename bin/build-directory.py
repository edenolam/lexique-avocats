"""Build an isolated CNB snapshot. Only office addresses go to IGN."""
import csv
import os
import shutil
import tempfile
import datetime
import hashlib
import io
import itertools
import pathlib
import re
import sqlite3
import subprocess
import sys
import unicodedata


def normalize(value):
    text = unicodedata.normalize("NFKD", value.upper().replace("Œ", "OE").replace("Æ", "AE"))
    return " ".join(re.sub("[^A-Z0-9]+", " ", text.encode("ascii", "ignore").decode()).split())


def cabinet_siren(value):
    """Preserve leading zeroes and extract the SIREN from a valid SIRET."""
    digits = "".join(value.split())
    if not re.fullmatch(r"[0-9]{9}(?:[0-9]{5})?", digits) or digits[:9] == "000000000":
        return None

    def valid(number):
        total = 0
        for position, digit in enumerate(reversed(number)):
            amount = int(digit) * (2 if position % 2 else 1)
            total += amount - 9 if amount > 9 else amount
        return total % 10 == 0

    return digits[:9] if valid(digits[:9]) and valid(digits) else None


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


def index_profiles(db, previous=None):
    """Keep IDs across reordered exports. Only reconcile moves for unambiguous groups."""
    columns = "bar_name,last_name,first_name,coalesce(oath_date,''),street,postal_code"
    if previous:
        db.execute("ATTACH DATABASE ? AS prior", (str(previous),))
    db.execute("ALTER TABLE directory ADD COLUMN public_id TEXT")
    db.execute("CREATE UNIQUE INDEX public_ids ON directory(public_id)")
    db.execute("CREATE INDEX identities ON directory(" + columns + ")")
    # Read in identity order to limit memory use on shared hosting.
    cursor = db.execute("SELECT rowid," + columns + " FROM directory ORDER BY " + columns)
    for identity, rows in itertools.groupby(cursor, lambda row: row[1:5]):
        group = list(rows)
        old = {}
        if previous:
            sql = ("SELECT street,postal_code,public_id FROM prior.directory WHERE "
                   "bar_name=? AND last_name=? AND first_name=? AND coalesce(oath_date,'')=?")
            old = {(street, postal): token for street, postal, token in db.execute(sql, identity)}
        for row in group:
            token = old.get(row[5:])
            if not token and len(group) == len(old) == 1:
                token = next(iter(old.values()))
            if not token:
                values = row[1:] if len(group) > 1 or old else identity
                token = hashlib.sha256(repr(values).encode()).hexdigest()[:16]
            db.execute("UPDATE directory SET public_id=? WHERE rowid=?", (token, row[0]))


def opposition_key(bar, last, first, oath):
    # A change of office should not republish a profile.
    identity = (normalize(last), normalize(first), oath or normalize(bar))
    return hashlib.sha256(repr(identity).encode()).hexdigest()


def exclusions(directory):
    path = directory / "oppositions.sqlite"
    if not path.exists():
        return set()
    db = sqlite3.connect(path.resolve().as_uri() + "?mode=ro", uri=True)
    try:
        return {row[0] for row in db.execute("SELECT fingerprint FROM exclusions")}
    finally:
        db.close()


def withdraw(directory, token):
    if not re.fullmatch(r"[a-f0-9]{16}", token):
        raise ValueError("Identifiant CNB invalide")
    live = directory / "cnb.sqlite"
    with tempfile.TemporaryDirectory(dir=str(directory)) as folder:
        candidate = pathlib.Path(folder) / "cnb.sqlite"
        shutil.copyfile(str(live), str(candidate))
        db = sqlite3.connect(str(candidate))
        try:
            db.create_function("identity_key", 4, opposition_key)
            expr = "identity_key(bar_name,last_name,first_name,oath_date)"
            row = db.execute("SELECT " + expr + " FROM directory WHERE public_id=?", (token,)).fetchone()
            if not row:
                raise ValueError("Fiche absente")
            if db.execute("SELECT count(*) FROM directory WHERE " + expr + "=?", row).fetchone()[0] != 1:
                raise ValueError("Identité ambiguë, contrôle manuel requis")
            db.execute("PRAGMA secure_delete=ON")
            db.execute("DELETE FROM directory WHERE public_id=?", (token,))
            db.commit()
        finally:
            db.close()
        subprocess.check_call(["php", str(pathlib.Path(__file__).with_name("index-directory.php")), str(candidate)])
        candidate.chmod(0o400)
        registry = sqlite3.connect(str(directory / "oppositions.sqlite"))
        try:
            registry.execute("CREATE TABLE IF NOT EXISTS exclusions(fingerprint TEXT PRIMARY KEY)")
            registry.execute("INSERT OR IGNORE INTO exclusions VALUES(?)", row)
            registry.commit()
        finally:
            registry.close()
        os.replace(str(candidate), str(live))


def build(source, date, output, previous=None):
    datetime.datetime.strptime(date, "%Y-%m-%d")
    blocked = exclusions(pathlib.Path(previous or output).parent)
    excluded = set()
    records = []
    skipped = 0
    with open(source, encoding="cp1252", errors="replace", newline="") as stream:
        reader = csv.reader(stream, delimiter=";")
        header = next(reader)
        if header[:14] != [
            "NomBarreau", "avNom", "avPrenom", "cbRaisonSociale", "cbSiretSiren", "cbAdresse1", "cbAdresse2", "cbCp", "cbVille",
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
            if blocked:
                fingerprint = opposition_key(bar, last, first, oath)
                if fingerprint in blocked:
                    if fingerprint in excluded:
                        raise ValueError("Opposition ambiguë, contrôle manuel requis")
                    excluded.add(fingerprint)
                    continue
            languages = ", ".join(dict.fromkeys(v.strip() for v in row[13].split(",") if v.strip()))
            firm = row[3].strip()
            identifier = "".join(row[4].split())
            siren = cabinet_siren(identifier)
            siret = identifier if siren and len(identifier) == 14 else None
            records.append((address, (bar, last, first, postal, city, key,
                            "|".join(filter(None, specialties)), date, normalize(first + " " + last),
                            row[5].strip(), oath, languages,
                            None if "�" in firm else firm or None, siren, siret, row[6].strip())))
    addresses = sorted({a for a, _ in records if all(a) and re.fullmatch("[0-9]{5}", a[1])})
    coords = geocode(addresses)
    pathlib.Path(output).touch(mode=0o600, exist_ok=False)
    db = sqlite3.connect(str(output))
    db.execute("""CREATE TABLE directory (
        bar_name TEXT, last_name TEXT, first_name TEXT, postal_code TEXT,
        city TEXT, city_key TEXT, specialties TEXT, snapshot TEXT, name_key TEXT,
        street TEXT, oath_date TEXT, languages TEXT, firm_name TEXT, siren TEXT,
        siret TEXT, street_extra TEXT, latitude REAL, longitude REAL)""")
    db.executemany("INSERT INTO directory VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
                   (data + coords.get(address, (None, None)) for address, data in records))
    db.execute("CREATE INDEX firm_members ON directory(siren) WHERE siren IS NOT NULL")
    db.execute("CREATE INDEX names ON directory(last_name,first_name)")
    db.execute("CREATE INDEX cities ON directory(city_key,last_name,first_name)")
    db.execute("CREATE INDEX geo ON directory(latitude,longitude)")
    index_profiles(db, previous)
    db.commit()
    print("Entrées, barreaux, géocodées :", db.execute(
        "SELECT count(*), count(DISTINCT bar_name), count(latitude) FROM directory").fetchone(),
          "Exclues :", skipped)
    db.close()
    subprocess.check_call(["php", str(pathlib.Path(__file__).with_name("index-directory.php")), str(output)])


if __name__ == "__main__":
    if sys.argv[1] == "--withdraw":
        import fcntl
        os.umask(0o077)
        root = pathlib.Path(sys.argv[2]).resolve()
        with (root / ".deploy.lock").open("a") as lock:
            fcntl.flock(lock, fcntl.LOCK_EX)
            withdraw(root / "var/database", sys.argv[3])
    elif sys.argv[1] == "--index":
        # Run on a private copy of an existing snapshot.
        with sqlite3.connect(sys.argv[2]) as connection:
            connection.execute("BEGIN")
            index_profiles(connection)
    else:
        build(*sys.argv[1:])
