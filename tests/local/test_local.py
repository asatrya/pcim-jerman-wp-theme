"""TASK-002: the local site serves the mounted theme and plugin with the agreed language settings.

    bin/start.sh
    python3 tests/local/test_local.py

Another instance: MUDE_URL=http://localhost:8089 python3 tests/local/test_local.py
The checks only read the site. The Editor checks run when MUDE_EDITOR_PASSWORD is set; they log
in as "editor" and log out again:

    MUDE_EDITOR_PASSWORD=$(sed -n 's/^MUDE_EDITOR_PASSWORD=//p' .env) python3 tests/local/test_local.py
"""

import functools
import html
import http.cookiejar
import os
import re
import socket
import unittest
import urllib.error
import urllib.parse
import urllib.request
from html.parser import HTMLParser

URL = os.environ.get("MUDE_URL", "http://localhost:8088").rstrip("/")

FRONT = {"/": "id", "/de/": "de", "/en/": "en"}
ACCEPT_LANGUAGE = [None, "id-ID,id;q=0.9", "de-DE,de;q=0.9", "en-US,en;q=0.9", "fr-FR,fr;q=0.9", "*"]


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args):
        return None


def get(path, headers=None, opener=None, data=None):
    """Returns (status, headers, body) without following redirects."""
    opener = opener or urllib.request.build_opener(NoRedirect)
    request = urllib.request.Request(URL + path, data=data, headers=headers or {})
    try:
        with opener.open(request, timeout=60) as response:
            return response.status, response.headers, response.read().decode("utf-8", "replace")
    except urllib.error.HTTPError as error:
        with error:
            return error.code, error.headers, error.read().decode("utf-8", "replace")


@functools.lru_cache(maxsize=None)
def front(path):
    """The body of a front page, fetched once."""
    return get(path)[2]


class Tags(HTMLParser):
    def __init__(self, body):
        super().__init__()
        self.tags = []
        self.feed(body)

    def handle_starttag(self, tag, attrs):
        self.tags.append((tag, dict(attrs)))

    def attributes(self, name):
        return [attrs for tag, attrs in self.tags if tag == name]


class FrontPages(unittest.TestCase):
    def test_each_language_answers_200_without_redirect_or_cookie_for_any_accept_language(self):
        for path, language in FRONT.items():
            for accept in ACCEPT_LANGUAGE:
                with self.subTest(path=path, accept=accept):
                    status, headers, body = get(path, {"Accept-Language": accept} if accept else None)
                    self.assertEqual(status, 200, headers.get("Location"))
                    self.assertIsNone(headers.get("Set-Cookie"))
                    self.assertEqual(Tags(body).attributes("html")[0].get("lang"), language)

    def test_a_stored_language_choice_does_not_change_the_language(self):
        status, headers, body = get("/", {"Cookie": "pll_language=de"})
        self.assertEqual(status, 200, headers.get("Location"))
        self.assertEqual(Tags(body).attributes("html")[0].get("lang"), "id")

    def test_the_pages_hold_no_script_that_stores_the_language(self):
        for path in FRONT:
            with self.subTest(path=path):
                body = front(path)
                self.assertNotIn("pll_language", body)
                self.assertNotIn("document.cookie", body)

    def test_no_php_message_is_printed(self):
        for path in FRONT:
            with self.subTest(path=path):
                body = front(path)
                # With and without html_errors.
                message = r"(Fatal error|Parse error|Warning|Notice|Deprecated)(</b>)?: .+ on line (<b>)?\d"
                self.assertIsNone(re.search(message, body))
                self.assertIn("</html>", body)

    def test_the_language_switcher_links_to_the_root_de_and_en(self):
        for path, language in FRONT.items():
            with self.subTest(path=path):
                links = {a["hreflang"]: a for a in Tags(front(path)).attributes("a") if "hreflang" in a}
                self.assertEqual(
                    {code: a["href"] for code, a in links.items()},
                    {"id": URL + "/", "de": URL + "/de/", "en": URL + "/en/"},
                )
                self.assertEqual([c for c, a in links.items() if a.get("aria-current") == "true"], [language])

    def test_the_default_language_and_the_language_taxonomy_have_no_directory_of_their_own(self):
        for path in ("/id/", "/language/de/"):
            with self.subTest(path=path):
                self.assertNotEqual(get(path)[0], 200)


class Mounts(unittest.TestCase):
    def test_the_front_pages_use_the_theme_mude_and_its_files_are_served(self):
        for path in FRONT:
            with self.subTest(path=path):
                links = [
                    a["href"] for a in Tags(front(path)).attributes("link")
                    if a.get("rel") == "stylesheet" and "/wp-content/themes/mude/" in a.get("href", "")
                ]
                self.assertTrue(links, "no stylesheet of the theme mude")
                self.assertEqual(get(links[0].removeprefix(URL))[0], 200)

    def test_the_theme_and_the_plugin_are_in_the_site(self):
        status, _, body = get("/wp-content/themes/mude/style.css")
        self.assertEqual(status, 200)
        self.assertIn("Theme Name:", body)
        # A plugin file exits without output; a missing file is answered by the 404 page.
        status, _, body = get("/wp-content/plugins/mude-core/mude-core.php")
        self.assertEqual((status, body), (200, ""))


def lan_address():
    """The address of this computer in its network. No packet is sent."""
    with socket.socket(socket.AF_INET, socket.SOCK_DGRAM) as probe:
        try:
            probe.connect(("192.0.2.1", 9))
        except OSError:
            return None
        address = probe.getsockname()[0]
    return None if address.startswith("127.") else address


class Port(unittest.TestCase):
    def test_the_site_is_not_reachable_from_the_network(self):
        address = urllib.parse.urlsplit(URL)
        if address.hostname not in ("localhost", "127.0.0.1"):
            self.skipTest("MUDE_URL is not a local site")
        network = lan_address()
        if network is None:
            self.skipTest("this computer has no network address")
        with self.assertRaises(OSError):
            socket.create_connection((network, address.port or 80), timeout=5).close()


@unittest.skipUnless(os.environ.get("MUDE_EDITOR_PASSWORD"), "MUDE_EDITOR_PASSWORD is not set")
class Editor(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        jar = http.cookiejar.CookieJar()
        cls.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar), NoRedirect)
        get("/wp-login.php", opener=cls.opener)
        form = {"log": "editor", "pwd": os.environ["MUDE_EDITOR_PASSWORD"], "testcookie": "1"}
        status, headers, _ = get("/wp-login.php", opener=cls.opener, data=urllib.parse.urlencode(form).encode())
        if status != 302 or "/wp-admin/" not in headers.get("Location", ""):
            raise AssertionError(f"the login of editor failed with status {status}")

    @classmethod
    def tearDownClass(cls):
        body = get("/wp-admin/profile.php", opener=cls.opener)[2]
        logout = re.search(r"""href=["']([^"']*action=logout[^"']*)["']""", body)
        if logout:
            get(html.unescape(logout.group(1)).removeprefix(URL), opener=cls.opener)
        if get("/wp-admin/profile.php", opener=cls.opener)[0] != 302:
            raise AssertionError("editor is still logged in")

    def screen(self, path):
        return get("/wp-admin/" + path, opener=self.opener)

    def test_the_editor_manages_pages_media_and_the_data_of_the_plugin(self):
        for path in (
            "edit.php?post_type=page",
            "upload.php",
            "edit.php?post_type=mude_board_member",
            "edit.php?post_type=mude_department",
            "edit.php?post_type=mude_photo",
        ):
            with self.subTest(path=path):
                self.assertEqual(self.screen(path)[0], 200)

    def test_the_editor_cannot_open_theme_plugin_or_settings_screens(self):
        for path in (
            "themes.php",
            "theme-install.php",
            "theme-editor.php",
            "site-editor.php",
            "customize.php",
            "widgets.php",
            "nav-menus.php",
            "plugins.php",
            "plugin-install.php",
            "plugin-editor.php",
            "options-general.php",
            "options-permalink.php",
            "options-general.php?page=mude_settings",
            "admin.php?page=mlang",
            "users.php",
        ):
            with self.subTest(path=path):
                status, _, body = self.screen(path)
                self.assertIn(status, (403, 500), "the screen opened or redirected")
                self.assertIn("wp-die-message", body)


if __name__ == "__main__":
    unittest.main()
