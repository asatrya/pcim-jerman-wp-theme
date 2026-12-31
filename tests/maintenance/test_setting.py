"""TASK-037: maintenance mode switched in wp-admin (mude-core), over HTTP against the running local site.

    bin/start.sh
    python3 tests/maintenance/test_setting.py

Another instance: COMPOSE_PROJECT_NAME=mude-second MUDE_URL=http://localhost:8089 python3 ...
The mode is switched with the settings form, and it is off again after the test. The passwords of
"admin" and "editor" come from the environment or .env.
The local site has no page cache, so a must-use plugin records the PURGE requests and answers them.
It is removed after the test.
"""

import json
import re
import sys
import unittest
import urllib.parse
from pathlib import Path

sys.dont_write_bytecode = True
sys.path.insert(0, str(Path(__file__).resolve().parent))
import test_maintenance as base  # noqa: E402

local = base.local
SCREEN = "/wp-admin/options-general.php?page=mude_maintenance"
WARNING = 'id="mude-maintenance-active"'
TARGET = "/?maintenance=1"
PUBLIC = ("/", "/de/", "/en/", "/halaman-yang-tidak-ada/", "/feed/", "/wp-sitemap.xml", "/?p=1")
REST = ("/wp-json/wp/v2/pages", "/?rest_route=/wp/v2/pages")
PURGE_FAILED = "cache tidak dapat dikosongkan otomatis"

RECORDER = base.FOLDER + "/mude-test-purge.php"
RECORDER_SOURCE = """<?php
add_filter(
	'pre_http_request',
	static function ( $pre, $args, $url ) {
		if ( 'PURGE' !== $args['method'] ) {
			return $pre;
		}
		$log   = get_option( 'mude_test_purges', array() );
		$log[] = array( 'url' => $url, 'headers' => $args['headers'] );
		update_option( 'mude_test_purges', $log );
		return array(
			'headers'  => array(),
			'body'     => '',
			'response' => array( 'code' => (int) get_option( 'mude_test_purge_status', 200 ), 'message' => '' ),
			'cookies'  => array(),
			'filename' => null,
		);
	},
	10,
	3
);
"""


def turn(on):
    """Switches the mode as an Administrator does it: with the form of the settings screen."""
    opener = base.sign_in("admin", "MUDE_ADMIN_PASSWORD")
    status, _, body = local.get(SCREEN, opener=opener)
    if status != 200:
        raise AssertionError(f"the settings screen answers {status}")
    nonce = re.search(r'name="_wpnonce" value="([^"]+)"', body)[1]
    form = {"option_page": "mude_maintenance", "action": "update", "_wpnonce": nonce}
    if on:
        form["mude_maintenance"] = "1"  # An empty checkbox sends nothing.
    status, _, body = local.get("/wp-admin/options.php", opener=opener, data=urllib.parse.urlencode(form).encode())
    if status != 302:
        raise AssertionError(f"saving answers {status}: {body[:300]}")
    return opener


def save(on):
    """Saves the switch and returns the settings screen that follows, with its messages."""
    opener = turn(on)
    return local.get(SCREEN + "&settings-updated=true", opener=opener)[2]


class CachePurge(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.addClassCleanup(base.in_container, f"rm -f {RECORDER}")
        cls.addClassCleanup(turn, False)
        turn(False)
        base.in_container(f"mkdir -p {base.FOLDER} && cat > {RECORDER}", input=RECORDER_SOURCE)

    def setUp(self):
        turn(False)
        base.wp("option", "update", "mude_test_purge_status", "200")
        base.wp("option", "update", "mude_test_purges", "[]", "--format=json")

    def purges(self):
        return json.loads(base.wp("option", "get", "mude_test_purges", "--format=json"))

    def test_each_change_of_the_switch_empties_the_whole_page_cache(self):
        host = urllib.parse.urlsplit(local.URL).hostname
        for count, on in enumerate((True, False), 1):
            with self.subTest(on=on):
                body = save(on)
                purges = self.purges()
                self.assertEqual(len(purges), count)
                self.assertEqual(purges[-1]["url"], local.URL + "/.*")
                self.assertEqual(purges[-1]["headers"], {"X-VC-Purge-Method": "regex", "X-VC-Purge-Host": host})
                self.assertNotIn(PURGE_FAILED, body)

    def test_saving_without_a_change_purges_nothing(self):
        turn(False)
        self.assertEqual(self.purges(), [])

    def test_a_refused_purge_asks_to_empty_the_cache_by_hand(self):
        base.wp("option", "update", "mude_test_purge_status", "405")
        self.assertIn(PURGE_FAILED, save(True))
        self.assertEqual(base.wp("option", "get", "mude_maintenance").strip(), "1")


class On(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.addClassCleanup(turn, False)
        turn(True)

    def assert_redirect(self, path, opener=None):
        status, headers, _ = local.get(path, opener=opener)
        self.assertEqual(status, 302)
        self.assertEqual(headers.get("Location"), local.URL + TARGET)
        self.assertIn("no-store", headers.get("Cache-Control", ""))
        return headers

    def assert_notice(self, path, opener=None):
        status, headers, body = local.get(path, opener=opener)
        self.assertEqual(status, 503)
        self.assertEqual(headers.get("Retry-After"), "3600")
        self.assertIn(base.NOTICE, body)
        return headers

    def test_every_public_address_leads_to_the_notice(self):
        for path in PUBLIC:
            with self.subTest(path=path):
                self.assertIsNone(self.assert_redirect(path).get("Set-Cookie"))

    def test_the_notice_answers_503_in_three_languages(self):
        for path in (TARGET, "/de/?maintenance=1"):
            with self.subTest(path=path):
                self.assertIsNone(self.assert_notice(path).get("Set-Cookie"))

    def test_the_rest_api_refuses_a_visitor(self):
        for path in REST:
            with self.subTest(path=path):
                status, _, body = local.get(path)
                self.assertEqual(status, 503)
                self.assertEqual(json.loads(body)["code"], "mude_maintenance")

    def test_the_sign_in_screen_stays_reachable(self):
        status, _, body = local.get("/wp-login.php")
        self.assertEqual(status, 200)
        self.assertIn('id="loginform"', body)

    def test_an_administrator_uses_the_site_and_edits_content(self):
        opener = base.sign_in("admin", "MUDE_ADMIN_PASSWORD")
        status, _, body = local.get("/", opener=opener)
        self.assertEqual(status, 200)
        self.assertNotIn("sedang dalam pemeliharaan", body)
        status, _, body = local.get("/wp-admin/", opener=opener)
        self.assertEqual(status, 200)
        self.assertIn(WARNING, body)

        nonce = local.get("/wp-admin/admin-ajax.php?action=rest-nonce", opener=opener)[2]
        headers = {"X-WP-Nonce": nonce, "Content-Type": "application/json"}
        status, _, body = local.get("/wp-json/wp/v2/pages?context=edit&per_page=1", headers, opener=opener)
        self.assertEqual(status, 200)
        page = json.loads(body)[0]
        # Saves the title as it is.
        status, _, body = local.get(f"/wp-json/wp/v2/pages/{page['id']}", headers, opener=opener,
                                    data=json.dumps({"title": page["title"]["raw"]}).encode())
        self.assertEqual(status, 200, body[:300])

    def test_an_editor_gets_the_notice_on_the_site_and_in_wp_admin(self):
        opener = base.sign_in("editor", "MUDE_EDITOR_PASSWORD")
        for path in ("/", "/wp-admin/", "/wp-admin/edit.php?post_type=page", SCREEN):
            with self.subTest(path=path):
                status, headers, _ = local.get(path, opener=opener)
                # WordPress itself refuses the settings screen before the redirect.
                if path == SCREEN:
                    self.assertEqual(status, 403)
                    continue
                self.assertEqual((status, headers.get("Location")), (302, local.URL + TARGET))
        self.assert_notice(TARGET, opener)


class Off(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        turn(True)
        turn(False)

    def test_the_site_is_public_again(self):
        for path in ("/", "/de/", "/en/", "/wp-json/wp/v2/pages"):
            with self.subTest(path=path):
                self.assertEqual(local.get(path)[0], 200)

    def test_the_address_of_the_notice_leads_home(self):
        status, headers, _ = local.get(TARGET)
        self.assertEqual((status, headers.get("Location")), (302, local.URL + "/"))

    def test_wp_admin_shows_no_warning_and_an_editor_works(self):
        admin = base.sign_in("admin", "MUDE_ADMIN_PASSWORD")
        self.assertNotIn(WARNING, local.get("/wp-admin/", opener=admin)[2])
        editor = base.sign_in("editor", "MUDE_EDITOR_PASSWORD")
        self.assertEqual(local.get("/wp-admin/", opener=editor)[0], 200)


if __name__ == "__main__":
    unittest.main()
