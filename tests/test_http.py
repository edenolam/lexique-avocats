"""Parcours HTTP sur une instance PHP locale et des bases SQLite jetables."""
import json
import os
import shutil
import socket
import sqlite3
import subprocess
import tempfile
import time
import unittest
import xml.etree.ElementTree as ET
from datetime import date, timedelta
from http.client import HTTPConnection
from http.cookies import SimpleCookie
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
ORIGIN = "https://lexique-avocats.edenolam.com"


class HttpTest(unittest.TestCase):
    def setUp(self):
        temp = tempfile.TemporaryDirectory()
        self.addCleanup(temp.cleanup)
        root = Path(temp.name)
        for folder in ("config", "vendor"):
            (root / folder).symlink_to(ROOT / folder, target_is_directory=True)
        (root / "public").mkdir()
        for name in ("index.php", "app.html", "faq.html", "cgv.html", "confidentialite.html"):
            shutil.copy(ROOT / "public" / name, root / "public")
        data = root / "var/database"
        data.mkdir(parents=True)
        self.db = sqlite3.connect(data / "app.sqlite")
        self.addCleanup(self.db.close)
        for migration in sorted((ROOT / "database/migrations").glob("*.sql")):
            self.db.executescript(migration.read_text())
        self.directory = data / "cnb.sqlite"
        with socket.socket() as sock:
            sock.bind(("127.0.0.1", 0))
            self.port = sock.getsockname()[1]
        env = {"PATH": os.environ["PATH"], "DATABASE_DSN": "sqlite:" + str(data / "app.sqlite")}
        server = subprocess.Popen(
            ["php", "-d", "session.save_path=" + temp.name, "-S", f"127.0.0.1:{self.port}",
             "-t", "public", "public/index.php"], cwd=root, env=env, stderr=subprocess.DEVNULL)
        self.addCleanup(server.wait, 5)
        self.addCleanup(server.terminate)
        self.cookies = SimpleCookie()
        for _ in range(100):
            if server.poll() is not None:
                self.fail("Arrêt inattendu du serveur PHP")
            try:
                self.request("/health")
                return
            except ConnectionRefusedError:
                time.sleep(.025)
        self.fail("Le serveur PHP ne répond pas")

    def request(self, path, body=None, status=200, method=None, csrf=True, headers=None):
        headers = dict(headers or {})
        method = method or ("GET" if body is None else "POST")
        if method != "GET" and csrf:
            headers["X-CSRF-Token"] = self.request("/auth/csrf")["csrf_token"]
        headers["Cookie"] = self.cookies.output(header="", sep=";").strip()
        headers["Content-Type"] = "application/json"
        conn = HTTPConnection("127.0.0.1", self.port, timeout=5)
        try:
            conn.request(method, path, json.dumps(body) if body is not None else None, headers)
            res = conn.getresponse()
            for name, value in res.getheaders():
                if name.lower() == "set-cookie":
                    self.cookies.load(value)
            raw = res.read().decode()
            self.assertEqual(res.status, status, f"{method} {path} {raw[:300]}")
            if status == 301:
                return res.getheader("Location")
            return json.loads(raw) if raw and "json" in res.getheader("Content-Type", "") else raw
        finally:
            conn.close()

    def login(self, role="client", name="client"):
        credentials = {"email": name + "@example.org", "password": "Test-local-1234"}
        registered = self.request("/auth/register/" + role, credentials, 201)["user"]
        self.assertNotIn("password_hash", registered)
        self.assertEqual(self.request("/auth/login", credentials)["user"], registered)
        return registered["id"]

    def login_admin(self):
        self.cookies = SimpleCookie()
        reviewer = self.login(name="reviewer")
        with self.db:
            self.db.execute("UPDATE users SET role='admin' WHERE id=?", (reviewer,))

    def test_owned_services_and_availability_require_a_lawyer(self):
        self.login()
        for path in ("/lawyer/services", "/lawyer/availability"):
            self.request(path, status=403)

    def test_session_and_csrf(self):
        self.request("/auth/me", status=401)
        self.login()
        self.request("/auth/logout", {}, 403, csrf=False)
        self.assertEqual(self.request("/auth/me")["user"]["role"], "client")
        self.request("/admin/claims", status=403)
        self.request("/admin/dashboard", status=403)
        self.request("/auth/logout", {}, 204)
        self.request("/auth/me", status=401)

    def test_lawyer_publication(self):
        self.login("lawyer", "lawyer")
        profile = dict(first_name="Zoé", last_name="Test", city="Lyon", bar_name="Lyon",
                       registration_number="BAR123", address_line="1 rue Exemple", postal_code="69001",
                       accepts_video=True, accepts_in_person=True, specialty_ids=[1])
        saved = self.request("/lawyer/profile", profile, method="PUT")["lawyer"]
        self.assertEqual(saved["status"], "draft")
        self.request("/lawyer/profile/submit", {}, 422)
        profile.update(biography="Avocate à Lyon", latitude=45.75, longitude=4.85)
        self.request("/lawyer/profile", profile, method="PUT")
        self.request("/lawyer/profile/submit", {})
        self.request("/admin/lawyers/1/approve", {}, 403)
        self.assertEqual(self.request("/lawyers")["lawyers"], [])
        self.request("/avocats/zoe-test-lyon-p1", status=404)
        self.login_admin()
        self.request("/admin/lawyers/1/approve", {})
        self.cookies.clear()
        path = self.request("/lawyers?city=Lyon")["lawyers"][0]["profile_url"]
        self.assertEqual(path, "/avocats/zoe-test-lyon-p1")
        self.assertIn("Zoé Test", self.request(path))
        self.assertIn(path, self.request("/avocats/sitemap-local-1.xml"))

    def seed_directory(self):
        db = sqlite3.connect(self.directory)
        self.addCleanup(db.close)
        db.execute("""CREATE TABLE directory(public_id TEXT, first_name TEXT, last_name TEXT, name_key TEXT,
            bar_name TEXT, city TEXT, city_key TEXT, street TEXT, postal_code TEXT, specialties TEXT,
            latitude REAL, longitude REAL, snapshot TEXT, oath_date TEXT, languages TEXT)""")
        with db:
            for i in range(23):
                db.execute("""INSERT INTO directory VALUES(?, 'Émilie', ?, ?, 'Lyon', 'Lyon', 'LYON',
                    '1 rue Exemple','69001', ?, ?, ?, '2026-01-01', NULL, NULL)""",
                           (f"{i:016x}", f"Test{i:02}", f"EMILIE TEST{i:02}",
                            "Droit pénal" if i else "Droit fiscal et droit douanier",
                            45.75 if i < 21 else 45.85 if i == 21 else None, 4.85 if i < 22 else None))
        subprocess.run(["php", str(ROOT / "bin/index-directory.php"), str(self.directory)], check=True)

    def test_firm_members_and_offices(self):
        self.seed_directory()
        path = "/cabinets/732829320"
        self.request(path, status=404)  # Previous directory without firm columns.
        db = sqlite3.connect(self.directory)
        self.addCleanup(db.close)
        with db:
            for field in ("firm_name", "siren", "siret", "street_extra"):
                db.execute("ALTER TABLE directory ADD COLUMN " + field + " TEXT")
            db.execute("UPDATE directory SET firm_name='Cabinet <Test> & Associés'")
            db.execute("UPDATE directory SET siren='732829320' WHERE rowid<=5")
            db.execute("UPDATE directory SET street='  1 RUE   EXEMPLE ' WHERE rowid=2")
            db.execute("UPDATE directory SET street_extra='Bâtiment B' WHERE rowid=3")
            db.execute("UPDATE directory SET street='2 rue Exemple' WHERE rowid=4")
            db.execute("UPDATE directory SET street='' WHERE rowid=5")
            db.execute("UPDATE directory SET siren='012345674' WHERE rowid=6")
        page = self.request(path)
        self.assertIn('Cabinet &lt;Test&gt; &amp; Associés', page)
        self.assertIn(f'rel="canonical" href="{ORIGIN}{path}"', page)
        self.assertEqual(page.count('<section id="lieu-'), 4)
        self.assertIn('href="#lieu-1"', page)
        self.assertIn('Bâtiment B', page)
        self.assertIn('Établissement à préciser', page)
        self.assertEqual(page.count('<li>'), 5)
        self.assertNotIn('Test05', page)
        self.assertNotIn('Test06', page)
        self.assertIn('Test05', self.request('/cabinets/012345674'))
        for i in range(7):
            profile = f"/avocats/emilie-test{i:02}-lyon-c{i:016x}"
            self.assertEqual(profile in page, i < 5)
            self.assertEqual(path in self.request(profile), i < 5)
        for suffix in ('73282932', '7328293200', '73282932x', '999999999'):
            self.request('/cabinets/' + suffix, status=404)
        with db:
            db.execute("UPDATE directory SET siret='73282932000074' WHERE rowid=1")
        self.assertIn('Test01', self.request(path).split('SIRET 73282932000074</h2>')[1].split('</section>')[0])
        with db:
            db.execute("UPDATE directory SET street_extra=NULL,siret='73282932000017' WHERE rowid=3")
        page = self.request(path)
        self.assertEqual(page.count('<h2>Établissement · SIRET'), 2)
        self.assertIn('Test01', page.split('Établissement à préciser</h2>')[1].split('</section>')[0])
        with db:
            db.execute("DELETE FROM directory WHERE siren='732829320'")
        self.request(path, status=404)

    def test_firm_contacts_review_and_refresh(self):
        import importlib.util
        spec = importlib.util.spec_from_file_location("contacts", ROOT / "bin/contacts.py")
        contacts = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(contacts)
        self.seed_directory()
        db = sqlite3.connect(self.directory)
        self.addCleanup(db.close)
        with db:
            for field in ("firm_name", "siren", "siret", "street_extra"):
                db.execute("ALTER TABLE directory ADD COLUMN " + field + " TEXT")
            db.execute("UPDATE directory SET siren='732829320',firm_name='Cabinet Exemple' WHERE rowid<=3")
            db.execute("UPDATE directory SET street='2 rue Exemple' WHERE rowid=3")
        admin = '/admin/firm-contacts'
        firm = '/cabinets/732829320'
        tags = {"office": "lawyer", "name": "Cabinet Exemple", "addr:housenumber": "1",
                "addr:street": "rue Exemple", "addr:postcode": "69001", "addr:city": "Lyon",
                "phone": "+33 (0)4 12 34 56 78", "contact:email": "contact@example.org",
                "website": "https://example.org"}
        item = {"type": "node", "id": 55, "tags": tags}

        def refresh(days=0, items=None):
            stamp = (date.today() - timedelta(days=days)).isoformat() + "T12:00:00Z"
            contacts.update(self.directory.parent, {"osm3s": {"timestamp_osm_base": stamp},
                                                     "elements": items or [item]})

        def proposals():
            return self.request(admin)["proposals"]

        refresh()
        self.assertNotIn("contact@example.org", self.request(firm))
        self.request(admin, status=403)
        self.login()
        self.request(admin, status=403)
        self.request(admin + '/fake', {"action": "approved", "verified": True}, 403)
        self.login_admin()
        pending, = proposals()
        self.assertEqual(pending["status"], "pending")
        endpoint = admin + '/' + pending["proposal"]
        approval = {"action": "approved", "verified": True}
        self.request(endpoint, approval, 403, csrf=False)
        self.request(endpoint, {"action": "approved"}, 422)
        self.request(endpoint, {"action": "rejected"})
        refresh()
        self.assertEqual(proposals()[0]["status"], "rejected")
        self.request(endpoint, approval)
        refresh()
        html = self.request(firm)
        self.assertEqual(html.count("mailto:contact@example.org"), 1)
        self.assertIn("tel:+33412345678", html)
        self.assertIn('href="https://example.org"', html)
        self.assertIn("openstreetmap.org/node/55", html)
        self.assertNotIn("contact@example.org", html.split('id="lieu-2"')[1])
        self.assertNotIn("contact@example.org", self.request("/avocats/emilie-test00-lyon-c0000000000000000"))
        with self.db:
            self.db.execute("UPDATE firm_contact_reviews SET reviewed_at=datetime('now','-181 days')")
        self.assertNotIn("contact@example.org", self.request(firm))
        self.request(endpoint, approval)
        tags["contact:email"] = "accueil@example.org"
        refresh()
        self.assertEqual(proposals()[0]["status"], "pending")
        self.assertNotIn("accueil@example.org", self.request(firm))
        self.request(endpoint, approval, 409)
        self.request(admin + '/' + proposals()[0]["proposal"], {"action": "blocked"})
        tags["contact:email"] = "contact@example.org"
        refresh()
        self.assertEqual(proposals()[0]["status"], "blocked")
        self.request(endpoint, approval, 409)
        self.request(endpoint, {"action": "restore"})
        self.assertEqual(proposals()[0]["status"], "pending")
        self.request(endpoint, approval)
        refresh(days=31)
        self.assertFalse(proposals())
        self.assertNotIn("contact@example.org", self.request(firm))
        refresh(items=[item, dict(item, id=56)])
        self.assertFalse(proposals())
        tags.update({"contact:email": "alice@example.org", "phone": "0612345678", "website": "javascript:alert(1)"})
        refresh()
        self.assertFalse(proposals())
        tags["phone"] = "0412345678"
        tags["ref:FR:SIREN"] = "012345674"
        refresh()
        self.assertFalse(proposals())
        del tags["ref:FR:SIREN"]
        refresh()
        self.assertEqual(proposals()[0]["email"], "")
        with db:
            db.execute("UPDATE directory SET siren='012345674' WHERE rowid=2")
        refresh()
        self.assertFalse(proposals())  # Two different firms at the same address.
        with db:
            db.execute("UPDATE directory SET siren=NULL WHERE rowid=2")
            db.execute("UPDATE directory SET firm_name='Émilie Test00' WHERE rowid=1")
        tags["name"] = "Émilie Test00"
        refresh()
        self.assertEqual(len(proposals()), 1)
        self.assertNotIn("0412345678", self.request("/avocats/emilie-test00-lyon-c0000000000000000"))
        with db:
            db.execute("UPDATE directory SET street='5 rue Nouvelle'")
        self.assertFalse(proposals())

    def test_search_and_map_across_pages(self):
        self.seed_directory()
        first = self.request("/lawyers?city=lyon")["lawyers"]
        second = self.request("/lawyers?city=lyon&page=2")["lawyers"]
        self.assertEqual((len(first), len(second)), (20, 3))
        self.assertEqual(len({p["profile_url"] for p in first + second}), 23)
        points = self.request("/lawyers?view=map&city=lyon")
        self.assertEqual(points["total"], 23)
        self.assertCountEqual(points["points"], [[45.75, 4.85, 21], [45.85, 4.85, 1]])
        nearby = self.request("/lawyers?view=map&latitude=45.75&longitude=4.85&radius_km=2")
        self.assertEqual(nearby["total"], 21)
        self.assertEqual(self.request("/lawyers?name=test00%20emilie&specialty_id=7")["lawyers"], first[:1])
        self.assertEqual(self.request("/lawyers?name=test00&specialty_id=2")["lawyers"], [])

    def test_public_information_pages(self):
        self.seed_directory()
        profile = self.request("/lawyers?name=Test00")["lawyers"][0]["profile_url"]
        for path in ("/", "/avocats/france", profile):
            page = self.request(path)
            self.assertIn('href="/faq"', page)
            self.assertIn('href="/cgv"', page)
            self.assertIn('href="/confidentialite"', page)
        privacy = self.request("/confidentialite")
        self.assertIn("mailto:contact@edenolam.com", privacy)
        self.assertIn("LEXIQUE_AVOCATS_SESSION", privacy)
        self.assertIn("Revendiquer cette fiche", self.request("/faq"))
        self.assertIn("Conditions générales de vente", self.request("/cgv"))

    def test_canonical_profile_and_sitemap(self):
        self.seed_directory()
        path = self.request("/lawyers?name=Test00")["lawyers"][0]["profile_url"]
        self.assertEqual(self.request("/avocats/ancien-c0000000000000000", status=301), path)
        page = self.request(path)
        self.assertIn(f'rel="canonical" href="{ORIGIN}{path}"', page)
        self.assertIn('href="/avocats/lyon/droit-fiscal"', page)
        self.assertIn('id="claim-send"', page)
        index = ET.fromstring(self.request("/sitemap.xml"))
        sitemap = "/avocats/sitemap-cnb-1.xml"
        self.assertIn(ORIGIN + sitemap, [n.text for n in index.findall(".//{*}loc")])
        links = ET.fromstring(self.request(sitemap)).findall(".//{*}loc")
        self.assertEqual(len({n.text for n in links}), 23)
        self.assertIn(ORIGIN + path, [n.text for n in links])
        self.request("/avocats/sitemap-cnb-2.xml", status=404)

    def test_claim_publication_and_contact_removal(self):
        self.seed_directory()
        path = self.request("/lawyers?name=Test00")["lawyers"][0]["profile_url"]
        endpoint = "/claims/0000000000000000"
        self.login("lawyer", "lawyer")
        claim = self.request(endpoint, {})
        owner = self.cookies
        fields = dict(phone="0123456789", email="cabinet@example.org", website="https://example.org/")
        self.request(endpoint, fields, 403, method="PUT")
        self.login_admin()
        admin = self.cookies
        queue = self.request("/admin/claims")["claims"]
        self.assertNotIn("verification_code", queue[0])
        decision = dict(action="approved", claim=claim["id"], verified=True, code=claim["verification_code"])
        self.request("/admin" + endpoint, decision)
        self.cookies = owner
        self.request(endpoint, fields, method="PUT")
        self.cookies = SimpleCookie()
        links = ["tel:0123456789", "mailto:cabinet@example.org", "https://example.org/"]
        page = self.request(path)
        for link in links:
            self.assertIn(f'href="{link}"', page)
        self.request(endpoint + "/report", {})
        self.cookies = admin
        self.assertEqual(len(self.request("/admin/claims")["reports"]), 1)
        self.request("/admin" + endpoint, {"action": "hide"})
        self.cookies = SimpleCookie()
        page = self.request(path)
        for link in links:
            self.assertNotIn(f'href="{link}"', page)

    def book(self):
        self.login()
        day = date.today() + timedelta(days=14)
        with self.db:
            self.db.executescript("""
                INSERT INTO users(email,password_hash,role) VALUES('lawyer@example.org','x','lawyer');
                INSERT INTO lawyers(user_id,first_name,last_name,bar_name,registration_number,address_line,
                    postal_code,city,status,accepts_video)
                    VALUES(2,'Anne','Test','Lyon','BAR123','1 rue Exemple','69001','Lyon','published',1);
                INSERT INTO consultation_services(lawyer_id,title,duration_minutes,price_cents,mode)
                    VALUES(1,'Consultation',60,15000,'both');""")
            self.db.execute("INSERT INTO weekly_availability(lawyer_id,weekday,start_time,end_time) "
                            "VALUES(1,?,'09:00','11:00')", (day.isoweekday(),))
        slots = f"/lawyers/1/slots?service_id=1&from={day}&to={day}"
        start = self.request(slots)["slots"][0]["start_at"]
        data = dict(lawyer_id=1, service_id=1, mode="video", start_at=start)
        appointment = self.request("/appointments", data, 201)["appointment"]
        self.assertEqual(appointment["price_cents"], 15000)
        return slots, data, "/appointments/" + str(appointment["id"])

    def test_booking_cancellation_and_notifications(self):
        slots, data, path = self.book()
        self.request("/appointments", data, 409)
        self.assertNotIn(data["start_at"], [s["start_at"] for s in self.request(slots)["slots"]])
        unread = "/notifications?unread_only=true"
        notifications = self.request(unread)["notifications"]
        self.assertEqual(len(notifications), 1)
        self.request(f"/notifications/{notifications[0]['id']}/read", {})
        self.assertEqual(self.request(unread)["notifications"], [])
        self.request(path + "/cancel", {"reason": "Empêchement"})
        self.assertEqual(self.request(slots)["slots"][0]["start_at"], data["start_at"])
        self.assertEqual(len(self.request(unread)["notifications"]), 1)

    def test_video_access_is_denied_before_the_session(self):
        _, _, path = self.book()
        self.request(path + "/video-access", {}, 403)
        self.assertEqual(self.db.execute("SELECT count(*) FROM video_rooms").fetchone()[0], 0)

    def test_rescheduling_releases_only_the_previous_slot(self):
        slots, data, path = self.book()
        new_start = self.request(slots)["slots"][-1]["start_at"]
        self.request(path + "/reschedule", {"start_at": new_start}, method="PUT")
        available = [slot["start_at"] for slot in self.request(slots)["slots"]]
        self.assertIn(data["start_at"], available)
        self.assertNotIn(new_start, available)

    def test_payment_retry_and_client_isolation(self):
        _, _, path = self.book()
        headers = {"Idempotency-Key": "reservation-test"}
        payment = self.request(path + "/payment", {}, 201, headers=headers)["payment"]
        self.assertEqual(payment["amount_cents"], 15000)
        self.assertEqual(self.request(path + "/payment", {}, 201, headers=headers)["payment"], payment)
        self.cookies.clear()
        self.login(name="other")
        self.assertEqual(self.request("/appointments")["appointments"], [])
        self.request(path + "/cancel", {"reason": "Test"}, 403)
        self.request(path + "/payment", status=403)


if __name__ == "__main__":
    unittest.main()
