"""Private, replaceable OpenStreetMap contact index. Python 3.6+."""
import collections
import datetime
import json
import math
import os
from pathlib import Path
import re
import sqlite3
import subprocess
import sys
import tempfile
import unicodedata

QUERY = '[out:json][timeout:90];area["ISO3166-1"="FR"][admin_level=2]->.fr;nwr[office=lawyer][name][~"^(contact:)?(phone|website|email)$"~"."](area.fr);out center;'


def key(value):
    text = unicodedata.normalize("NFKD", value.upper().replace("Œ", "OE"))
    return " ".join(re.findall("[A-Z0-9]+", text.encode("ascii", "ignore").decode()))


def near(row, item):
    tags = item["tags"]
    street = tags.get("addr:housenumber", "") + " " + tags.get("addr:street", "")
    if (row["postal_code"] and row["postal_code"] == tags.get("addr:postcode")
            and key(street) and key(street) == key(row["street"])):
        return True
    point = item.get("center", item)
    if row["latitude"] is None or "lat" not in point:
        return False
    return 111320 * math.hypot(row["latitude"] - point["lat"],
                                (row["longitude"] - point["lon"]) * math.cos(math.radians(point["lat"]))) <= 50


def matches(db, items):
    candidates = collections.defaultdict(list)
    for item in items:
        tags = item["tags"]
        if tags.get("office") != "lawyer" or item["type"] not in ("node", "way", "relation"):
            continue
        name = re.sub(r"\b(ME|MAITRE|AVOCATE?|CABINET|AU BARREAU|A LA COUR)\b", "", key(tags["name"]))
        candidates[" ".join(name.split())].append(item)
    found = collections.defaultdict(list)
    db.row_factory = sqlite3.Row
    for row in db.execute("SELECT * FROM directory"):
        first, last = key(row["first_name"]), key(row["last_name"])
        if not first or not last:
            continue
        for name in {first + " " + last, last + " " + first}:
            for item in candidates.get(name, []):
                if near(row, item):
                    found[(item["type"], int(item["id"]))].append((row, item["tags"]))
    counts = collections.Counter(row["public_id"] for group in found.values() for row, _ in group)
    for (kind, ident), group in found.items():
        row, tags = group[0]
        if len(group) != 1 or counts[row["public_id"]] != 1:
            continue
        fields = [tags.get("contact:" + k) or tags.get(k, "") for k in ("phone", "email", "website")]
        yield (row["public_id"], row["snapshot"], row["street"], row["postal_code"],
               "https://www.openstreetmap.org/{}/{}".format(kind, ident), *fields)


def update(folder, data):
    if data.get("remark") or not data["elements"]:
        raise ValueError("Réponse Overpass incomplète")
    date = datetime.datetime.strptime(data["osm3s"]["timestamp_osm_base"], "%Y-%m-%dT%H:%M:%SZ")
    target = folder / "contacts.sqlite"
    with tempfile.TemporaryDirectory(dir=str(folder)) as tmp:
        path = Path(tmp) / "index"
        db = sqlite3.connect(str(path))
        source = sqlite3.connect((folder / "cnb.sqlite").resolve().as_uri() + "?mode=ro", uri=True)
        try:
            db.execute("CREATE TABLE contacts(public_id TEXT PRIMARY KEY,snapshot,street,postal_code,"
                       "source,phone,email,website,checked)")
            db.executemany("INSERT INTO contacts VALUES(?,?,?,?,?,?,?,?,?)",
                           (row + (date.date().isoformat(),) for row in matches(source, data["elements"])))
            db.commit()
            print("Fiches rapprochées :", db.total_changes)
        finally:
            source.close()
            db.close()
        path.chmod(0o400)
        os.replace(str(path), str(target))


def refresh(folder):
    result = subprocess.check_output([
        "curl", "-fsS", "--max-time", "120", "--max-filesize", "12000000",
        "-A", "LexiqueAvocats/1.0 (+https://lexique-avocats.edenolam.com/)",
        "--data-urlencode", "data=" + QUERY, "https://overpass-api.de/api/interpreter"])
    update(folder, json.loads(result))


if __name__ == "__main__":
    os.umask(0o077)
    refresh(Path(sys.argv[1]))
