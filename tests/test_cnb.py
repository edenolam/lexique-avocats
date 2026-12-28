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
    def test_public_details(self):
        with tempfile.TemporaryDirectory() as tmp:
            source = Path(tmp) / "export.csv"
            target = Path(tmp) / "test.sqlite"
            source.write_text(
                "NomBarreau;avNom;avPrenom;cbRaisonSociale;cbSiretSiren;cbAdresse1;cbAdresse2;"
                "cbCp;cbVille;spLibelle1;spLibelle2;spLibelle3;acDateSerment;avLang\n"
                "PARIS;TEST;Alice;;;1 rue Exemple;;75001;Paris;;;;20200229;Français, Anglais,Français\n",
                encoding="cp1252")
            with patch.object(builder, "geocode", return_value={}):
                builder.build(source, "2026-12-15", target)
            db = sqlite3.connect(target)
            self.assertEqual(db.execute("SELECT street,oath_date,languages,latitude FROM directory").fetchone(),
                             ("1 rue Exemple", "2020-02-29", "Français, Anglais", None))
            db.close()

    def test_geocode(self):
        rows = (b"id,result_type,result_postcode,result_score,latitude,longitude\n"
                b"0,housenumber,75001,0.9,48,2\n1,street,75001,0.9,48,2\n"
                b"2,housenumber,75002,0.9,48,2\n3,housenumber,75001,0.2,48,2\n")
        offices = [(str(i), "75001", "PARIS") for i in range(4)]
        with patch.object(builder.subprocess, "check_output", return_value=rows):
            self.assertEqual(builder.geocode(offices), {offices[0]: (48, 2)})

    def test_refresh(self):
        with tempfile.TemporaryDirectory() as tmp:
            directory = Path(tmp)
            live = directory / "cnb.sqlite"

            def fixture(path, date, geo):
                db = sqlite3.connect(path)
                db.execute("CREATE TABLE directory(snapshot,bar_name,latitude)")
                db.executemany("INSERT INTO directory VALUES(?,?,?)", [(date, i, geo) for i in range(164)])
                db.commit()
                db.close()

            fixture(live, "2024-01-01", 48)
            original = live.read_bytes()
            data = b"sample"
            meta = json.dumps({"id": update.DATASET, "organization": {"id": "63442753831ff900a862b515"},
                "license": "lov2", "resources": [{
                    "url": "https://static.data.gouv.fr/resources/annuaire-des-avocats-de-france/1/annuaire-avocats-20250101.csv",
                    "filesize": len(data), "checksum": {"type": "sha256", "value": hashlib.sha256(data).hexdigest()}
                }]})
            with patch.object(update, "download", side_effect=[meta, data, meta, data, meta]), \
                    patch.object(update.subprocess, "check_call") as build:
                build.side_effect = lambda cmd: fixture(cmd[-1], cmd[-2], None)
                with self.assertRaises(ValueError):
                    update.refresh(directory)
                self.assertEqual(original, live.read_bytes())
                build.side_effect = lambda cmd: fixture(cmd[-1], cmd[-2], 48)
                update.refresh(directory)
                self.assertEqual(original, (directory / "cnb.previous.sqlite").read_bytes())
                self.assertNotEqual(original, live.read_bytes())
                update.refresh(directory)
                self.assertEqual(build.call_count, 2)


if __name__ == "__main__":
    unittest.main()
