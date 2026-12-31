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


def firm_matches(db, items):
    """Match only at a complete street address, never by geographic proximity."""
    columns = {r[1] for r in db.execute("PRAGMA table_info(directory)")}
    if not {"siren", "siret", "street_extra", "firm_name"} <= columns:
        return
    by_address = collections.defaultdict(list)
    for item in items:
        tags = item["tags"]
        if item["type"] not in ("node", "way", "relation") or tags.get("office") != "lawyer":
            continue
        number = tags.get("addr:housenumber")
        street = tags.get("addr:street")
        if number and street and tags.get("addr:postcode"):
            by_address[(tags["addr:postcode"], key(number + " " + street))].append(item)
    db.row_factory = sqlite3.Row
    found = collections.defaultdict(dict)
    for r in db.execute("SELECT * FROM directory WHERE siren IS NOT NULL ORDER BY public_id"):
        if not r["city_key"] or not re.fullmatch("[0-9]{5}", r["postal_code"] or ""):
            continue
        address = (r["postal_code"], key(r["street"]))
        for item in by_address.get(address, ()):
            tags = item["tags"]
            company = tags.get("ref:FR:SIREN", "").replace(" ", "")
            site = tags.get("ref:FR:SIRET", "").replace(" ", "")
            if (company and company != r["siren"]) or (site and site != r["siret"]):
                continue
            if tags.get("addr:city") and key(tags["addr:city"]) != r["city_key"]:
                continue
            name = key(r["firm_name"] or "")
            if not (company or site) and (not name or name in ("AVOCAT", "AVOCATS", "CABINET")
                                          or name != key(tags.get("name", ""))):
                continue
            office = (r["siren"], r["siret"], address, r["city_key"], key(r["street_extra"] or ""))
            found[(item["type"], int(item["id"]))][office] = (r, tags)
    totals = collections.Counter(office for offices in found.values() for office in offices)
    for (kind, ident), offices in found.items():
        if len(offices) != 1:
            continue
        office, (r, tags) = next(iter(offices.items()))
        if totals[office] != 1:
            continue
        phone, email, website = [tags.get("contact:" + k) or tags.get(k, "") for k in ("phone", "email", "website")]
        # Keep switchboards and role accounts only. No personal mobiles or guessed addresses.
        phone = re.sub(r"[ .-]|\(0\)", "", phone)
        if not re.fullmatch(r"(?:0|\+33)[1-59][0-9]{8}", phone):
            phone = ""
        if not re.fullmatch(r"(contact|accueil|secretariat|cabinet|info|office|standard|bonjour)@[^@\s]+", email, re.I):
            email = ""
        if not re.fullmatch(r"https?://[a-z0-9.-]+/?", website, re.I):
            website = ""
        if phone or email or website:
            yield (r["siren"], r["public_id"], r["snapshot"], r["street"], r["postal_code"], r["city_key"],
                   r["street_extra"], r["siret"], r["firm_name"],
                   "https://www.openstreetmap.org/{}/{}".format(kind, ident), phone, email, website)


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
            db.execute("""CREATE TABLE firm_candidates(siren TEXT, profile TEXT PRIMARY KEY, snapshot,
                       street, postal_code, city_key, street_extra, siret, firm_name, source, phone, email, website, checked)""")
            db.execute("CREATE INDEX candidate_firms ON firm_candidates(siren)")
            db.executemany("INSERT INTO firm_candidates VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
                           (row + (date.date().isoformat(),) for row in firm_matches(source, data["elements"])))
            # A proposal must never bypass moderation via the automatic profile feed.
            db.execute("DELETE FROM contacts WHERE source IN (SELECT source FROM firm_candidates)")
            db.commit()
            print("Fiches et propositions de cabinets :", db.execute(
                "SELECT (SELECT count(*) FROM contacts), count(*) FROM firm_candidates").fetchone())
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
