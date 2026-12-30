"""TASK-031: the cutover of docs/DEPLOYMENT.md, its rollback and a second try, on a copy of the site.

    bin/site-copy.sh tiruan                      (or: bin/site-copy.sh pulihkan ...)
    python3 tests/site-copy/test_rehearsal.py

Every run needs a fresh copy: build it again before the next run.

The rehearsal reads the old pages, theme and plugins from the copy itself, so it works for the
stand-in and for a restored backup. Plugins and theme are installed through WP-CLI and pages are
changed in PHP; the import button is pressed over HTTP, as an administrator does.
"""

import base64
import json
import os
import re
import sys
import unittest
import urllib.error
import urllib.request
from pathlib import Path
from unittest import mock

ROOT = Path(__file__).resolve().parents[2]
os.environ.setdefault("COMPOSE_PROJECT_NAME", "mude-copy")
os.environ.setdefault("MUDE_URL", "http://localhost:8090")
os.environ.setdefault("MUDE_ADMIN_USER", "copy-admin")
sys.dont_write_bytecode = True
sys.path.insert(0, str(ROOT / "tests/import"))
import test_import as importer  # noqa: E402

URL = importer.URL
POLYLANG = re.search(r"^POLYLANG=(\S+)", (ROOT / "bin/docker/setup.sh").read_text(), re.M)[1]
NEW_PAGES = {
    (language, "/" + "".join(f"{part}/" for part in (language if language != "id" else "",
                                                   slugs[index] if key != "home" else "") if part))
    for key, slugs in importer.SLUGS.items()
    for index, language in enumerate(importer.LANGUAGES)
}

php = None
old = {}


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args):
        return None


def visit(path):
    """What an anonymous visitor gets: status, redirect target and body."""
    try:
        with urllib.request.build_opener(NoRedirect).open(URL + path, timeout=120) as response:
            return response.status, None, response.read().decode("utf-8", "replace")
    except urllib.error.HTTPError as error:
        return error.code, error.headers.get("Location"), error.read().decode("utf-8", "replace")


def seen(path):
    status, location, body = visit(path)
    title = re.search(r"<title>(.*?)</title>", body, re.S)
    return status, location, title and title[1].strip(), importer.visible(body)


def wp(command):
    global php
    php(f"return WP_CLI::runcommand( {json.dumps(command)}, "
        "array( 'return' => true, 'launch' => true, 'exit_error' => true ) );")
    # The command changed the plugins or the theme: a fresh process loads them.
    php.close()
    php = importer.WordPress()


def maintenance_on():
    encoded = base64.b64encode((ROOT / "wp-content/mu-plugins/maintenance.php").read_bytes()).decode()
    php(f"""wp_mkdir_p( WPMU_PLUGIN_DIR );
        return file_put_contents( WPMU_PLUGIN_DIR . '/maintenance.php', base64_decode( '{encoded}' ) );""")


def maintenance_off():
    php("return unlink( WPMU_PLUGIN_DIR . '/maintenance.php' );")


def site_settings():
    return php("""return array(
        'theme' => get_stylesheet(),
        'plugins' => array_values( get_option( 'active_plugins' ) ),
        'show_on_front' => get_option( 'show_on_front' ),
        'page_on_front' => (int) get_option( 'page_on_front' ),
    );""")


def setUpModule():
    global php
    php = importer.WordPress()
    if php("return function_exists( 'PLL' ) || function_exists( 'mude_core_languages' );"):
        raise unittest.SkipTest("this copy was already used: build it again with bin/site-copy.sh")
    old["settings"] = site_settings()
    old["pages"] = php("""$pages = array();
        foreach ( get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 'numberposts' => -1 ) ) as $p ) {
            $pages[ $p->ID ] = wp_make_link_relative( get_permalink( $p ) );
        }
        return $pages;""")
    old["paths"] = sorted(set(old["pages"].values()) | {"/", "/de/", "/en/"})
    old["seen"] = {path: seen(path) for path in old["paths"]}


def tearDownModule():
    if php:
        php_process, globals()["php"] = php, None
        php_process.close()


class Rehearsal(unittest.TestCase):
    """The steps run in the order of their numbers, and each needs the one before."""

    def check_new_site(self):
        for language, path in sorted(NEW_PAGES):
            with self.subTest(path=path):
                status, location, body = visit(path)
                self.assertEqual(status, 200, location)
                self.assertIn(f'<html lang="{language}', body)
                outside = [address for address in re.findall(
                    r'<(?:script|img|iframe|source)[^>]+?src="((?:https?:)?//[^"]+)"'
                    r'|<link[^>]+?rel=["\'](?:stylesheet|preload|preconnect)["\'][^>]*?href=["\']((?:https?:)?//[^"\']+)',
                    body) for address in address if address and not address.startswith(URL)]
                self.assertEqual(outside, [])

    def test_1_cutover(self):
        maintenance_on()
        wp(f"plugin install polylang --version={POLYLANG} --activate")
        # Polylang now redirects to its wizard, which would end the next WP-CLI command without a message.
        wp("transient delete pll_activation_redirect")
        php("""foreach ( array( 'id' => array( 'Bahasa Indonesia', 'id_ID' ), 'de' => array( 'Deutsch', 'de_DE' ),
                'en' => array( 'English', 'en_GB' ) ) as $code => list( $name, $locale ) ) {
            $done = PLL()->model->languages->add( array( 'slug' => $code, 'name' => $name, 'locale' => $locale,
                'term_group' => array_search( $code, array( 'id', 'de', 'en' ), true ) ) );
            if ( is_wp_error( $done ) ) { throw new Exception( $done->get_error_message() ); }
        }
        return true;""")
        wp("plugin install /packages/mude-core.zip --activate")
        wp("theme install /packages/mude.zip --activate")
        self.assertEqual(site_settings()["theme"], "mude")
        self.assertTrue(php("return function_exists( 'mude_core_languages' );"), "mude-core is not active")
        php(f"""foreach ( json_decode( '{json.dumps(list(map(int, old["pages"])))}' ) as $id ) {{
            wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) );
        }}
        return true;""")
        self.assertEqual(visit("/")[0], 503)
        admin = importer.Admin()
        # What the import screen asks for: give every old entry that holds a new address another one.
        holders = [int(found) for found in re.findall(r"\(ID (\d+)", importer.visible(admin.screen()))]
        old["renamed"] = php(f"""$renamed = array();
            foreach ( json_decode( '{json.dumps(holders)}' ) as $id ) {{
                $renamed[ $id ] = get_post_field( 'post_name', $id );
                wp_update_post( array( 'ID' => $id, 'post_name' => $renamed[ $id ] . '-lama' ) );
            }}
            return $renamed;""")
        if old["renamed"]:
            print(f"\nrenamed to free an address: {old['renamed']}")
        admin.run_until_done()
        for plugin in old["settings"]["plugins"]:
            wp(f"plugin deactivate {plugin.split('/')[0].removesuffix('.php')}")
        maintenance_off()

    def test_2_new_site(self):
        self.check_new_site()
        new_paths = {path for _, path in NEW_PAGES}
        for path in set(old["paths"]) - new_paths:
            with self.subTest(old=path):
                self.assertEqual(seen(path)[:2], (404, None))

    def test_3_an_editor_saves_a_change(self):
        editor_login = {"MUDE_ADMIN_USER": "copy-editor",
                        "MUDE_ADMIN_PASSWORD": importer.secret("MUDE_EDITOR_PASSWORD")}
        with mock.patch.dict(os.environ, editor_login):
            editor = importer.Admin()
        nonce = editor.get("/wp-admin/admin-ajax.php?action=rest-nonce")[1]
        page = php("return (int) get_option( 'mude_import' )['page:about:id'];")
        content = php(f"return get_post_field( 'post_content', {page} );")
        changed = content.replace("</p>", " Latihan.</p>", 1)
        self.assertNotEqual(changed, content)
        request = urllib.request.Request(
            f"{URL}/wp-json/wp/v2/pages/{page}", json.dumps({"content": changed}).encode(),
            {"X-WP-Nonce": nonce, "Content-Type": "application/json"})
        with editor.opener.open(request, timeout=120) as response:
            self.assertEqual(response.status, 200)
        self.assertIn("Latihan.", visit("/tentang/")[2])

    def test_4_rollback_brings_the_old_site_back(self):
        old["new"] = php("""$ids = get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 'numberposts' => -1,
                'meta_key' => 'mude_page_key', 'fields' => 'ids', 'lang' => '' ) );
            array_map( 'wp_trash_post', $ids );
            return $ids;""")
        self.assertEqual(len(old["new"]), len(NEW_PAGES))
        php(f"""foreach ( json_decode( '{json.dumps(old["renamed"] or {})}', true ) as $id => $slug ) {{
            wp_update_post( array( 'ID' => $id, 'post_name' => $slug ) );
        }}
        foreach ( json_decode( '{json.dumps(list(map(int, old["pages"])))}' ) as $id ) {{
            wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
        }}
        update_option( 'show_on_front', '{old["settings"]["show_on_front"]}' );
        update_option( 'page_on_front', {old["settings"]["page_on_front"]} );
        return true;""")
        wp(f"theme activate {old['settings']['theme']}")
        for plugin in old["settings"]["plugins"]:
            wp(f"plugin activate {plugin.split('/')[0].removesuffix('.php')}")
        wp("plugin deactivate mude-core polylang")
        # Settings > Permalinks > Save: Polylang leaves its address rules behind.
        wp("rewrite flush")
        self.assertEqual(site_settings(), old["settings"])
        self.assertEqual({path: seen(path)[:3] for path in old["paths"] if seen(path) != old["seen"][path]}, {})

    def test_5_second_try_after_the_rollback(self):
        wp("plugin activate polylang mude-core")
        wp("transient delete pll_activation_redirect")
        wp("theme activate mude")
        php(f"""foreach ( array_map( 'intval', array_keys( json_decode( '{json.dumps(old["renamed"] or {})}', true ) ) ) as $id ) {{
            wp_update_post( array( 'ID' => $id, 'post_name' => get_post_field( 'post_name', $id ) . '-lama' ) );
        }}
        foreach ( json_decode( '{json.dumps(list(map(int, old["pages"])))}' ) as $id ) {{
            wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) );
        }}
        foreach ( json_decode( '{json.dumps(old["new"])}' ) as $id ) {{
            wp_untrash_post( $id );
            wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
        }}
        update_option( 'show_on_front', 'page' );
        update_option( 'page_on_front', (int) get_option( 'mude_import' )['page:home:id'] );
        return true;""")
        for plugin in old["settings"]["plugins"]:
            wp(f"plugin deactivate {plugin.split('/')[0].removesuffix('.php')}")
        self.check_new_site()


if __name__ == "__main__":
    unittest.main(failfast=True, verbosity=2)
