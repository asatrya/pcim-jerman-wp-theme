"""TASK-023: what the server sends for the gallery. Behaviour in a browser: browser_test.js.

    bin/start.sh       and the button "Impor isi awal"
    python3 tests/gallery/test_gallery.py

Another instance: MUDE_URL=http://localhost:8089 python3 tests/gallery/test_gallery.py
It only reads the site, which must hold the imported photos. Captions come from
prototype/src/gallery.py, the other texts from prototype/src/translations.py.
"""

import os
import re
import sys
import unittest
import urllib.parse
import urllib.request
from html.parser import HTMLParser
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
URL = os.environ.get("MUDE_URL", "http://localhost:8088").rstrip("/")
SCRIPT = ROOT / "wp-content/themes/mude/assets/js/gallery.js"

sys.dont_write_bytecode = True
sys.path.insert(0, str(ROOT / "prototype/src"))
from gallery import PHOTOS  # noqa: E402

PHOTOS = sorted(PHOTOS, reverse=True)  # File names start with the date: newest first.
PAGES = {
    "id": ("/program-galeri/", 1, "Muat lebih banyak", "Tutup"),
    "de": ("/de/programm-galerie/", 2, "Mehr laden", "Schließen"),
    "en": ("/en/programme-gallery/", 3, "Load more", "Close"),
}
VOID = {"area", "base", "br", "col", "embed", "hr", "img", "input", "link", "meta", "source", "track", "wbr"}


class Page(HTMLParser):
    """The elements the gallery consists of, in document order."""

    def __init__(self, source):
        super().__init__()
        self.open, self.order, self.figures, self.scripts, self.dialogs, self.buttons, self.loaded = [], [], [], [], [], [], []
        self.feed(source)

    def handle_starttag(self, tag, attributes):
        a = {k: v or "" for k, v in attributes}
        inside = [t for t, _ in self.open]
        for name in ("src", "srcset") if tag in ("img", "script", "iframe", "source") else ():
            self.loaded += [part.split()[0] for part in a.get(name, "").split(",") if part.strip()]
        if tag == "link" and a.get("rel") in ("stylesheet", "preload", "preconnect", "dns-prefetch", "icon"):
            self.loaded.append(a["href"])
        if tag == "figure" and any("photo-gallery" in x.get("class", "").split() for _, x in self.open):
            self.figures.append({"attributes": a, "caption": ""})
            self.order.append("figure")
        elif "figure" in inside and self.figures and tag in ("a", "img"):
            self.figures[-1][tag] = a
        elif tag == "button" and a.get("id") == "load-more":
            self.buttons.append({"attributes": a, "text": ""})
            self.order.append("button")
        elif tag == "dialog":
            self.dialogs.append({"attributes": a, "parent": inside[-1], "close": None, "text": ""})
        elif tag == "button" and "dialog" in inside:
            self.dialogs[-1]["close"] = a
        elif tag == "script" and "src" not in a:
            self.scripts.append("")
            self.order.append("script")
        if tag not in VOID:
            self.open.append((tag, a))

    def handle_endtag(self, tag):
        while self.open and tag not in VOID:
            if self.open.pop()[0] == tag:
                break

    def handle_data(self, data):
        if not self.open:
            return
        tag, a = self.open[-1]
        if tag == "figcaption" and self.figures:
            self.figures[-1]["caption"] += data
        elif tag == "button" and a.get("id") == "load-more":
            self.buttons[-1]["text"] += data
        elif tag == "button" and any(t == "dialog" for t, _ in self.open):
            self.dialogs[-1]["text"] += data
        elif tag == "script" and "src" not in a:
            self.scripts[-1] += data


def fetch(address):
    with urllib.request.urlopen(address, timeout=60) as response:
        return response.status, response.headers, response.read()


class GalleryMarkup(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.answers = {language: fetch(URL + page[0]) for language, page in PAGES.items()}
        cls.pages = {language: Page(body.decode()) for language, (_, _, body) in cls.answers.items()}

    def test_all_photos_in_the_html_newest_first(self):
        for language, (_, column, _, _) in PAGES.items():
            with self.subTest(language=language):
                figures = self.pages[language].figures
                self.assertEqual([f["caption"] for f in figures], [p[column] for p in PHOTOS])
                self.assertEqual([f["img"]["alt"] for f in figures], [p[column] for p in PHOTOS])

    def test_without_javascript_every_photo_shows(self):
        for language, page in self.pages.items():
            with self.subTest(language=language):
                self.assertEqual([f for f in page.figures if "hidden" in f["attributes"]], [])

    def test_photos_load_lazily_and_link_to_the_full_file(self):
        for language, page in self.pages.items():
            with self.subTest(language=language):
                for figure, photo in zip(page.figures, PHOTOS):
                    self.assertEqual(figure["img"].get("loading"), "lazy")
                    name = urllib.parse.urlsplit(figure["a"]["href"]).path.rsplit("/", 1)[1]
                    # WordPress adds "-1" and so on when a file of this name is already there.
                    self.assertRegex(name, "^" + re.escape(photo[0][:-5]) + r"(-\d)?\.webp$")

    def test_full_files_exist(self):
        for figure in self.pages["id"].figures:
            status, headers, _ = fetch(figure["a"]["href"])
            self.assertEqual((status, headers["Content-Type"]), (200, "image/webp"), figure["a"]["href"])

    def test_load_more_button(self):
        for language, (_, _, more, _) in PAGES.items():
            with self.subTest(language=language):
                buttons = self.pages[language].buttons
                self.assertEqual(len(buttons), 1)
                attributes = buttons[0]["attributes"]
                self.assertEqual((attributes.get("type"), attributes.get("class")), ("button", "load-more"))
                self.assertIn("hidden", attributes, "without JavaScript the button must not show")
                self.assertEqual(buttons[0]["text"], more)

    def test_popup(self):
        for language, (_, _, _, close) in PAGES.items():
            with self.subTest(language=language):
                dialogs = self.pages[language].dialogs
                self.assertEqual(len(dialogs), 1)
                self.assertEqual(dialogs[0]["parent"], "body")
                self.assertEqual(dialogs[0]["attributes"], {"id": "pop", "aria-labelledby": "pop-text"})
                self.assertEqual((dialogs[0]["close"].get("aria-label"), dialogs[0]["text"]), (close, "✕"))

    def test_script_follows_the_gallery_and_no_content_filter_changed_it(self):
        expected = SCRIPT.read_text().strip()
        for language, page in self.pages.items():
            with self.subTest(language=language):
                after_button = page.order[page.order.index("button") + 1]
                self.assertEqual(after_button, "script", "the script must run before the browser lays out the photos")
                self.assertEqual([s.strip() for s in page.scripts if "BATCH" in s], [expected])
                self.assertEqual(page.order.count("figure"), len(PHOTOS))

    def test_no_cookie_and_nothing_from_other_hosts(self):
        own = urllib.parse.urlsplit(URL).netloc
        for language, (_, headers, _) in self.answers.items():
            with self.subTest(language=language):
                self.assertIsNone(headers.get("Set-Cookie"))
                hosts = {urllib.parse.urlsplit(a).netloc for a in self.pages[language].loaded}
                self.assertEqual(hosts - {own, ""}, set())

    def test_other_pages_get_no_popup_and_no_gallery_script(self):
        for path in ("/", "/tentang/", "/kontak/"):
            with self.subTest(path=path):
                page = Page(fetch(URL + path)[2].decode())
                self.assertEqual((page.dialogs, page.buttons), ([], []))
                self.assertEqual([s for s in page.scripts if "BATCH" in s], [])


if __name__ == "__main__":
    unittest.main()
