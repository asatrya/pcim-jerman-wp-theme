"""TASK-013 and TASK-015: settings for the term of office, legal data and channel links,
tested against a running site.

    bin/start.sh
    python3 tests/settings/test_settings.py

Another instance: COMPOSE_PROJECT_NAME=mude-second MUDE_URL=http://localhost:8089 python3 ...
The passwords come from the environment or .env. The option mude_settings is put back as it
was, and the temporary pages and Author account are removed. The channel link tests need the
imported pages of the site.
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
SCREEN = "/wp-admin/options-general.php?page=mude_settings"
WARNING_ID = 'id="mude-legal-data-missing"'
REJECTED = "Masa khidmat tidak diubah"
INSTAGRAM = "https://www.instagram.com/pcim_jermanraya/"
YOUTUBE = "https://www.youtube.com/@PCIMJermanRaya"
SUBSTACK = "https://muhammadiyahjerman.substack.com"
DEFAULT_LINKS = {"instagram": INSTAGRAM, "youtube": YOUTUBE, "substack": SUBSTACK}
LANGUAGES = ("id", "de", "en")

EMPTY_TEXT = {"id": "", "de": "", "en": ""}
EMPTY = {
    "term_of_office": "",
    "board_members": "",
    "register_court": "",
    "register_number": "",
    "content_responsible": "",
    "privacy": EMPTY_TEXT,
    **DEFAULT_LINKS,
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
    "term_of_office": "2025–2027",
    "board_members": "Test Satu\nTest Dua",
    "register_court": "Test-Gericht",
    "register_number": "TEST 0",
    "content_responsible": "Test Tiga\nTest-Strasse 0",
    "privacy": {"id": "Test privasi", "de": "Test Datenschutz", "en": "Test privacy"},
    "instagram": "https://www.instagram.com/test_old/",
    "youtube": "https://www.youtube.com/@TestOld",
    "substack": "https://test-old.example.com",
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
    php(f"update_option( 'mude_settings', {literal(value)} );")


def delete_option():
    php("delete_option( 'mude_settings' );")


def read_option():
    """The stored option, or None when it does not exist."""
    return php("return get_option( 'mude_settings', null );")


def read_functions():
    return php(
        "return array( mude_core_settings(), mude_core_term(), mude_core_term( 'start' ) );"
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
    return f"mude_settings[{key}]" + (f"[{lang}]" if lang else "")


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


def nonce_for(client, user_id, action="mude_settings-options"):
    """A valid nonce for the session of this client, also when its screens never print one."""
    name, value = client.cookie("wordpress_logged_in_")
    return php(
        f"$_COOKIE[{literal(name)}] = {literal(value)};"
        f" wp_set_current_user( {int(user_id)} ); return wp_create_nonce( {literal(action)} );"
    )


def warning(html):
    match = re.search(r'<div class="notice notice-warning" ' + WARNING_ID + r".*?</div>", html, re.S)
    return match.group(0) if match else None


class Links(HTMLParser):
    """The links of a page: (area, class, href, text). The area is nav, join, footer, main or ''."""

    AREAS = {"nav": "nav", "aside": "join", "footer": "footer", "main": "main"}

    def __init__(self, html):
        super().__init__()
        self.links = []
        self._area = ""
        self._link = None
        self.feed(html)

    def handle_starttag(self, tag, attrs):
        attrs = dict(attrs)
        if tag in self.AREAS:
            self._area = self.AREAS[tag]
        elif tag == "a":
            self._link = [self._area, attrs.get("class") or "", attrs.get("href") or "", ""]

    def handle_data(self, data):
        if self._link:
            self._link[3] += data

    def handle_endtag(self, tag):
        if tag == "a" and self._link:
            self.links.append(tuple(self._link))
            self._link = None
        elif tag in self.AREAS:
            self._area = ""


def add_page(title, content):
    """A temporary published page. Returns its ID; it is deleted after the tests."""
    page = {
        "post_type": "page",
        "post_status": "publish",
        "post_title": title,
        "post_name": title.lower().replace(" ", "-"),
        "post_content": content,
    }
    page_id = int(php(f"return wp_insert_post( wp_slash( {literal(page)} ) );"))
    unittest.addModuleCleanup(php, f"return (bool) wp_delete_post( {page_id}, true );")
    return page_id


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
    author, secret = f"testt013_{tag}", secrets.token_hex(16)
    user = {"user_login": author, "user_pass": secret, "user_email": f"{author}@example.com", "role": "author"}
    AUTHOR_ID = int(php(f"return wp_insert_user( {literal(user)} );"))
    unittest.addModuleCleanup(
        php, f"require_once ABSPATH . 'wp-admin/includes/user.php'; return wp_delete_user( {AUTHOR_ID} );"
    )

    PAGE_ID = add_page(
        f"Test T013 {tag}", '<p>PENUH=[mude_term_of_office] AWAL=[mude_term_of_office part="start"] SELESAI</p>'
    )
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
        screen = save(ADMIN, {"term_of_office": "2027-2029"})
        self.assertNotIn(REJECTED, screen)
        self.assertEqual(Form(screen).fields[field("term_of_office")], "2027–2029")
        self.assertEqual(read_option()["term_of_office"], "2027–2029")
        self.assertEqual(read_functions()[1:], ["2027–2029", "2027"])
        self.assertEqual(term_on_site(), [("2027–2029", "2027")] * 2)

    def test_accepted_spellings_are_stored_with_an_en_dash(self):
        for typed in ("2031-2033", "2031–2033", "  2031 - 2033  ", "2031 – 2033"):
            with self.subTest(typed=typed):
                set_option(FILLED)
                self.assertNotIn(REJECTED, save(ADMIN, {"term_of_office": typed}))
                self.assertEqual(read_option()["term_of_office"], "2031–2033")

    def test_invalid_terms_keep_the_old_value_and_say_so(self):
        for typed in ("2029-2027", "2027-2027", "2027-29", "2027", "2027-2029 x", "Periode 2027-2029",
                      "２０２７-２０２９", "٢٠٢٧-٢٠٢٩", "2027—2029", "2027-2029-2031",
                      "<b>2027-2029</b>", "<script>alert(1)</script>", ""):
            with self.subTest(typed=typed):
                set_option(FILLED)
                screen = save(ADMIN, {"term_of_office": typed, "register_number": "TEST 1"})
                self.assertIn(REJECTED, screen)
                self.assertNotIn("<script>alert(1)", screen)
                stored = read_option()
                self.assertEqual(stored["term_of_office"], "2025–2027")
                self.assertEqual(stored["register_number"], "TEST 1", "the other fields are saved")

    def test_first_save_creates_the_option(self):
        delete_option()
        screen = save(ADMIN, {"term_of_office": "2025-2027", "register_number": "TEST 2"})
        self.assertNotIn(REJECTED, screen)
        self.assertEqual(read_option(), {**EMPTY, "term_of_office": "2025–2027", "register_number": "TEST 2"})

    def test_first_save_with_an_invalid_term_reports_it_once(self):
        delete_option()
        screen = save(ADMIN, {"term_of_office": "2027-2025"})
        self.assertEqual(screen.count(REJECTED), 1)
        self.assertEqual(read_option()["term_of_office"], "")

    def test_unset_term_shows_neither_a_value_nor_the_raw_shortcode(self):
        delete_option()
        self.assertEqual(read_functions(), [EMPTY, "", ""])
        self.assertEqual(term_on_site(), [("", "")] * 2)

    def test_damaged_option_still_gives_every_key(self):
        for stored in ("rusak", {"term_of_office": ["x"], "board_members": {"a": "b"}, "privacy": "x"}):
            with self.subTest(stored=stored):
                set_option(stored)
                self.assertEqual(read_functions(), [EMPTY, "", ""])
                ADMIN.get(SCREEN)


class LegalData(unittest.TestCase):
    def setUp(self):
        set_option(FILLED)

    def test_html_and_script_are_removed_on_save(self):
        hostile = 'Test </textarea><script>alert(1)</script><img src=x onerror=alert(2)> "kutip"'
        keys = ("board_members", "register_court", "register_number", "content_responsible")
        screen = save(ADMIN, {**{key: hostile for key in keys}, "privacy": dict.fromkeys(EMPTY_TEXT, hostile)})
        stored = read_option()
        for value in [stored[key] for key in keys] + list(stored["privacy"].values()):
            self.assertEqual(value, 'Test  "kutip"')
        self.assertNotIn("<script>alert", screen)
        self.assertNotIn("onerror=", screen)

    def test_hostile_stored_values_are_escaped_on_the_screen(self):
        hostile = '"></textarea><script>alert(3)</script>'
        set_option({**FILLED, "term_of_office": hostile, "board_members": hostile})
        screen = ADMIN.get(SCREEN)
        self.assertNotIn("<script>alert(3)", screen)
        fields = Form(screen).fields
        self.assertEqual(fields[field("board_members")], hostile)
        self.assertEqual(fields[field("term_of_office")], "")

    def test_quotes_backslashes_umlauts_and_line_breaks_survive(self):
        text = 'Müller & O\'Test "A" \\ B\nBaris dua'
        for _ in range(2):  # a second save of the shown form must not add escapes
            save(ADMIN, {"board_members": text} if _ == 0 else {})
            self.assertEqual(read_option()["board_members"].replace("\r\n", "\n"), text)

    def test_a_field_that_is_not_sent_keeps_its_value(self):
        nonce = Form(ADMIN.get(SCREEN)).fields["_wpnonce"]
        status, _, _ = ADMIN.request("/wp-admin/options.php", {
            "option_page": "mude_settings", "action": "update", "_wpnonce": nonce,
            field("privacy", "de"): "Neu", "_wp_http_referer": SCREEN,
        })
        self.assertEqual(status, 302)
        self.assertEqual(read_option(), {**FILLED, "privacy": {**FILLED["privacy"], "de": "Neu"}})


def site_pages():
    """URLs of the imported home, About and Contact pages: {key: {language: url}}."""
    return php(
        "$out = array(); foreach ( array( 'home', 'about', 'contact' ) as $key ) {"
        " foreach ( mude_pages()[ $key ] ?? array() as $language => $id ) {"
        " $out[ $key ][ $language ] = get_permalink( $id ); } } return $out;"
    )


class ChannelLinks(unittest.TestCase):
    """What visitors see on the imported pages."""

    CARD = {
        "id": "Ikuti @test_new",
        "de": "@test_new folgen",
        "en": "Follow @test_new",
    }
    NEWSLETTER = {
        "id": "Newsletter di Substack",
        "de": "Newsletter auf Substack",
        "en": "Newsletter on Substack",
    }
    NEWS = {"id": "Berita", "de": "Aktuelles", "en": "News"}

    @classmethod
    def setUpClass(cls):
        cls.pages = site_pages()
        missing = [f"{key} ({language})" for key in ("home", "about", "contact") for language in LANGUAGES
                   if not (cls.pages or {}).get(key, {}).get(language)]
        if missing:
            raise unittest.SkipTest("the pages of the site are not imported: " + ", ".join(missing))

    def links(self, key, language, area):
        html = Client().get(self.pages[key][language])
        return [link[1:] for link in Links(html).links if link[0] == area]

    def external(self, key, language, area):
        return [link for link in self.links(key, language, area)
                if link[1].startswith("http") and not link[1].startswith(URL)]

    def check_site(self, instagram, youtube, substack, account_ig, account_yt, card):
        for language in LANGUAGES:
            with self.subTest(language=language):
                news = [(href, text) for _, href, text in self.external("home", language, "nav")]
                self.assertEqual(news, [(substack, self.NEWS[language])])

                footer = [(href, text) for _, href, text in self.external("about", language, "footer")]
                self.assertEqual(footer, [(instagram, "Instagram"), (youtube, "YouTube"), (substack, "Newsletter")])

                home = self.external("home", language, "main")
                self.assertEqual(home, [
                    ("btn ig", instagram, "Instagram"),
                    ("btn yt", youtube, "YouTube"),
                    ("btn nl", substack, "Newsletter"),
                    ("ig", instagram, "Instagram" + card[language]),
                    ("yt", youtube, "YouTube" + {"id": "Tonton kajian kami", "de": "Unsere Vorträge ansehen",
                                                 "en": "Watch our lectures"}[language]),
                    ("nl", substack, "Newsletter" + {"id": "Berlangganan di Substack", "de": "Auf Substack abonnieren",
                                                     "en": "Subscribe on Substack"}[language]),
                ])

                strip = [(href, text) for _, href, text in self.external("about", language, "join")]
                self.assertEqual(strip, [(instagram, "Instagram" + account_ig), (youtube, "YouTube" + account_yt),
                                         (substack, "NewsletterSubstack")])

                contact = [(href, text) for _, href, text in self.external("contact", language, "main")]
                self.assertEqual(contact, [(instagram, "Instagram " + account_ig), (youtube, "YouTube " + account_yt),
                                           (substack, self.NEWSLETTER[language])])

    def check_default_site(self):
        self.check_site(INSTAGRAM, YOUTUBE, SUBSTACK, "@pcim_jermanraya", "@PCIMJermanRaya", {
            "id": "Ikuti @pcim_jermanraya",
            "de": "@pcim_jermanraya folgen",
            "en": "Follow @pcim_jermanraya",
        })

    def test_defaults_while_nothing_is_saved(self):
        delete_option()
        fields = Form(ADMIN.get(SCREEN)).fields
        self.assertEqual({key: fields[field(key)] for key in DEFAULT_LINKS}, DEFAULT_LINKS)
        self.check_default_site()

    def test_one_save_changes_every_place_in_three_languages(self):
        set_option(EMPTY)
        contact = "return get_post( mude_pages()['contact']['id'] )->post_content;"
        stored = php(contact)
        save(ADMIN, {
            "instagram": "https://www.instagram.com/test_new/",
            "youtube": "https://www.youtube.com/@TestChannelNew",
            "substack": "https://test-new.substack.com",
        })
        self.check_site("https://www.instagram.com/test_new/", "https://www.youtube.com/@TestChannelNew",
                        "https://test-new.substack.com", "@test_new", "@TestChannelNew", self.CARD)
        for url in (url for languages in self.pages.values() for url in languages.values()):
            html = Client().get(url)
            for old in ("pcim_jermanraya", "PCIMJermanRaya", "muhammadiyahjerman.substack.com"):
                self.assertNotIn(old, html, url)
        self.assertEqual(php(contact), stored, "the page content is not changed")

        save(ADMIN, dict.fromkeys(DEFAULT_LINKS, ""))
        self.check_default_site()

    def test_other_links_in_page_content_stay_as_written(self):
        content = (
            '<p><a href="https://muhammadiyahjerman.substack.com/p/test-article">Artikel @pcim_jermanraya</a></p>'
            '<p><a href="https://www.instagram.com/p/test/">Foto @pcim_jermanraya</a> @pcim_jermanraya</p>'
            '<p><a href="https://www.instagram.com/pcim_jermanraya">IG @pcim_jermanraya</a></p>'
            '<p><a href="https://www.youtube.com/@PCIMJermanRaya/"><strong>@PCIMJermanRaya</strong> di YouTube</a></p>'
            '<p><a href="https://muhammadiyahjerman.substack.com/">Langganan</a></p>'
        )
        page_id = add_page(f"Test T015 {secrets.token_hex(4)}", content)
        set_option({**FILLED, "instagram": "https://www.instagram.com/test_new/",
                    "youtube": "https://www.youtube.com/@TestChannelNew", "substack": "https://test-new.substack.com"})
        html = json.loads(Client().get(f"/?rest_route=/wp/v2/pages/{page_id}"))["content"]["rendered"]
        self.assertEqual([(href, text) for _, _, href, text in Links(html).links], [
            ("https://muhammadiyahjerman.substack.com/p/test-article", "Artikel @pcim_jermanraya"),
            ("https://www.instagram.com/p/test/", "Foto @pcim_jermanraya"),
            ("https://www.instagram.com/test_new/", "IG @test_new"),
            ("https://www.youtube.com/@TestChannelNew", "@TestChannelNew di YouTube"),
            ("https://test-new.substack.com", "Langganan"),
        ])
        self.assertIn("</a> @pcim_jermanraya</p>", html, "text outside a link stays")
        self.assertIn("<strong>@TestChannelNew</strong>", html)

    def test_hostile_stored_values_never_reach_a_link(self):
        set_option({**FILLED, "instagram": "javascript:alert(1)",
                    "youtube": '"><script>alert(4)</script>', "substack": ["x"]})
        self.assertEqual({key: read_functions()[0][key] for key in DEFAULT_LINKS}, DEFAULT_LINKS)
        self.check_default_site()
        for url in (url for languages in self.pages.values() for url in languages.values()):
            html = Client().get(url)
            self.assertNotIn("javascript:alert", html)
            self.assertNotIn("alert(4)", html)
        screen = ADMIN.get(SCREEN)
        self.assertNotIn("<script>alert(4)", screen)
        self.assertEqual({key: Form(screen).fields[field(key)] for key in DEFAULT_LINKS}, DEFAULT_LINKS)


class LinkSettings(unittest.TestCase):
    """What the settings screen accepts."""

    def setUp(self):
        set_option(FILLED)

    def test_screen_names_the_links(self):
        screen = ADMIN.get(SCREEN)
        self.assertIn("<h1>Link, masa khidmat, dan data hukum</h1>", screen)
        self.assertIn("Media sosial dan newsletter", screen)
        for key, label in (("instagram", "Instagram"), ("youtube", "YouTube"), ("substack", "Substack")):
            self.assertIn(f'<label for="mude-{key}">{label}</label>', screen)

    def test_pasted_links_are_cleaned(self):
        for typed, kept in (
            (("https://www.instagram.com/test_akun?igsh=MzRlODBiNWFlZA==", "https://youtube.com/@TestChannel?si=abc",
              "https://test.substack.com/?utm_source=share#a"),
             ("https://www.instagram.com/test_akun/", "https://www.youtube.com/@TestChannel", "https://test.substack.com")),
            (("  Instagram.com/test.akun/  ", "m.youtube.com/@Test-Channel.1/", "Berita.Example.org"),
             ("https://www.instagram.com/test.akun/", "https://www.youtube.com/@Test-Channel.1",
              "https://berita.example.org")),
            (("http://instagram.com/test_akun/#x", "http://www.youtube.com/@Test_Channel#x",
              "http://test.example.com/a%C3%BC/"),
             ("https://www.instagram.com/test_akun/", "https://www.youtube.com/@Test_Channel",
              "https://test.example.com/a%C3%BC")),
        ):
            with self.subTest(typed=typed):
                screen = save(ADMIN, dict(zip(DEFAULT_LINKS, typed)))
                self.assertNotIn("tidak diubah", screen)
                stored = read_option()
                self.assertEqual(tuple(stored[key] for key in DEFAULT_LINKS), kept)

    def test_invalid_links_keep_the_old_value_and_say_so(self):
        invalid = {
            "instagram": ("https://www.instagram.com/p/ABC/", "https://www.instagram.com/", "test_akun",
                          "@test_akun", "https://instagram.com.example.org/test", "https://user@instagram.com/test",
                          "https://instagram.com:8080/test", "https://instagram.com/test akun",
                          'https://instagram.com/test"x', "https://instagram.com/<b>", "javascript:alert(1)"),
            "youtube": ("https://www.youtube.com/channel/UC123", "https://www.youtube.com/c/Test",
                        "https://youtu.be/@Test", "https://www.youtube.com/@Test/videos", "https://www.youtube.com/@",
                        "https://www.youtube.com/watch?v=abc", "https://www.youtube.com/@Test'x"),
            "substack": ("test", "ftp://test.substack.com", "https://user:pw@test.substack.com",
                         "https://test.substack.com:443", "https://test.substack.com/<x>",
                         "data:text/html,x", "https://example.org\\@test.substack.com"),
        }
        names = {"instagram": "Instagram", "youtube": "YouTube", "substack": "Substack"}
        for key, values in invalid.items():
            for typed in values:
                with self.subTest(key=key, typed=typed):
                    set_option(FILLED)
                    screen = save(ADMIN, {key: typed, "register_number": "TEST 1"})
                    self.assertIn(f"Link {names[key]} tidak diubah", screen)
                    self.assertEqual(screen.count("tidak diubah"), 1)
                    self.assertEqual(read_option(), {**FILLED, "register_number": "TEST 1"})

    def test_an_empty_field_brings_back_the_default(self):
        screen = save(ADMIN, {"instagram": "", "youtube": "   ", "substack": ""})
        self.assertNotIn("tidak diubah", screen)
        self.assertEqual(read_option(), {**FILLED, **DEFAULT_LINKS})

    def test_first_save_with_an_invalid_link_reports_it_once(self):
        delete_option()
        screen = save(ADMIN, {"instagram": "test_akun"})
        self.assertEqual(screen.count("Link Instagram tidak diubah"), 1)
        self.assertEqual(read_option()["instagram"], INSTAGRAM)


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
        keys = ("board_members", "register_court", "register_number", "content_responsible")
        for key, label in zip(keys, LABELS):
            with self.subTest(key=key):
                set_option({**FILLED, key: " \n "})
                box = warning(ADMIN.get("/wp-admin/index.php"))
                self.assertEqual(re.findall(r"<li>(.*?)</li>", box), [label])

    def test_missing_privacy_language_is_named(self):
        set_option({**FILLED, "privacy": {"id": "Test", "de": "", "en": " "}})
        box = warning(EDITOR.get("/wp-admin/index.php"))
        self.assertEqual(re.findall(r"<li>(.*?)</li>", box), ["Keterangan privasi (Deutsch, English)"])

    def test_term_alone_is_not_legal_data(self):
        set_option({**FILLED, "term_of_office": ""})
        self.assertIsNone(warning(ADMIN.get("/wp-admin/index.php")))


class Access(unittest.TestCase):
    ATTACK = {"term_of_office": "2001-2003", "board_members": "Penyusup"}

    def setUp(self):
        set_option(FILLED)

    def post(self, client, nonce):
        data = {"option_page": "mude_settings", "action": "update", **as_fields(self.ATTACK)}
        if nonce is not None:
            data["_wpnonce"] = nonce
        return client.request("/wp-admin/options.php", data, {"Referer": URL + SCREEN})

    def test_control_a_generated_admin_nonce_is_accepted(self):
        status, _, _ = self.post(ADMIN, nonce_for(ADMIN, 1))
        self.assertEqual(status, 302)
        self.assertEqual(read_option()["board_members"], "Penyusup")

    def test_editor_and_author_cannot_open_the_screen(self):
        for client in (EDITOR, AUTHOR):
            status, body, _ = client.request(SCREEN)
            self.assertEqual(status, 403)
            self.assertNotIn("mude_settings[", body)
        self.assertNotIn("page=mude_settings", EDITOR.get("/wp-admin/index.php"))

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
        self.assertNotIn("mude_settings", body)
        payload = json.dumps({"mude_settings": self.ATTACK}).encode()
        ADMIN.request(route, payload, headers)
        self.assertEqual(read_option(), FILLED)
        status, body, _ = Client().request(route)
        self.assertEqual(status, 401)
        self.assertNotIn("Test", body)


if __name__ == "__main__":
    unittest.main(verbosity=2)
