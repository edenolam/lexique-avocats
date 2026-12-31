"""Refresh the private directory under the deployment lock (Python 3.6+)."""
import datetime
import hashlib
import json
import os
from pathlib import Path
import re
import sqlite3
import subprocess
import sys
import tempfile

DATASET = "6357de8624b187e5486cbef3"


def download(url):
    return subprocess.check_output(["curl", "-fsS", "--max-time", "120", "--retry", "3", url])


def latest(metadata):
    if (metadata["id"] != DATASET or metadata["organization"]["id"] != "63442753831ff900a862b515"
            or metadata["license"] != "lov2"):
        raise ValueError("Éditeur ou licence CNB inattendu")
    files = {}
    for item in metadata["resources"]:
        match = re.fullmatch(r"https://static\.data\.gouv\.fr/resources/annuaire-des-avocats-de-france/"
                             r"[a-z0-9/-]+/annuaire-avocats-([0-9]{8})\.csv", item["url"])
        if match:
            day = datetime.datetime.strptime(match[1], "%Y%m%d").date()
            if day <= datetime.date.today():
                files[day.isoformat()] = item
    date = max(files)
    return date, files[date]


def has_firm_columns(db):
    return {"firm_name", "siren", "siret", "street_extra"}.issubset(row[1] for row in db.execute("PRAGMA table_info(directory)"))


def refresh(directory):
    live = directory / "cnb.sqlite"
    if not live.is_file():
        raise FileNotFoundError(live)
    date, item = latest(json.loads(download("https://www.data.gouv.fr/api/1/datasets/" + DATASET + "/")))
    db = sqlite3.connect(str(live))
    previous, count = db.execute("SELECT max(snapshot),count(*) FROM directory").fetchone()
    enriched = has_firm_columns(db)
    db.close()
    if date < previous or (date == previous and enriched):
        print("Annuaire déjà à jour :", previous)
        return
    with tempfile.TemporaryDirectory(dir=str(directory)) as folder:
        source = Path(folder) / "cnb.csv"
        candidate = Path(folder) / "cnb.sqlite"
        content = download(item["url"])
        checksum = item["checksum"]
        if (len(content) != item["filesize"] or checksum["type"] not in ("sha1", "sha256")
                or hashlib.new(checksum["type"], content).hexdigest() != checksum["value"]):
            raise ValueError("Export CNB non conforme")
        source.write_bytes(content)
        subprocess.check_call([sys.executable, str(Path(__file__).with_name("build-directory.py")),
                               str(source), date, str(candidate), str(live)])
        db = sqlite3.connect(str(candidate))
        n, bars, geo = db.execute("SELECT count(*), count(DISTINCT bar_name), count(latitude) FROM directory").fetchone()
        if (not has_firm_columns(db) or not 0.95 * count <= n <= 1.15 * count or bars < 160 or geo < n * 0.80
                or db.execute("PRAGMA integrity_check").fetchone()[0] != "ok"):
            raise ValueError("Contrôles CNB échoués, ancienne version conservée")
        db.close()
        candidate.chmod(0o400)
        os.link(str(live), str(Path(folder) / "previous"))
        os.replace(str(Path(folder) / "previous"), str(directory / "cnb.previous.sqlite"))
        os.replace(str(candidate), str(live))
        print("CNB publié :", date, n, geo)


if __name__ == "__main__":
    os.umask(0o077)
    refresh(Path(sys.argv[1]))
    from contacts import refresh as refresh_contacts
    refresh_contacts(Path(sys.argv[1]))
