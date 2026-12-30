"""TASK-025: language URLs, translated slugs, language switcher, no language cookie and no redirect
by the language of the browser. Runs against a running site on which "Impor isi awal" is complete.

    bin/start.sh                      # then run the import in wp-admin
    python3 tests/languages/test_languages.py

Another instance: COMPOSE_PROJECT_NAME=mude-second MUDE_URL=http://localhost:8089 python3 ...

The class Artikel creates two temporary articles through bin/wp.sh and deletes them by ID.
The class Pengaturan changes Polylang settings and the import records, deactivates mude-core, and
restores all of it. It runs only with MUDE_ALLOW_DEACTIVATE=1: use it on your own instance, never on
a shared one.
"""

import base64
import http.cookiejar
import os
import re
import secrets
import shlex
import subprocess
import unittest
import urllib.error
import urllib.parse
import urllib.request
from html.parser import HTMLParser
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
URL = os.environ.get("MUDE_URL", "http://localhost:8088").rstrip("/")
LANGUAGES = ("id", "de", "en")
HOMES = {"id": "/", "de": "/de/", "en": "/en/"}
# The Accept-Language header of a browser that prefers another language than the page.
OTHER = {"id": "de-DE,de;q=0.9", "de": "en-GB,en;q=0.9", "en": "de-DE,de;q=0.9,id;q=0.8"}

# The slug table of the contract: key => paths in id, de, en.
PAGES = {
    "home": ("/", "/de/", "/en/"),
    "about": ("/tentang/", "/de/ueber-uns/", "/en/about-us/"),
    "foundations": ("/landasan/", "/de/grundlagen/", "/en/foundations/"),
    "history": ("/sejarah/", "/de/geschichte/", "/en/history/"),
    "board": ("/pengurus/", "/de/vorstand/", "/en/board/"),
    "programme": ("/program-galeri/", "/de/programm-galerie/", "/en/programme-gallery/"),
    "contact": ("/kontak/", "/de/kontakt/", "/en/contact/"),
    "legal-notice": ("/informasi-hukum/", "/de/impressum/", "/en/legal-notice/"),
    "privacy": ("/privasi/", "/de/datenschutz/", "/en/privacy/"),
}


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args):
        return None


OPENER = urllib.request.build_opener(NoRedirect)


def get(path, **headers):
    """Returns status, body and headers. Redirects are not followed, no cookie is kept."""
    request = urllib.request.Request(path if path.startswith("http") else URL + path,
                                     headers={name.replace("_", "-"): value for name, value in headers.items()})
    try:
        with OPENER.open(request, timeout=120) as response:
            return response.status, response.read().decode(), response.headers
    except urllib.error.HTTPError as error:
        return error.code, error.read().decode(), error.headers


class Head(HTMLParser):
    """The language of the document, the language switcher, hreflang and canonical links."""

    def __init__(self, html):
        super().__init__()
        self.lang = None
        self.switcher, self.current = {}, []
        self.hreflang, self.canonical = [], []
        self._in_switcher = False
        self.feed(html)

    def handle_starttag(self, tag, attrs):
        a = dict(attrs)
        if tag == "html":
            self.lang = a.get("lang")
        elif tag == "div" and a.get("class") == "lang":
            self._in_switcher = True
        elif tag == "a" and self._in_switcher:
            self.switcher[a["hreflang"]] = a["href"]
            if a.get("aria-current") == "true":
                self.current.append(a["hreflang"])
        elif tag == "link" and a.get("rel") == "alternate" and "hreflang" in a:
            self.hreflang.append((a["hreflang"], a["href"]))
        elif tag == "link" and a.get("rel") == "canonical":
            self.canonical.append(a["href"])

    def handle_endtag(self, tag):
        if tag == "div":
            self._in_switcher = False


def all_pages():
    for key, paths in PAGES.items():
        for language, path in zip(LANGUAGES, paths):
            yield key, language, path


def setUpModule():
    status, _, _ = get("/de/ueber-uns/")
    if status != 200:
        raise RuntimeError(f"{URL}/de/ueber-uns/ answers {status}: run \"Impor isi awal\" on this site first")


class Halaman(unittest.TestCase):
    """The nine pages in three languages, as the import creates them."""

    @classmethod
    def setUpClass(cls):
        cls.answers = {path: get(path, Accept_Language=OTHER[language]) for _, language, path in all_pages()}

    def test_every_address_answers_without_redirect_cookie_or_regard_to_the_browser(self):
        for _, language, path in all_pages():
            with self.subTest(path):
                status, body, headers = self.answers[path]
                self.assertEqual(status, 200)
                self.assertIsNone(headers.get("Set-Cookie"))
                self.assertEqual(Head(body).lang, language)

    def test_the_switcher_leads_to_the_same_page(self):
        for key, language, path in all_pages():
            with self.subTest(path):
                head = Head(self.answers[path][1])
                self.assertEqual(head.switcher, {code: URL + other for code, other in zip(LANGUAGES, PAGES[key])})
                self.assertEqual(head.current, [language])

    def test_hreflang_and_canonical_name_the_same_addresses(self):
        for key, _, path in all_pages():
            with self.subTest(path):
                head = Head(self.answers[path][1])
                self.assertEqual(sorted(head.hreflang), sorted((code, URL + other) for code, other in zip(LANGUAGES, PAGES[key])))
                self.assertEqual(head.canonical, [URL + path])

    def test_the_sitemaps_list_every_address_under_its_language(self):
        status, index, _ = get("/wp-sitemap.xml")
        self.assertEqual(status, 200)
        listed = {code: [] for code in LANGUAGES}
        for sitemap in re.findall(r"<loc>(.*?)</loc>", index):
            if "posts-page" not in sitemap:
                continue
            path = sitemap[len(URL):]
            language = next((code for code in ("de", "en") if path.startswith(f"/{code}/")), "id")
            status, body, headers = get(sitemap)
            self.assertEqual(status, 200, sitemap)
            self.assertIsNone(headers.get("Set-Cookie"))
            listed[language] += re.findall(r"<loc>(.*?)</loc>", body)
        for number, language in enumerate(LANGUAGES):
            with self.subTest(language):
                for paths in PAGES.values():
                    self.assertEqual(listed[language].count(URL + paths[number]), 1, paths[number])
                for address in listed[language]:
                    other = [code for code in ("de", "en") if address.startswith(f"{URL}/{code}/")]
                    self.assertEqual(other, [] if language == "id" else [language], address)

    def test_a_language_cookie_from_elsewhere_changes_nothing(self):
        for path, language, cookie in (("/", "id", "de"), ("/de/", "de", "id"), ("/en/about-us/", "en", "de")):
            with self.subTest(path, cookie=cookie):
                status, body, _ = get(path, Cookie=f"pll_language={cookie}", Accept_Language=OTHER[language])
                self.assertEqual((status, Head(body).lang), (200, language))

    def test_the_long_front_page_addresses_lead_to_the_short_ones(self):
        for long, short in (("/beranda/", "/"), ("/de/startseite/", "/de/"), ("/en/home/", "/en/")):
            with self.subTest(long):
                status, _, headers = get(long)
                self.assertEqual((status, headers.get("Location")), (301, URL + short))
                self.assertIsNone(headers.get("Set-Cookie"))

    def test_a_query_string_keeps_the_language_of_the_address(self):
        for language, path, other in (("id", "/tentang/", "de"), ("de", "/de/ueber-uns/", "en"), ("en", "/en/about-us/", "id")):
            with self.subTest(path):
                status, body, headers = get(f"{path}?utm_source=test&lang={other}", Accept_Language=OTHER[language])
                head = Head(body)
                self.assertEqual((status, head.lang, head.current), (200, language, [language]))
                self.assertEqual(head.canonical, [URL + path])
                self.assertIsNone(headers.get("Set-Cookie"))

    def test_a_missing_slash_stays_in_the_language(self):
        for path in ("/tentang", "/de", "/de/ueber-uns", "/en", "/en/about-us"):
            with self.subTest(path):
                status, _, headers = get(path, Accept_Language="de-DE,de;q=0.9", Cookie="pll_language=de")
                self.assertEqual((status, headers.get("Location")), (301, URL + path + "/"))
                self.assertIsNone(headers.get("Set-Cookie"))

    def test_no_language_cookie_on_answers_that_are_not_pages(self):
        for path in ("/wp-json/wp/v2/pages?lang=de", "/wp-admin/admin-ajax.php?action=test25&lang=de",
                     "/robots.txt", "/wp-sitemap.xml", "/de/feed/", "/wp-admin/", "/wp-login.php?lang=de"):
            with self.subTest(path):
                _, _, headers = get(path, Accept_Language="de-DE,de;q=0.9")
                # wp-login.php sets the test cookie of WordPress, which says nothing about a language.
                cookies = [value.split("=")[0] for value in headers.get_all("Set-Cookie") or []]
                self.assertEqual([name for name in cookies if name != "wordpress_test_cookie"], [])

    def test_an_unknown_address_offers_the_home_pages(self):
        for language, path in (("id", "/tidak-ada-025/"), ("de", "/de/tidak-ada-025/"), ("en", "/en/tidak-ada-025/")):
            with self.subTest(path):
                status, body, headers = get(path, Accept_Language=OTHER[language])
                head = Head(body)
                self.assertEqual(status, 404)
                self.assertIsNone(headers.get("Set-Cookie"))
                self.assertEqual(head.lang, language)
                self.assertEqual(head.switcher, {code: URL + home for code, home in HOMES.items()})
                self.assertEqual(head.current, [language])
                self.assertEqual(head.hreflang, [])


def wp(*arguments):
    command = shlex.split(os.environ.get("MUDE_WP", str(ROOT / "bin/wp.sh")))
    done = subprocess.run(command + list(arguments), capture_output=True, text=True, timeout=600)
    if done.returncode:
        raise RuntimeError(done.stderr or done.stdout)
    return done.stdout.strip()


def php(code):
    return wp("eval", code)


class Artikel(unittest.TestCase):
    """Articles with a missing translation: none for English, or a German draft (ADR-007: the fallback
    template)."""

    @classmethod
    def setUpClass(cls):
        tag = "test25" + secrets.token_hex(3)
        cls.ids = []
        cls.addClassCleanup(cls.remove)
        for language in ("id", "de"):
            cls.ids.append(int(php(
                f"$id = wp_insert_post( array( 'post_status' => 'publish', 'post_title' => 'Artikel {language}',"
                f" 'post_name' => '{tag}-{language}', 'post_content' => 'Isi' ) );"
                f" pll_set_post_language( $id, '{language}' ); echo $id;"
            )))
        php(f"pll_save_post_translations( array( 'id' => {cls.ids[0]}, 'de' => {cls.ids[1]} ) );")
        cls.paths = {"id": f"/{tag}-id/", "de": f"/de/{tag}-de/"}
        for language, status in (("id", "publish"), ("de", "draft")):
            cls.ids.append(int(php(
                f"$id = wp_insert_post( array( 'post_status' => '{status}', 'post_title' => 'Draf {language}',"
                f" 'post_name' => '{tag}-draf-{language}', 'post_content' => 'Isi' ) );"
                f" pll_set_post_language( $id, '{language}' ); echo $id;"
            )))
        php(f"pll_save_post_translations( array( 'id' => {cls.ids[2]}, 'de' => {cls.ids[3]} ) );")
        cls.draft_original = f"/{tag}-draf-id/"
        cls.draft = f"/de/{tag}-draf-de/"

    @classmethod
    def remove(cls):
        for post in cls.ids:
            php(f"wp_delete_post( {post}, true );")

    def test_switcher_and_hreflang_of_an_article(self):
        for language, path in self.paths.items():
            with self.subTest(path):
                status, body, headers = get(path, Accept_Language=OTHER[language])
                head = Head(body)
                self.assertEqual((status, head.lang), (200, language))
                self.assertIsNone(headers.get("Set-Cookie"))
                self.assertEqual(head.switcher, {
                    "id": URL + self.paths["id"], "de": URL + self.paths["de"], "en": URL + "/en/",
                })
                self.assertEqual(sorted(head.hreflang), [("de", URL + self.paths["de"]), ("id", URL + self.paths["id"])])


    def test_a_draft_translation_counts_as_missing(self):
        status, body, _ = get(self.draft_original)
        head = Head(body)
        self.assertEqual(status, 200)
        self.assertEqual(head.switcher, {"id": URL + self.draft_original, "de": URL + "/de/", "en": URL + "/en/"})
        self.assertEqual(head.hreflang, [])
        self.assertEqual(get(self.draft)[0], 404)


def secret(name):
    if os.environ.get(name):
        return os.environ[name]
    lines = (ROOT / ".env").read_text().splitlines()
    return [line.split("=", 1)[1] for line in lines if line.startswith(name + "=")][-1]


class Browser:
    """A signed-in browser without JavaScript."""

    def __init__(self, user):
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        self.request("/wp-login.php")
        self.request("/wp-login.php", {
            "log": user, "pwd": secret(f"MUDE_{user.upper()}_PASSWORD"), "wp-submit": "Log In", "testcookie": "1",
        })

    def request(self, path, data=None):
        body = urllib.parse.urlencode(data).encode() if data is not None else None
        with self.opener.open(URL + path, body, timeout=300) as response:
            return response.read().decode()


SCREEN = "/wp-admin/tools.php?page=mude_import"
NOTICE = "Alamat bahasa situs (/, /de/, /en/) tidak diatur dengan benar."
FRONT = "The front page URL contains the language code instead of the page name or page id"
DIRECTORY = "Hide URL language information for default language"
DETECT = "Detect browser language"


def text(html):
    """The text of the notices and paragraphs of a wp-admin screen, without the intro of the import."""
    notices = re.findall(r'<div class="notice notice-error[^>]*>(.*?)</div>', html, re.S)
    return re.sub(r"\s+", " ", re.sub(r"<[^>]+>", "", " ".join(notices))).replace("&quot;", '"')


def settings(**values):
    """Sets Polylang options."""
    code = "".join(f"PLL()->options['{name}'] = {'true' if value else 'false'};" for name, value in values.items())
    php(code + "PLL()->model->clean_languages_cache();")


@unittest.skipUnless(os.environ.get("MUDE_ALLOW_DEACTIVATE") == "1", "set MUDE_ALLOW_DEACTIVATE=1 on your own instance")
class Pengaturan(unittest.TestCase):
    """The site of the association has no bin/docker/configure.php: the import screen has to say what is wrong."""

    @classmethod
    def setUpClass(cls):
        if php("echo isset( get_option( 'mude_import' )['done'] ) ? 1 : 0;") != "1":
            raise RuntimeError("the import of this site is not complete")
        cls.admin = Browser("admin")

    def keep(self):
        """Restores the import records, the front page and the settings after the test."""
        stored = php("echo base64_encode( serialize( array( get_option( 'mude_import' ), get_option( 'show_on_front' ),"
                     " get_option( 'page_on_front' ) ) ) );")
        self.addCleanup(php, (
            f"list( $records, $show, $front ) = unserialize( base64_decode( '{stored}' ) );"
            " update_option( 'mude_import', $records, false ); update_option( 'show_on_front', $show );"
            " update_option( 'page_on_front', $front );"
            " PLL()->options['redirect_lang'] = true; PLL()->options['hide_default'] = true;"
            " PLL()->options['browser'] = false; PLL()->model->clean_languages_cache();"
        ))

    def test_before_the_import_the_screen_names_the_wrong_settings_and_changes_nothing(self):
        self.keep()
        php("delete_option( 'mude_import' );")
        settings(hide_default=False, browser=True, redirect_lang=False)
        screen = self.admin.request(SCREEN)
        said = text(screen)
        self.assertIn("Tidak ada yang diubah.", said)
        self.assertIn(DIRECTORY, said)
        self.assertIn(DETECT, said)
        # Polylang shows this box only with a static front page, so the import ticks it itself.
        self.assertNotIn(FRONT, said)
        self.assertNotIn(NOTICE, said)
        self.assertRegex(screen, r'<input type="submit"[^>]*value="Impor isi awal"[^>]*disabled')

    def test_the_screen_names_each_other_wrong_setting(self):
        self.keep()
        structure = php("echo get_option( 'permalink_structure' );")
        self.addCleanup(php, f"update_option( 'permalink_structure', '{structure}' );"
                             " PLL()->model->languages->update_default( 'id' ); PLL()->options['rewrite'] = true;"
                             " PLL()->model->clean_languages_cache();")
        php("delete_option( 'mude_import' );")
        for code, sentence in (
            ("update_option( 'permalink_structure', '' );", '"Nama tulisan" (Post name)'),
            ("PLL()->model->languages->update_default( 'de' );", "Jadikan bahasa Indonesia (id) bahasa utama"),
            ("PLL()->options['rewrite'] = false;", "Remove /language/ in pretty permalinks"),
        ):
            with self.subTest(sentence):
                php(code + "PLL()->model->clean_languages_cache();")
                screen = self.admin.request(SCREEN)
                self.assertIn(sentence, text(screen).replace("&gt;", ">"))
                self.assertRegex(screen, r'<input type="submit"[^>]*value="Impor isi awal"[^>]*disabled')
                php(f"update_option( 'permalink_structure', '{structure}' );"
                    " PLL()->model->languages->update_default( 'id' ); PLL()->options['rewrite'] = true;"
                    " PLL()->model->clean_languages_cache();")

    def test_the_import_gives_the_front_pages_their_short_addresses(self):
        self.keep()
        # As on a new Polylang: the box is off and there is no static front page yet.
        php("$records = get_option( 'mude_import' ); unset( $records['done'], $records['front-page'] );"
            " update_option( 'mude_import', $records, false );"
            " update_option( 'show_on_front', 'posts' ); update_option( 'page_on_front', 0 );")
        settings(redirect_lang=False)
        screen = self.admin.request(SCREEN)
        nonce = re.search(r'value="mude_core_import">.*?name="_wpnonce" value="(\w+)"', screen, re.S)[1]
        self.assertIn("Impor selesai.", self.admin.request("/wp-admin/admin-post.php",
                                                           {"action": "mude_core_import", "_wpnonce": nonce}))
        for path in HOMES.values():
            with self.subTest(path):
                self.assertEqual(get(path)[0], 200)
        self.assertEqual(php("echo PLL()->options['redirect_lang'] ? 1 : 0;"), "1")

    def test_a_wrong_setting_after_the_import_is_shown_to_administrators_only(self):
        self.assertNotIn(NOTICE, self.admin.request("/wp-admin/index.php"))
        self.keep()
        settings(redirect_lang=False, browser=True)
        for path in ("/wp-admin/index.php", SCREEN):
            with self.subTest(path):
                said = text(self.admin.request(path))
                self.assertEqual(said.count(NOTICE), 1)
                self.assertIn(FRONT, said)
                self.assertIn(DETECT, said)
        self.assertNotIn(NOTICE, Browser("editor").request("/wp-admin/index.php"))

    def test_no_language_cookie_without_the_plugin(self):
        # A page cache makes Polylang set its cookie by JavaScript instead of by a header.
        cache = base64.b64encode(b"<?php add_filter( 'pll_is_cache_active', '__return_true' );").decode()
        file = "WPMU_PLUGIN_DIR . '/mude-test-languages.php'"
        self.addCleanup(wp, "plugin", "activate", "mude-core")
        self.addCleanup(php, f"@unlink( {file} );")
        wp("plugin", "deactivate", "mude-core")
        for cached in (False, True):
            if cached:
                php(f"wp_mkdir_p( WPMU_PLUGIN_DIR ); file_put_contents( {file}, base64_decode( '{cache}' ) );")
            for language, path in (("id", "/"), ("de", "/de/"), ("en", "/en/about-us/"), ("de", "/de/ueber-uns/")):
                with self.subTest(path, cached=cached):
                    status, body, headers = get(path, Accept_Language=OTHER[language])
                    self.assertEqual((status, Head(body).lang), (200, language))
                    self.assertIsNone(headers.get("Set-Cookie"))
                    self.assertNotIn("document.cookie", body)
                    self.assertNotIn("pll_language", body)


if __name__ == "__main__":
    unittest.main()
