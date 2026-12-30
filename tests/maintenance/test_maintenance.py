"""TASK-035: maintenance mode, over HTTP against the running local site.

    bin/start.sh
    python3 tests/maintenance/test_maintenance.py

Another instance: COMPOSE_PROJECT_NAME=mude-second MUDE_URL=http://localhost:8089 python3 ...
The test copies wp-content/mu-plugins/maintenance.php into the site and always removes it again.
One test switches the theme and deactivates plugins, and switches back. The passwords of "admin"
and "editor" come from the environment or .env.
"""

import http.cookiejar
import json
import subprocess
import sys
import unittest
import urllib.parse
import urllib.request
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
sys.dont_write_bytecode = True
sys.path[:0] = [str(ROOT / "tests/import"), str(ROOT / "tests/local")]
import test_import as importer  # noqa: E402
import test_local as local  # noqa: E402

SOURCE = ROOT / "wp-content/mu-plugins/maintenance.php"
FOLDER = "/var/www/html/wp-content/mu-plugins"
ADDRESSES = ("/", "/de/", "/en/", "/halaman-yang-tidak-ada/", "/feed/", "/wp-sitemap.xml",
             "/wp-json/wp/v2/pages")
NOTICE = (
    '<p lang="id">Situs ini sedang dalam pemeliharaan. Silakan kembali lagi nanti.</p>'
    '<p lang="de">Diese Website wird gerade gewartet. Bitte besuchen Sie uns später wieder.</p>'
    '<p lang="en">This website is under maintenance. Please come back later.</p>'
)


def run(*command, **options):
    return subprocess.run(command, check=True, stdout=subprocess.PIPE, text=True, timeout=300, **options).stdout


def in_container(script, **options):
    run("docker", "compose", "-f", str(ROOT / "compose.yaml"), "exec", "-T", "cli", "sh", "-c", script,
        **options)


def wp(*command):
    return run(str(ROOT / "bin/wp.sh"), *command)


def install():
    in_container(f"mkdir -p {FOLDER} && cat > {FOLDER}/maintenance.php", input=SOURCE.read_text(encoding="utf-8"))


def remove():
    # Without WordPress, so that it also works when the file breaks WordPress.
    in_container(f"rm -f {FOLDER}/maintenance.php")


def sign_in(user, password):
    jar = http.cookiejar.CookieJar()
    opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar), local.NoRedirect)
    local.get("/wp-login.php", opener=opener)
    form = {"log": user, "pwd": importer.secret(password), "testcookie": "1"}
    status, headers, _ = local.get("/wp-login.php", opener=opener, data=urllib.parse.urlencode(form).encode())
    if status != 302 or "/wp-admin/" not in headers.get("Location", ""):
        raise AssertionError(f"the sign-in of {user} failed with status {status}")
    return opener


class Maintenance(unittest.TestCase):
    """The file is in the site."""

    @classmethod
    def setUpClass(cls):
        cls.addClassCleanup(remove)
        install()

    def assert_notice(self, path, opener=None):
        status, headers, body = local.get(path, opener=opener)
        self.assertEqual(status, 503)
        self.assertEqual(headers.get("Retry-After"), "3600")
        self.assertIn("no-store", headers.get("Cache-Control", ""))
        self.assertIn("<title>Muhammadiyah Deutschland e.V.</title>", body)
        self.assertIn(NOTICE, body)
        return headers


class Visitor(Maintenance):
    def test_every_public_address_shows_the_notice_without_a_cookie(self):
        for path in ADDRESSES:
            with self.subTest(path=path):
                self.assertIsNone(self.assert_notice(path).get("Set-Cookie"))

    def test_an_address_that_only_ends_like_the_sign_in_screen_shows_the_notice(self):
        # index.php runs these. WordPress reads the script name from the address, and a line break misleads it.
        for path in ("/index.php/wp-login.php", "/index.php/%0A/wp-login.php",
                     "/index.php/%0A/wp-login.php?rest_route=/wp/v2/pages",
                     "/index.php/wp-json/wp/v2/pages/%0A/wp-login.php"):
            with self.subTest(path=path):
                self.assert_notice(path)

    def test_the_sign_in_screen_stays_reachable(self):
        status, _, body = local.get("/wp-login.php")
        self.assertEqual(status, 200)
        self.assertIn('id="loginform"', body)

    def test_wp_admin_leads_to_the_sign_in_screen(self):
        status, headers, _ = local.get("/wp-admin/")
        self.assertEqual(status, 302)
        self.assertIn("/wp-login.php?redirect_to=", headers.get("Location", ""))


class Administrator(Maintenance):
    @classmethod
    def setUpClass(cls):
        super().setUpClass()
        cls.opener = sign_in("admin", "MUDE_ADMIN_PASSWORD")

    def get(self, path, headers=None):
        return local.get(path, headers, opener=self.opener)

    def test_the_front_page_is_the_normal_site(self):
        status, _, body = self.get("/")
        self.assertEqual(status, 200)
        self.assertIn("/wp-content/themes/mude/", body)
        self.assertNotIn("sedang dalam pemeliharaan", body)

    def test_wp_admin_opens(self):
        self.assertEqual(self.get("/wp-admin/")[0], 200)

    def test_the_rest_api_answers_with_the_nonce(self):
        nonce = self.get("/wp-admin/admin-ajax.php?action=rest-nonce")[2]
        # context=edit is refused to anyone who cannot edit pages.
        status, _, body = self.get("/wp-json/wp/v2/pages?context=edit", {"X-WP-Nonce": nonce})
        self.assertEqual(status, 200)
        self.assertIsInstance(json.loads(body), list)


class Editor(Maintenance):
    def test_a_signed_in_editor_gets_the_notice(self):
        opener = sign_in("editor", "MUDE_EDITOR_PASSWORD")
        for path in ("/", "/wp-admin/"):
            with self.subTest(path=path):
                self.assert_notice(path, opener)


class WithoutThemeAndPlugins(Maintenance):
    """As in the middle of the cutover: another theme, and neither mude-core nor Polylang."""

    @staticmethod
    def active():
        return (wp("option", "get", "stylesheet").strip(),
                sorted(wp("plugin", "list", "--status=active", "--field=name").split()))

    def restore(self, theme, plugins):
        wp("theme", "activate", theme)
        wp("plugin", "activate", *plugins)
        # Polylang now wants to redirect to its wizard, which would end a later WP-CLI command.
        wp("eval", "delete_transient( 'pll_activation_redirect' );")
        wp("rewrite", "flush")
        self.assertEqual(self.active(), (theme, plugins))

    def test_the_notice_stays(self):
        self.addCleanup(self.restore, *self.active())
        wp("theme", "activate", "twentytwentyfive")
        wp("plugin", "deactivate", "mude-core", "polylang")
        theme, plugins = self.active()
        self.assertEqual(theme, "twentytwentyfive")
        self.assertFalse({"mude-core", "polylang"} & set(plugins))
        for path in ADDRESSES:
            with self.subTest(path=path):
                self.assert_notice(path)


class Switch(unittest.TestCase):
    def test_the_file_turns_the_mode_on_and_off(self):
        self.addCleanup(remove)
        # Before the file, so that no other check gets its 503 for another reason.
        self.assertEqual(local.get("/")[0], 200)
        install()
        self.assertEqual(local.get("/")[0], 503)
        remove()
        self.assertEqual(local.get("/")[0], 200)


if __name__ == "__main__":
    unittest.main()
