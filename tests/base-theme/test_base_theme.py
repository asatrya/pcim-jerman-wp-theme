"""TASK-020: header, footer, menu, language switcher and fonts of the theme, against a running site.

    bin/start.sh
    python3 tests/base-theme/test_base_theme.py

Another instance: COMPOSE_PROJECT_NAME=mude-second MUDE_URL=http://localhost:8089 python3 ...

The class Halaman creates temporary pages through bin/wp.sh and deletes them by ID. It is skipped
when the site already has pages with the keys "about" or "history".
The class TanpaPlugin deactivates plugins and activates them again. It runs only with
MUDE_ALLOW_DEACTIVATE=1: use it on your own instance, never on a shared one.
"""

import json
import os
import re
import secrets
import subprocess
import tempfile
import unittest
import urllib.error
import urllib.parse
import urllib.request
from html.parser import HTMLParser
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
URL = os.environ.get("MUDE_URL", "http://localhost:8088").rstrip("/")
THEME = "/wp-content/themes/mude"
HOMES = {"id": "/", "de": "/de/", "en": "/en/"}
BRAND = "Muhammadiyah Deutschland e.V."
INSTAGRAM = "https://www.instagram.com/pcim_jermanraya/"
YOUTUBE = "https://www.youtube.com/@PCIMJermanRaya"
SUBSTACK = "https://muhammadiyahjerman.substack.com"

# Literal values from the prototype (prototype/src/template.html and translations.py).
TEXT = {
    "id": {
        "description": "Profil Muhammadiyah Deutschland e.V. (PCIM Jerman): tentang organisasi, sejarah, pengurus, program dan galeri, serta kontak.",
        "skip": "Langsung ke isi",
        "switcher": "Pilih bahasa",
        "nav_label": "Utama",
        "burger": "Menu",
        "close": "Tutup",
        "emblem": "Lambang Muhammadiyah",
        "newtab": "dibuka di tab baru",
        "nav": ["Beranda", "Tentang", "Sejarah", "Pengurus", "Program & Galeri", "Berita", "Kontak"],
        "footer": ["Tentang", "Program & Galeri", "Pengurus", "Sejarah", "Landasan", "Kontak", "Impressum", "Privasi"],
    },
    "de": {
        "description": "Profil von Muhammadiyah Deutschland e.V. (PCIM Jerman): Verein, Geschichte, Leitung, Programme und Galerie sowie Kontakt.",
        "skip": "Zum Inhalt springen",
        "switcher": "Sprache wählen",
        "nav_label": "Hauptmenü",
        "burger": "Menü",
        "close": "Schließen",
        "emblem": "Emblem der Muhammadiyah",
        "newtab": "öffnet in neuem Tab",
        "nav": ["Startseite", "Über uns", "Geschichte", "Leitung", "Programme & Galerie", "Aktuelles", "Kontakt"],
        "footer": ["Über uns", "Programme & Galerie", "Leitung", "Geschichte", "Grundlagen", "Kontakt", "Impressum", "Datenschutz"],
    },
    "en": {
        "description": "Profile of Muhammadiyah Deutschland e.V. (PCIM Jerman): association, history, leadership, programmes and gallery, and contact.",
        "skip": "Skip to content",
        "switcher": "Choose language",
        "nav_label": "Main menu",
        "burger": "Menu",
        "close": "Close",
        "emblem": "Muhammadiyah emblem",
        "newtab": "opens in a new tab",
        "nav": ["Home", "About us", "History", "Leadership", "Programmes & Gallery", "News", "Contact"],
        "footer": ["About us", "Programmes & Gallery", "Leadership", "History", "Foundations", "Contact", "Impressum", "Privacy"],
    },
}
FONTS = [
    f"{family}-{subset}-{weight}-{style}.woff2"
    for family, weights in (
        ("alegreya-sans", (("400", "italic"), ("400", "normal"), ("500", "normal"), ("700", "normal"))),
        ("el-messiri", (("500", "normal"), ("600", "normal"))),
    )
    for weight, style in weights
    for subset in ("latin", "latin-ext")
]


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None


OPENER = urllib.request.build_opener(NoRedirect)


def get(path):
    """Returns (status, body bytes, headers) without following redirects."""
    try:
        response = OPENER.open(URL + path, timeout=90)
    except urllib.error.HTTPError as error:
        response = error
    with response:
        return response.status, response.read(), response.headers


class Page(HTMLParser):
    """The elements of a page as (tag, attributes, ancestors, own text)."""

    VOID = {"meta", "link", "br", "img", "input", "hr", "source", "path", "rect", "circle", "stop"}

    def __init__(self, path):
        super().__init__()
        status, body, self.headers = get(path)
        if status != 200:
            raise AssertionError(f"GET {path} returned {status}")
        self.html = body.decode("utf-8")
        self.elements = []
        self.stack = []
        self.feed(self.html)

    def handle_starttag(self, tag, attrs):
        element = {"tag": tag, "attrs": {k: v or "" for k, v in attrs}, "up": tuple(self.stack), "text": ""}
        self.elements.append(element)
        if tag not in self.VOID:
            self.stack.append(element)

    def handle_startendtag(self, tag, attrs):
        self.handle_starttag(tag, attrs)
        if tag not in self.VOID:
            self.stack.pop()

    def handle_endtag(self, tag):
        for i in range(len(self.stack) - 1, -1, -1):
            if self.stack[i]["tag"] == tag:
                del self.stack[i:]
                return

    def handle_data(self, data):
        for element in self.stack:
            element["text"] += data

    def find(self, tag=None, inside=None, **attrs):
        """Elements by tag, by an ancestor (tag or class name) and by exact attributes."""
        found = []
        for e in self.elements:
            if tag and e["tag"] != tag:
                continue
            if inside and not any(
                inside == a["tag"] or inside in a["attrs"].get("class", "").split() for a in e["up"]
            ):
                continue
            if all(e["attrs"].get(k.rstrip("_").replace("_", "-")) == v for k, v in attrs.items()):
                found.append(e)
        return found

    def one(self, tag=None, inside=None, **attrs):
        found = self.find(tag, inside, **attrs)
        if len(found) != 1:
            raise AssertionError(f"expected one {tag} {attrs} in {inside}, found {len(found)}")
        return found[0]


def path_of(url):
    return urllib.parse.urlsplit(url).path


def words(element):
    return " ".join(element["text"].split())


class Beranda(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.pages = {language: Page(path) for language, path in HOMES.items()}

    def test_head(self):
        for language, page in self.pages.items():
            with self.subTest(language=language):
                text = TEXT[language]
                self.assertEqual(page.one("html")["attrs"]["lang"], language)
                self.assertEqual(words(page.one("title")), BRAND)
                self.assertEqual(page.one("meta", name="description")["attrs"]["content"], text["description"])

    def test_skip_link_and_main(self):
        for language, page in self.pages.items():
            with self.subTest(language=language):
                text = TEXT[language]
                skip = page.one("a", class_="skip")
                self.assertEqual((skip["attrs"]["href"], words(skip)), ("#content", text["skip"]))
                self.assertEqual(page.one("main", id="content")["attrs"]["tabindex"], "-1")
                links = page.find("a")
                self.assertIs(links[0], skip, "the skip link must be the first link")

    def test_header_labels(self):
        for language, page in self.pages.items():
            with self.subTest(language=language):
                text = TEXT[language]
                self.assertEqual(page.one("span", inside="top", role="img")["attrs"]["aria-label"], text["emblem"])
                self.assertEqual(page.one("div", class_="lang")["attrs"]["aria-label"], text["switcher"])
                self.assertEqual(page.one("nav", id="nav")["attrs"]["aria-label"], text["nav_label"])
                burger = page.one("button", id="burger")
                self.assertEqual(words(burger), text["burger"])
                self.assertEqual(
                    [burger["attrs"].get(k) for k in ("aria-expanded", "aria-controls", "data-menu", "data-close")],
                    ["false", "nav", text["burger"], text["close"]],
                )

    def test_menu_and_footer_texts(self):
        for language, page in self.pages.items():
            with self.subTest(language=language):
                text = TEXT[language]
                self.assertEqual([words(a) for a in page.find("a", inside="nav")], text["nav"])
                # External links have a target; the brand is the logo link.
                footer = [words(a) for a in page.find("a", inside="footer")
                          if "target" not in a["attrs"] and "brand" not in a["attrs"].get("class", "")]
                self.assertEqual(footer, text["footer"])
                self.assertNotIn("Prototype", page.html)

    def test_language_switcher(self):
        for language, page in self.pages.items():
            with self.subTest(language=language):
                links = page.find("a", inside="lang")
                self.assertEqual([words(a) for a in links], ["ID", "DE", "EN"])
                self.assertEqual([a["attrs"]["aria-label"] for a in links], ["Bahasa Indonesia", "Deutsch", "English"])
                self.assertEqual([(a["attrs"]["lang"], a["attrs"]["hreflang"]) for a in links],
                                 [("id", "id"), ("de", "de"), ("en", "en")])
                self.assertEqual([path_of(a["attrs"]["href"]) for a in links], ["/", "/de/", "/en/"])
                self.assertEqual([a["attrs"].get("aria-current") for a in links],
                                 ["true" if code == language else None for code in ("id", "de", "en")])

    def test_external_links_open_in_a_new_tab(self):
        for language, page in self.pages.items():
            with self.subTest(language=language):
                text = TEXT[language]
                host = urllib.parse.urlsplit(URL).netloc
                external = [a for a in page.find("a")
                            if urllib.parse.urlsplit(a["attrs"].get("href", "")).netloc not in ("", host)]
                self.assertEqual(sorted(a["attrs"]["href"] for a in external),
                                 sorted([INSTAGRAM, YOUTUBE, SUBSTACK, SUBSTACK]))
                for link in external:
                    self.assertEqual((link["attrs"].get("target"), link["attrs"].get("rel")), ("_blank", "noopener"),
                                     link["attrs"]["href"])
                for link in page.find("a"):
                    if link not in external:
                        self.assertNotIn("target", link["attrs"], link["attrs"].get("href"))
                news = [a for a in page.find("a", inside="nav") if a["attrs"]["href"] == SUBSTACK]
                self.assertEqual(len(news), 1)
                icon = [e for e in page.find("svg", inside="nav") if news[0] in e["up"]]
                self.assertEqual(icon[0]["attrs"]["aria-label"], text["newtab"])

    def test_no_channel_strip_on_the_home_page(self):
        for language, page in self.pages.items():
            with self.subTest(language=language):
                self.assertEqual(page.find("aside", id="join"), [])

    def test_no_file_from_another_host_and_no_cookie(self):
        host = urllib.parse.urlsplit(URL).netloc
        for language, page in self.pages.items():
            with self.subTest(language=language):
                self.assertIsNone(page.headers.get("Set-Cookie"))
                loaded = [e["attrs"].get("src") for e in page.elements
                          if e["tag"] in ("script", "img", "iframe", "source", "video", "audio", "embed")]
                loaded += [e["attrs"].get("href") for e in page.find("link")
                           if set(e["attrs"].get("rel", "").split())
                           & {"stylesheet", "preload", "preconnect", "dns-prefetch", "prefetch", "modulepreload", "icon"}]
                for address in filter(None, loaded):
                    self.assertIn(urllib.parse.urlsplit(address).netloc, ("", host), address)
                for word in ("fonts.googleapis", "fonts.gstatic", "gtranslate", "gravatar", "s.w.org"):
                    self.assertNotIn(word, page.html.lower())


class Aset(unittest.TestCase):
    def test_stylesheet_uses_only_local_files(self):
        page = Page("/")
        styles = [e["attrs"]["href"] for e in page.find("link", rel="stylesheet")]
        own = [s for s in styles if f"{THEME}/assets/css/mude.css" in s]
        self.assertEqual(len(own), 1, styles)
        status, body, _ = get(f"{THEME}/assets/css/mude.css")
        self.assertEqual(status, 200)
        css = body.decode("utf-8")
        self.assertNotIn("@import", css)
        targets = [t.strip("\"' ") for t in re.findall(r"url\(([^)]*)\)", css)]
        self.assertTrue(targets)
        for target in targets:
            self.assertRegex(target, r"^\.\./(fonts|images)/[\w.-]+$")
        self.assertEqual(sorted(t.split("/")[-1] for t in targets if t.startswith("../fonts/")), sorted(FONTS))

    def test_font_files_and_licences(self):
        for name in FONTS:
            with self.subTest(name=name):
                status, body, _ = get(f"{THEME}/assets/fonts/{name}")
                self.assertEqual((status, body[:4]), (200, b"wOF2"))
        for name, project in (("OFL-alegreya-sans.txt", "Alegreya Sans Project Authors"),
                              ("OFL-el-messiri.txt", "El Messiri Project Authors")):
            with self.subTest(name=name):
                status, body, _ = get(f"{THEME}/assets/fonts/{name}")
                text = body.decode("utf-8")
                self.assertEqual(status, 200)
                self.assertIn(project, text)
                self.assertIn("SIL OPEN FONT LICENSE Version 1.1", text)

    def test_emblem_and_menu_script(self):
        status, body, _ = get(f"{THEME}/assets/images/emblem.png")
        self.assertEqual((status, body[:4]), (200, b"\x89PNG"))
        status, body, _ = get(f"{THEME}/assets/js/menu.js")
        self.assertEqual(status, 200)
        self.assertNotRegex(body.decode("utf-8"), r"localStorage|sessionStorage|document\.cookie|https?://")

    def test_text_table_is_current(self):
        with tempfile.TemporaryDirectory() as folder:
            target = Path(folder) / "texts-table.php"
            subprocess.run(["python3", "-B", str(ROOT / "bin/texts.py"), str(target)], check=True,
                           stdout=subprocess.DEVNULL, timeout=60)
            current = ROOT / "wp-content/themes/mude/inc/texts-table.php"
            self.assertEqual(target.read_text("utf-8"), current.read_text("utf-8"),
                             "run python3 bin/texts.py")


def wp(*arguments, code=None):
    result = subprocess.run([str(ROOT / "bin/wp.sh"), *arguments], input=code, capture_output=True,
                            text=True, timeout=300)
    if result.returncode:
        raise RuntimeError(result.stderr or result.stdout)
    return result.stdout


def php(code):
    """Runs PHP in the site and returns what the code returns."""
    out = wp("eval-file", "-", code=f"<?php $r = (function () {{ {code} }})(); echo '@@', wp_json_encode( $r );")
    return json.loads(out.split("@@", 1)[1])


class Halaman(unittest.TestCase):
    """Menu targets, current page, channel strip and switcher, on temporary pages."""

    ids = []

    @classmethod
    def setUpClass(cls):
        taken = php(
            "return count( get_posts( array( 'post_type' => 'page', 'post_status' => 'any', 'lang' => '',"
            " 'meta_key' => 'mude_page_key', 'meta_value' => array( 'about', 'history' ),"
            " 'meta_compare' => 'IN', 'numberposts' => -1 ) ) );"
        )
        if taken:
            raise unittest.SkipTest("the site already has pages with the keys about or history")
        cls.tag = "test20" + secrets.token_hex(3)
        cls.ids = []
        cls.addClassCleanup(cls.remove)
        # about: id and de, en missing. history: id published, de draft.
        for key, language, status, group in (
            ("about", "id", "publish", "a"), ("about", "de", "publish", "a"),
            ("history", "id", "publish", "b"), ("history", "de", "draft", "b"),
        ):
            cls.ids.append((group, language, php(
                f"$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => '{status}',"
                f" 'post_title' => 'Judul {key} {language}', 'post_name' => '{cls.tag}-{key}-{language}' ) );"
                f" update_post_meta( $id, 'mude_page_key', '{key}' ); pll_set_post_language( $id, '{language}' );"
                " return $id;"
            )))
        for group in "ab":
            pairs = ", ".join(f"'{lang}' => {page}" for g, lang, page in cls.ids if g == group)
            php(f"pll_save_post_translations( array( {pairs} ) ); return 1;")

    @classmethod
    def remove(cls):
        for _, _, page in cls.ids:
            php(f"return (bool) wp_delete_post( {int(page)}, true );")

    def url(self, key, language):
        prefix = "" if language == "id" else f"/{language}"
        return f"{prefix}/{self.tag}-{key}-{language}/"

    def switcher(self, page):
        return [path_of(a["attrs"]["href"]) for a in page.find("a", inside="lang")]

    def current(self, page):
        return [(words(a), a["attrs"]["aria-current"]) for a in page.find("a")
                if "aria-current" in a["attrs"] and words(a) not in ("ID", "DE", "EN")]

    def test_translated_page_and_missing_translation(self):
        for language in ("id", "de"):
            with self.subTest(language=language):
                page = Page(self.url("about", language))
                self.assertEqual(self.switcher(page), [self.url("about", "id"), self.url("about", "de"), "/en/"])
                self.assertEqual(self.current(page), [(TEXT[language]["nav"][1], "page")])
                self.assertEqual(words(page.one("title")), f"Judul about {language} | {BRAND}")
                alternates = {e["attrs"]["hreflang"]: path_of(e["attrs"]["href"])
                              for e in page.find("link", rel="alternate") if "hreflang" in e["attrs"]}
                self.assertEqual(alternates, {"id": self.url("about", "id"), "de": self.url("about", "de")})

    def test_draft_translation_is_not_linked(self):
        page = Page(self.url("history", "id"))
        self.assertEqual(self.switcher(page), [self.url("history", "id"), "/de/", "/en/"])
        self.assertNotIn(f"{self.tag}-history-de", page.html)
        home = Page("/de/")
        history = [a for a in home.find("a") if words(a) == "Geschichte"]
        self.assertEqual([path_of(a["attrs"]["href"]) for a in history], ["/de/", "/de/"])

    def test_menu_and_footer_link_to_the_page_of_the_language(self):
        for language, expected in (("id", self.url("about", "id")), ("de", self.url("about", "de")),
                                   ("en", "/en/")):
            with self.subTest(language=language):
                home = Page(HOMES[language])
                links = [a for a in home.find("a") if words(a) == TEXT[language]["nav"][1]]
                self.assertEqual([path_of(a["attrs"]["href"]) for a in links], [expected, expected])

    def test_channel_strip_on_an_inner_page(self):
        for language, title in (("id", "Instagram, YouTube, dan newsletter"),
                                ("de", "Instagram, YouTube und Newsletter")):
            with self.subTest(language=language):
                page = Page(self.url("about", language))
                self.assertEqual(words(page.one("h2", inside="join")), title)
                links = page.find("a", inside="join")
                self.assertEqual([a["attrs"]["href"] for a in links], [INSTAGRAM, YOUTUBE, SUBSTACK])
                self.assertEqual([(a["attrs"].get("target"), a["attrs"].get("rel")) for a in links],
                                 [("_blank", "noopener")] * 3)


@unittest.skipUnless(os.environ.get("MUDE_ALLOW_DEACTIVATE") == "1", "set MUDE_ALLOW_DEACTIVATE=1 on your own instance")
class WithoutPlugin(unittest.TestCase):
    def check(self, *plugins):
        wp("plugin", "deactivate", *plugins)
        self.addCleanup(wp, "plugin", "activate", "polylang", "mude-core")
        status, body, _ = get("/")
        html = body.decode("utf-8")
        self.assertEqual(status, 200)
        self.assertNotRegex(html, r"Fatal error|critical error|kesalahan serius|<b>Warning</b>")
        for part in ('class="top"', 'id="nav"', "</footer>", "</html>"):
            self.assertIn(part, html)
        return html

    def test_without_the_plugin(self):
        html = self.check("mude-core")
        self.assertIn('class="lang"', html)

    def test_without_polylang(self):
        html = self.check("polylang")
        self.assertIn('<html lang="id">', html)
        self.assertNotIn('class="lang"', html)

    def test_without_both(self):
        self.assertNotIn('class="lang"', self.check("polylang", "mude-core"))


if __name__ == "__main__":
    unittest.main()
