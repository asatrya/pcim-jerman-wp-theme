"""TASK-013: settings for the term of office and legal data, tested against a running site.

    bin/mulai.sh
    python3 tests/pengaturan/test_pengaturan.py

Another instance: COMPOSE_PROJECT_NAME=mude-dua MUDE_URL=http://localhost:8089 python3 ...
The passwords come from the environment or .env. The option mude_pengaturan is put back as it
was, and the temporary page and Author account are removed.
"""

import base64
import http.cookiejar
import json
import os
import re
import secrets
import subprocess
import unittest
import urllib.error
import urllib.parse
import urllib.request
from html.parser import HTMLParser
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
URL = os.environ.get("MUDE_URL", "http://localhost:8088").rstrip("/")
SCREEN = "/wp-admin/options-general.php?page=mude_pengaturan"
WARNING_ID = 'id="mude-data-hukum-kosong"'
REJECTED = "Masa khidmat tidak diubah"

EMPTY_TEKS = {"id": "", "de": "", "en": ""}
EMPTY = {
    "masa_khidmat": "",
    "vorstand": "",
    "register_pengadilan": "",
    "register_nomor": "",
    "penanggung_jawab": "",
    "privasi": EMPTY_TEKS,
}
LABELS = [
    "Nama pengurus (Vorstand) yang tercatat di register",
    "Pengadilan register (Registergericht)",
    "Nomor register (VR)",
    "Penanggung jawab isi",
    "Keterangan privasi",
]
# Test data only, obviously not real.
FILLED = {
    "masa_khidmat": "2025–2027",
    "vorstand": "Uji Satu\nUji Dua",
    "register_pengadilan": "Uji-Gericht",
    "register_nomor": "UJI 0",
    "penanggung_jawab": "Uji Tiga\nUji-Strasse 0",
    "privasi": {"id": "Uji privasi", "de": "Test Datenschutz", "en": "Test privacy"},
}


def password(name):
    if os.environ.get(name):
        return os.environ[name]
    lines = (ROOT / ".env").read_text().splitlines()
    return [line.split("=", 1)[1] for line in lines if line.startswith(name + "=")][-1]


# One long-running WordPress process: starting WP-CLI for every step takes seconds.
SERVER = r'''
while ( false !== ( $line = fgets( STDIN ) ) ) {
	wp_cache_flush();
	$_COOKIE = array();
	wp_set_current_user( 0 );
	try {
		$result = array( 'ok' => eval( base64_decode( trim( $line ) ) ) );
	} catch ( Throwable $e ) {
		$result = array( 'error' => $e->getMessage() );
	}
	echo '@@', base64_encode( wp_json_encode( $result ) ), "\n";
	flush();
}
'''


class WordPress:
    def __init__(self):
        self.process = subprocess.Popen(
            [str(ROOT / "bin/wp.sh"), "eval", SERVER], stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True
        )

    def __call__(self, code):
        """Runs PHP in the site and returns what the code returns."""
        self.process.stdin.write(base64.b64encode(code.encode()).decode() + "\n")
        self.process.stdin.flush()
        while True:
            line = self.process.stdout.readline()
            if not line:
                raise RuntimeError("the WordPress process stopped")
            if line.startswith("@@"):
                result = json.loads(base64.b64decode(line[2:]))
                if "error" in result:
                    raise RuntimeError(result["error"])
                return result["ok"]

    def close(self):
        self.process.stdin.close()
        self.process.wait(timeout=60)
        self.process.stdout.close()


def literal(value):
    """A Python value as a PHP expression."""
    return f"json_decode( base64_decode( '{base64.b64encode(json.dumps(value).encode()).decode()}' ), true )"


def set_option(value):
    php(f"update_option( 'mude_pengaturan', {literal(value)} );")


def delete_option():
    php("delete_option( 'mude_pengaturan' );")


def read_option():
    """The stored option, or None when it does not exist."""
    return php("return get_option( 'mude_pengaturan', null );")


def read_functions():
    return php(
        "return array( mude_core_pengaturan(), mude_core_masa_khidmat(), mude_core_masa_khidmat( 'awal' ) );"
    )


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None


class Client:
    def __init__(self, user=None, secret=None):
        self.jar = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar), NoRedirect)
        if user:
            self.request("/wp-login.php")
            status, _, headers = self.request("/wp-login.php", {"log": user, "pwd": secret, "testcookie": "1"})
            if status != 302 or "wp-login" in headers.get("Location", ""):
                raise RuntimeError(f"login failed for {user}")

    def request(self, path, data=None, headers=None):
        """Returns (status, body, headers) without following redirects."""
        url = path if path.startswith("http") else URL + path
        if isinstance(data, dict):
            data = urllib.parse.urlencode(data).encode()
        request = urllib.request.Request(url, data=data, headers=headers or {})
        try:
            response = self.opener.open(request, timeout=60)
        except urllib.error.HTTPError as error:
            response = error
        with response:
            return response.status, response.read().decode("utf-8", "replace"), response.headers

    def get(self, path):
        status, body, _ = self.request(path)
        if status != 200:
            raise AssertionError(f"GET {path} returned {status}")
        return body

    def cookie(self, prefix):
        found = [c for c in self.jar if c.name.startswith(prefix)]
        return found[0].name, urllib.parse.unquote(found[0].value)


class Form(HTMLParser):
    """Collects the fields of the settings form, as a browser would send them."""

    def __init__(self, html):
        super().__init__()
        self.fields = {}
        self._textarea = None
        self._inside = False
        self.feed(html)

    def handle_starttag(self, tag, attrs):
        attrs = dict(attrs)
        if tag == "form":
            self._inside = attrs.get("action") == "options.php"
        elif self._inside and tag == "input" and attrs.get("name") and attrs.get("type") != "submit":
            self.fields[attrs["name"]] = attrs.get("value") or ""
        elif self._inside and tag == "textarea":
            self._textarea = attrs["name"]
            self.fields[self._textarea] = ""

    def handle_data(self, data):
        if self._textarea:
            self.fields[self._textarea] += data

    def handle_endtag(self, tag):
        if tag == "textarea":
            self._textarea = None
        elif tag == "form":
            self._inside = False


def field(key, lang=None):
    return f"mude_pengaturan[{key}]" + (f"[{lang}]" if lang else "")


def as_fields(values):
    fields = {}
    for key, value in values.items():
        if isinstance(value, dict):
            for lang, text in value.items():
                fields[field(key, lang)] = text
        else:
            fields[field(key)] = value
    return fields


def save(client, values):
    """Fills in the real form, submits it and returns the screen that follows."""
    fields = Form(client.get(SCREEN)).fields
    fields.update(as_fields(values))
    status, body, headers = client.request("/wp-admin/options.php", fields)
    if status != 302:
        raise AssertionError(f"save returned {status}: {body[:300]}")
    return client.get(headers["Location"])


def nonce_for(client, user_id, action="mude_pengaturan-options"):
    """A valid nonce for the session of this client, also when its screens never print one."""
    name, value = client.cookie("wordpress_logged_in_")
    return php(
        f"$_COOKIE[{literal(name)}] = {literal(value)};"
        f" wp_set_current_user( {int(user_id)} ); return wp_create_nonce( {literal(action)} );"
    )


def warning(html):
    match = re.search(r'<div class="notice notice-warning" ' + WARNING_ID + r".*?</div>", html, re.S)
    return match.group(0) if match else None


def setUpModule():
    global php, ORIGINAL, ADMIN, EDITOR, AUTHOR, AUTHOR_ID, EDITOR_ID, PAGE_ID, PAGE_PATH
    php = WordPress()
    unittest.addModuleCleanup(php.close)
    home = php("return get_option( 'home' );")
    if home.rstrip("/") != URL:
        raise RuntimeError(f"bin/wp.sh runs in the site {home}, not {URL}. Set COMPOSE_PROJECT_NAME.")

    ORIGINAL = read_option()
    unittest.addModuleCleanup(lambda: delete_option() if ORIGINAL is None else set_option(ORIGINAL))

    tag = secrets.token_hex(4)
    author, secret = f"ujit013_{tag}", secrets.token_hex(16)
    user = {"user_login": author, "user_pass": secret, "user_email": f"{author}@example.com", "role": "author"}
    AUTHOR_ID = int(php(f"return wp_insert_user( {literal(user)} );"))
    unittest.addModuleCleanup(
        php, f"require_once ABSPATH . 'wp-admin/includes/user.php'; return wp_delete_user( {AUTHOR_ID} );"
    )

    page = {
        "post_type": "page",
        "post_status": "publish",
        "post_title": f"Uji T013 {tag}",
        "post_name": f"uji-t013-{tag}",
        "post_content": '<p>PENUH=[mude_masa_khidmat] AWAL=[mude_masa_khidmat bagian="awal"] SELESAI</p>',
    }
    PAGE_ID = int(php(f"return wp_insert_post( wp_slash( {literal(page)} ) );"))
    unittest.addModuleCleanup(php, f"return (bool) wp_delete_post( {PAGE_ID}, true );")
    PAGE_PATH = php(f"return wp_make_link_relative( get_permalink( {PAGE_ID} ) );")

    ADMIN = Client("admin", password("MUDE_ADMIN_PASSWORD"))
    EDITOR = Client("editor", password("MUDE_EDITOR_PASSWORD"))
    AUTHOR = Client(author, secret)
    EDITOR_ID = int(php("return get_user_by( 'login', 'editor' )->ID;"))


def term_on_site():
    """What a visitor gets for the two shortcodes, from the REST API and from the HTML page."""
    anonymous = Client()
    rendered = json.loads(anonymous.get(f"/?rest_route=/wp/v2/pages/{PAGE_ID}"))["content"]["rendered"]
    results = []
    for html in (rendered, anonymous.get(PAGE_PATH)):
        match = re.search(r"PENUH=(.*?) AWAL=(.*?) SELESAI", html)
        results.append(tuple(part.replace("&#8211;", "–") for part in match.groups()))
    return results


class Term(unittest.TestCase):
    def setUp(self):
        set_option(FILLED)

    def test_one_field_changes_the_term_everywhere(self):
        self.assertEqual(term_on_site(), [("2025–2027", "2025")] * 2)
        screen = save(ADMIN, {"masa_khidmat": "2027-2029"})
        self.assertNotIn(REJECTED, screen)
        self.assertEqual(Form(screen).fields[field("masa_khidmat")], "2027–2029")
        self.assertEqual(read_option()["masa_khidmat"], "2027–2029")
        self.assertEqual(read_functions()[1:], ["2027–2029", "2027"])
        self.assertEqual(term_on_site(), [("2027–2029", "2027")] * 2)

    def test_accepted_spellings_are_stored_with_an_en_dash(self):
        for typed in ("2031-2033", "2031–2033", "  2031 - 2033  ", "2031 – 2033"):
            with self.subTest(typed=typed):
                set_option(FILLED)
                self.assertNotIn(REJECTED, save(ADMIN, {"masa_khidmat": typed}))
                self.assertEqual(read_option()["masa_khidmat"], "2031–2033")

    def test_invalid_terms_keep_the_old_value_and_say_so(self):
        for typed in ("2029-2027", "2027-2027", "2027-29", "2027", "2027-2029 x", "Periode 2027-2029",
                      "２０２７-２０２９", "٢٠٢٧-٢٠٢٩", "2027—2029", "2027-2029-2031",
                      "<b>2027-2029</b>", "<script>alert(1)</script>", ""):
            with self.subTest(typed=typed):
                set_option(FILLED)
                screen = save(ADMIN, {"masa_khidmat": typed, "register_nomor": "UJI 1"})
                self.assertIn(REJECTED, screen)
                self.assertNotIn("<script>alert(1)", screen)
                stored = read_option()
                self.assertEqual(stored["masa_khidmat"], "2025–2027")
                self.assertEqual(stored["register_nomor"], "UJI 1", "the other fields are saved")

    def test_first_save_creates_the_option(self):
        delete_option()
        screen = save(ADMIN, {"masa_khidmat": "2025-2027", "register_nomor": "UJI 2"})
        self.assertNotIn(REJECTED, screen)
        self.assertEqual(read_option(), {**EMPTY, "masa_khidmat": "2025–2027", "register_nomor": "UJI 2"})

    def test_first_save_with_an_invalid_term_reports_it_once(self):
        delete_option()
        screen = save(ADMIN, {"masa_khidmat": "2027-2025"})
        self.assertEqual(screen.count(REJECTED), 1)
        self.assertEqual(read_option()["masa_khidmat"], "")

    def test_unset_term_shows_neither_a_value_nor_the_raw_shortcode(self):
        delete_option()
        self.assertEqual(read_functions(), [EMPTY, "", ""])
        self.assertEqual(term_on_site(), [("", "")] * 2)

    def test_damaged_option_still_gives_every_key(self):
        for stored in ("rusak", {"masa_khidmat": ["x"], "vorstand": {"a": "b"}, "privasi": "x"}):
            with self.subTest(stored=stored):
                set_option(stored)
                self.assertEqual(read_functions(), [EMPTY, "", ""])
                ADMIN.get(SCREEN)


class LegalData(unittest.TestCase):
    def setUp(self):
        set_option(FILLED)

    def test_html_and_script_are_removed_on_save(self):
        hostile = 'Uji </textarea><script>alert(1)</script><img src=x onerror=alert(2)> "kutip"'
        keys = ("vorstand", "register_pengadilan", "register_nomor", "penanggung_jawab")
        screen = save(ADMIN, {**{key: hostile for key in keys}, "privasi": dict.fromkeys(EMPTY_TEKS, hostile)})
        stored = read_option()
        for value in [stored[key] for key in keys] + list(stored["privasi"].values()):
            self.assertEqual(value, 'Uji  "kutip"')
        self.assertNotIn("<script>alert", screen)
        self.assertNotIn("onerror=", screen)

    def test_hostile_stored_values_are_escaped_on_the_screen(self):
        hostile = '"></textarea><script>alert(3)</script>'
        set_option({**FILLED, "masa_khidmat": hostile, "vorstand": hostile})
        screen = ADMIN.get(SCREEN)
        self.assertNotIn("<script>alert(3)", screen)
        fields = Form(screen).fields
        self.assertEqual(fields[field("vorstand")], hostile)
        self.assertEqual(fields[field("masa_khidmat")], "")

    def test_quotes_backslashes_umlauts_and_line_breaks_survive(self):
        text = 'Müller & O\'Uji "A" \\ B\nBaris dua'
        for _ in range(2):  # a second save of the shown form must not add escapes
            save(ADMIN, {"vorstand": text} if _ == 0 else {})
            self.assertEqual(read_option()["vorstand"].replace("\r\n", "\n"), text)

    def test_a_field_that_is_not_sent_keeps_its_value(self):
        nonce = Form(ADMIN.get(SCREEN)).fields["_wpnonce"]
        status, _, _ = ADMIN.request("/wp-admin/options.php", {
            "option_page": "mude_pengaturan", "action": "update", "_wpnonce": nonce,
            field("privasi", "de"): "Neu", "_wp_http_referer": SCREEN,
        })
        self.assertEqual(status, 302)
        self.assertEqual(read_option(), {**FILLED, "privasi": {**FILLED["privasi"], "de": "Neu"}})


class Warning(unittest.TestCase):
    PAGES = ("/wp-admin/index.php", "/wp-admin/edit.php?post_type=page")

    def test_nothing_filled_in(self):
        delete_option()
        for path in (*self.PAGES, SCREEN):
            with self.subTest(user="admin", path=path):
                box = warning(ADMIN.get(path))
                self.assertIsNotNone(box)
                for label in LABELS:
                    self.assertIn(label, box)
                self.assertIn(f'href="{URL}{SCREEN}"', box)
        for path in self.PAGES:
            with self.subTest(user="editor", path=path):
                box = warning(EDITOR.get(path))
                self.assertIsNotNone(box)
                self.assertNotIn("<a ", box)
                self.assertIn("Hanya administrator", box)
        self.assertIsNone(warning(AUTHOR.get("/wp-admin/index.php")))

    def test_gone_only_when_everything_is_filled_in(self):
        set_option(FILLED)
        for client in (ADMIN, EDITOR):
            self.assertIsNone(warning(client.get("/wp-admin/index.php")))

    def test_each_missing_field_brings_it_back(self):
        keys = ("vorstand", "register_pengadilan", "register_nomor", "penanggung_jawab")
        for key, label in zip(keys, LABELS):
            with self.subTest(key=key):
                set_option({**FILLED, key: " \n "})
                box = warning(ADMIN.get("/wp-admin/index.php"))
                self.assertEqual(re.findall(r"<li>(.*?)</li>", box), [label])

    def test_missing_privacy_language_is_named(self):
        set_option({**FILLED, "privasi": {"id": "Uji", "de": "", "en": " "}})
        box = warning(EDITOR.get("/wp-admin/index.php"))
        self.assertEqual(re.findall(r"<li>(.*?)</li>", box), ["Keterangan privasi (Deutsch, English)"])

    def test_term_alone_is_not_legal_data(self):
        set_option({**FILLED, "masa_khidmat": ""})
        self.assertIsNone(warning(ADMIN.get("/wp-admin/index.php")))


class Access(unittest.TestCase):
    ATTACK = {"masa_khidmat": "2001-2003", "vorstand": "Penyusup"}

    def setUp(self):
        set_option(FILLED)

    def post(self, client, nonce):
        data = {"option_page": "mude_pengaturan", "action": "update", **as_fields(self.ATTACK)}
        if nonce is not None:
            data["_wpnonce"] = nonce
        return client.request("/wp-admin/options.php", data, {"Referer": URL + SCREEN})

    def test_control_a_generated_admin_nonce_is_accepted(self):
        status, _, _ = self.post(ADMIN, nonce_for(ADMIN, 1))
        self.assertEqual(status, 302)
        self.assertEqual(read_option()["vorstand"], "Penyusup")

    def test_editor_and_author_cannot_open_the_screen(self):
        for client in (EDITOR, AUTHOR):
            status, body, _ = client.request(SCREEN)
            self.assertEqual(status, 403)
            self.assertNotIn("mude_pengaturan[", body)
        self.assertNotIn("page=mude_pengaturan", EDITOR.get("/wp-admin/index.php"))

    def test_editor_and_author_cannot_save_even_with_a_valid_nonce(self):
        for client, user_id in ((EDITOR, EDITOR_ID), (AUTHOR, AUTHOR_ID)):
            status, _, _ = self.post(client, nonce_for(client, user_id))
            self.assertEqual(status, 403)
            self.assertEqual(read_option(), FILLED)

    def test_admin_without_a_right_nonce_is_refused(self):
        other = nonce_for(ADMIN, 1, "general-options")
        for nonce in (None, "", "0000000000", other):
            with self.subTest(nonce=nonce):
                status, _, _ = self.post(ADMIN, nonce)
                self.assertEqual(status, 403)
                self.assertEqual(read_option(), FILLED)

    def test_visitor_cannot_save(self):
        status, _, _ = self.post(Client(), "0000000000")
        self.assertIn(status, (302, 403))
        self.assertEqual(read_option(), FILLED)

    def test_rest_settings_neither_shows_nor_changes_the_option(self):
        nonce = ADMIN.get("/wp-admin/admin-ajax.php?action=rest-nonce")
        headers = {"X-WP-Nonce": nonce, "Content-Type": "application/json"}
        route = "/?rest_route=/wp/v2/settings"
        status, body, _ = ADMIN.request(route, headers=headers)
        self.assertEqual(status, 200)
        self.assertIn("title", json.loads(body))
        self.assertNotIn("mude_pengaturan", body)
        payload = json.dumps({"mude_pengaturan": self.ATTACK}).encode()
        ADMIN.request(route, payload, headers)
        self.assertEqual(read_option(), FILLED)
        status, body, _ = Client().request(route)
        self.assertEqual(status, 401)
        self.assertNotIn("Uji", body)


if __name__ == "__main__":
    unittest.main(verbosity=2)
