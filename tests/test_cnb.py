import hashlib
import importlib.util
import json
from pathlib import Path
import sqlite3
import tempfile
import unittest
from unittest.mock import patch


def module(name):
    spec = importlib.util.spec_from_file_location(name, Path(__file__).parents[1] / "bin" / (name + ".py"))
    result = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(result)
    return result


builder = module("build-directory")
update = module("refresh-cnb")


class DirectoryTest(unittest.TestCase):
    def test_contacts_require_unique_name_and_location(self):
        contacts = module("contacts")
        db = sqlite3.connect(":memory:")
        db.execute("CREATE TABLE directory(public_id,first_name,last_name,street,postal_code,latitude,longitude,snapshot)")
        db.execute("INSERT INTO directory VALUES('1','Zoé','Test','1 rue A','75001',48,2,'2026-12-15')")
        item = {"type": "node", "id": 42, "tags": {"office": "lawyer", "name": "Me Zoe Test",
                "contact:email": "test@example.org"}, "lat": 48, "lon": 2}
        self.assertEqual(len(list(contacts.matches(db, [item]))), 1)
        self.assertFalse(list(contacts.matches(db, [dict(item, lat=49)])))
        self.assertFalse(list(contacts.matches(db, [item, dict(item, id=43)])))
        db.execute("INSERT INTO directory VALUES('2','Zoé','Test','1 rue A','75001',48,2,'2026-12-15')")
        self.assertFalse(list(contacts.matches(db, [item])))
        db.close()

    def test_siren_validation(self):
        for value in ("732829320", "732 829 320", "73282932000074"):
            self.assertEqual(builder.cabinet_siren(value), "732829320")
        self.assertEqual(builder.cabinet_siren("012345674"), "012345674")
        for value in ("", "000000000", "73282932", "73282932X", "732829321", "73282932000075"):
            self.assertIsNone(builder.cabinet_siren(value))

    def test_public_details(self):
        with tempfile.TemporaryDirectory() as tmp:
            source = Path(tmp) / "export.csv"
            target = Path(tmp) / "test.sqlite"
            source.write_text(
                "NomBarreau;avNom;avPrenom;cbRaisonSociale;cbSiretSiren;cbAdresse1;cbAdresse2;"
                "cbCp;cbVille;spLibelle1;spLibelle2;spLibelle3;acDateSerment;avLang\n"
                "PARIS;TEST;Alice; Cabinet Étoile ;73282932000074;1 rue Exemple;Bâtiment B;75001;Paris;Droit pénal;;;20200229;Français, Anglais,Français\n",
                encoding="cp1252")
            with patch.object(builder, "geocode", return_value={}):
                builder.build(source, "2026-12-15", target)
            db = sqlite3.connect(target)
            self.assertEqual(db.execute("SELECT firm_name,siren,siret,street_extra FROM directory").fetchone(),
                             ("Cabinet Étoile", "732829320", "73282932000074", "Bâtiment B"))
            self.assertEqual(db.execute("SELECT street,oath_date,languages,latitude FROM directory").fetchone(),
                             ("1 rue Exemple", "2020-02-29", "Français, Anglais", None))
            self.assertEqual(db.execute("SELECT path FROM browse_members ORDER BY path").fetchall(),
                             [("/avocats/droit-penal",), ("/avocats/paris",),
                              ("/avocats/paris/droit-penal",), ("/barreaux/paris",)])
            db.close()

    def test_withdrawal_survives_refresh_and_move(self):
        with tempfile.TemporaryDirectory() as tmp:
            directory = Path(tmp)
            source = directory / "export.csv"
            live = directory / "cnb.sqlite"
            header = "NomBarreau;avNom;avPrenom;cbRaisonSociale;cbSiretSiren;cbAdresse1;cbAdresse2;cbCp;cbVille;spLibelle1;spLibelle2;spLibelle3;acDateSerment;avLang\n"
            rows = "PARIS;TEST;Alice;;;Rue A;;75001;Paris;;;;20200229;FR\nPARIS;TEST;Bob;;;Rue B;;75002;Paris;;;;20200229;FR\n"
            source.write_text(header + rows)
            with patch.object(builder, "geocode", return_value={}) as geo:
                builder.build(source, "2026-01-01", live)
                with sqlite3.connect(live) as db:
                    token = db.execute("SELECT public_id FROM directory WHERE first_name='Alice'").fetchone()[0]
                db.close()
                builder.withdraw(directory, token)
                source.write_text(header + rows.replace("Rue A", "Rue C"))
                new = directory / "next.sqlite"
                builder.build(source, "2026-02-01", new, live)
                geo.assert_called_with([("RUE B", "75002", "PARIS")])
                for path in (live, new):
                    with sqlite3.connect(path) as db:
                        self.assertEqual(db.execute("SELECT firm_name,siren FROM directory").fetchone(), (None, None))
                        self.assertEqual(db.execute("SELECT first_name FROM directory").fetchall(), [("Bob",)])
                        self.assertEqual(db.execute("SELECT DISTINCT amount FROM browse_pages").fetchall(), [(1,)])
                    db.close()

                source.write_text(header + rows + rows.splitlines()[0].replace("Rue A", "Rue C"))
                with self.assertRaisesRegex(ValueError, "ambiguë"):
                    builder.build(source, "2026-03-01", directory / "ambiguous.sqlite", live)

    def test_ids_survive_reordering_and_unambiguous_moves(self):
        def snapshot(path, rows, prior=None):
            db = sqlite3.connect(path)
            db.execute("CREATE TABLE directory(bar_name,last_name,first_name,oath_date,street,postal_code)")
            db.executemany("INSERT INTO directory VALUES('PARIS',?,'Alice',null,?,'75001')", rows)
            builder.index_profiles(db, prior)
            db.commit()
            ids = dict(db.execute("SELECT street, public_id FROM directory"))
            db.close()
            return ids

        with tempfile.TemporaryDirectory() as tmp:
            previous = Path(tmp) / "old.sqlite"
            old = snapshot(previous, [('A', '1'), ('A', '2'), ('B', '3')])
            previous.chmod(0o400)
            new = snapshot(Path(tmp) / "new.sqlite", [('B', '4'), ('A', '2'), ('A', '1')], previous)
            self.assertNotEqual(old['1'], old['2'])
            self.assertEqual(new, {'1': old['1'], '2': old['2'], '4': old['3']})

    def test_geocode(self):
        rows = (b"id,result_type,result_postcode,result_score,latitude,longitude\n"
                b"0,housenumber,75001,0.9,48,2\n1,street,75001,0.9,48,2\n"
                b"2,housenumber,75002,0.9,48,2\n3,housenumber,75001,0.2,48,2\n")
        offices = [(str(i), "75001", "PARIS") for i in range(4)]
        with patch.object(builder.subprocess, "check_output", return_value=rows):
            self.assertEqual(builder.geocode(offices), {offices[0]: (48, 2)})

    def test_refresh(self):
        self.check_refresh("2024-01-01", True)

    def test_upgrade_same_snapshot(self):
        self.check_refresh("2025-01-01", False)

    def check_refresh(self, previous, enriched):
        with tempfile.TemporaryDirectory() as tmp:
            directory = Path(tmp)
            live = directory / "cnb.sqlite"

            def fixture(path, date, geo, enriched=True):
                db = sqlite3.connect(path)
                db.execute("CREATE TABLE directory(snapshot,bar_name,latitude)")
                db.executemany("INSERT INTO directory VALUES(?,?,?)", [(date, i, geo) for i in range(164)])
                db.execute("ALTER TABLE directory ADD COLUMN firm_name TEXT")
                db.execute("ALTER TABLE directory ADD COLUMN siren TEXT")
                if enriched:
                    db.execute("ALTER TABLE directory ADD COLUMN siret TEXT")
                    db.execute("ALTER TABLE directory ADD COLUMN street_extra TEXT")
                db.commit()
                db.close()

            fixture(live, previous, 48, enriched)
            original = live.read_bytes()
            data = b"sample"
            meta = json.dumps({"id": update.DATASET, "organization": {"id": "63442753831ff900a862b515"},
                "license": "lov2", "resources": [{
                    "url": "https://static.data.gouv.fr/resources/annuaire-des-avocats-de-france/1/annuaire-avocats-20250101.csv",
                    "filesize": len(data), "checksum": {"type": "sha256", "value": hashlib.sha256(data).hexdigest()}
                }]})
            with patch.object(update, "download", side_effect=[meta, data, meta, data, meta]), \
                    patch.object(update.subprocess, "check_call") as build:
                build.side_effect = lambda cmd: fixture(cmd[-2], cmd[-3], None)
                with self.assertRaises(ValueError):
                    update.refresh(directory)
                self.assertEqual(original, live.read_bytes())
                build.side_effect = lambda cmd: fixture(cmd[-2], cmd[-3], 48)
                update.refresh(directory)
                self.assertEqual(original, (directory / "cnb.previous.sqlite").read_bytes())
                self.assertNotEqual(original, live.read_bytes())
                update.refresh(directory)
                self.assertEqual(build.call_count, 2)


if __name__ == "__main__":
    # La CI lance ce fichier directement. La découverte unittest charge déjà les deux modules.
    from test_http import HttpTest

    unittest.main()
