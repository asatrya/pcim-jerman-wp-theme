"""TASK-024: article template and 404 page in three languages, against a running site.

    bin/mulai.sh
    python3 tests/artikel-404/test_artikel_404.py

Another instance: COMPOSE_PROJECT_NAME=mude-dua MUDE_URL=http://localhost:8089 python3 ...

The test creates temporary posts, pages and one attachment (slug prefix "tguji24-") through
bin/wp.sh and deletes them by ID. While it runs, its articles show on a front page that lists posts.
It also writes a must-use plugin that acts only on requests carrying this run's secret header, and
removes it at the end. It switches Polylang or mude-core off for those requests only.

To see the tests fail, break the site for every request of the run:
    MUDE_GANGGUAN=tanpa-penutup   the theme no longer closes archives, search and feeds
    MUDE_GANGGUAN=tanggal         the day of an article date is wrong
    MUDE_GANGGUAN=komentar        comments are open
    MUDE_GANGGUAN=tanpa-polylang  one language only
    MUDE_GANGGUAN=luar            a page sets a cookie and loads a foreign script
    MUDE_GANGGUAN=pratinjau       previews answer 404

The Editor tests read MUDE_EDITOR_PASSWORD from the environment or from .env and never print it.
"""

import base64
from concurrent.futures import ThreadPoolExecutor
import html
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
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
URL = os.environ.get("MUDE_URL", "http://localhost:8088").rstrip("/")
GANGGUAN = os.environ.get("MUDE_GANGGUAN", "")
P = "tguji24-" + secrets.token_hex(3)
SECRET = secrets.token_hex(12)
MU = f"{P}-gangguan.php"
HOMES = {"id": "/", "de": "/de/", "en": "/en/"}
BRAND = "Muhammadiyah Deutschland e.V."
ALLOWED_LINK_HOSTS = {"www.instagram.com", "www.youtube.com", "muhammadiyahjerman.substack.com"}
NOT_FOUND = {
    "id": (
        "Halaman tidak ditemukan",
        "Alamat yang Anda buka tidak ada di situs ini.",
        "Halaman itu mungkin sudah dipindahkan atau dihapus. Pilih halaman dari menu, atau mulai dari beranda.",
        "Ke beranda",
    ),
    "de": (
        "Seite nicht gefunden",
        "Die aufgerufene Adresse gibt es auf dieser Website nicht.",
        "Die Seite wurde vielleicht verschoben oder gelöscht. Wählen Sie eine Seite im Menü oder beginnen Sie auf der Startseite.",
        "Zur Startseite",
    ),
    "en": (
        "Page not found",
        "The address you opened does not exist on this website.",
        "The page may have been moved or deleted. Choose a page from the menu, or start at the home page.",
        "Go to the home page",
    ),
}
MONTHS = {
    "id": "Januari Februari Maret April Mei Juni Juli Agustus September Oktober November Desember".split(),
    "de": "Januar Februar März April Mai Juni Juli August September Oktober November Dezember".split(),
    "en": "January February March April May June July August September October November December".split(),
}
DATE = {"id": "{d} {m} 2001", "de": "{d}. {m} 2001", "en": "{d} {m} 2001"}

MU_PLUGIN = r"""<?php
$h = explode( ':', $_SERVER['HTTP_X_TGUJI24'] ?? '' );
if ( 2 !== count( $h ) || 'SECRET' !== $h[0] ) {
	return;
}
$g = $h[1];
if ( 'tanpa-polylang' === $g || 'tanpa-core' === $g ) {
	$x = 'tanpa-polylang' === $g ? 'polylang/polylang.php' : 'mude-core/mude-core.php';
	add_filter( 'option_active_plugins', fn( $a ) => array_values( array_diff( $a, array( $x ) ) ) );
}
add_action( 'after_setup_theme', function () use ( $g ) {
	if ( 'tanpa-penutup' === $g ) {
		remove_action( 'template_redirect', 'mude_tutup_url', 1 );
	}
	if ( 'komentar' === $g ) {
		remove_filter( 'comments_open', '__return_false' );
	}
}, 99 );
if ( 'luar' === $g ) {
	add_action( 'template_redirect', fn() => setcookie( 'tguji24', '1', 0, '/' ), 0 );
	add_action( 'wp_enqueue_scripts', fn() => wp_enqueue_script( 'tguji24', 'https://example.invalid/x.js', array(), null ) );
}
if ( 'pratinjau' === $g ) {
	add_action( 'template_redirect', function () {
		if ( is_preview() ) {
			$GLOBALS['wp_query']->set_404();
			status_header( 404 );
		}
	}, 0 );
}
if ( 'tanggal' === $g ) {
	add_filter( 'get_the_date', fn( $d, $f ) => 'j' === $f ? '99' : $d, 10, 2 );
}
"""

FIXTURES = r"""
$p = 'PREFIX'; $ids = array(); $out = array();
$new = function ( $key, $lang, array $a ) use ( &$ids, &$out, $p ) {
	$i = wp_insert_post( $a + array( 'post_name' => "$p-$key", 'post_title' => "$p $key", 'post_status' => 'publish',
		'post_type' => 'post', 'post_author' => 1, 'post_date' => '2001-03-05 10:00:00',
		'post_content' => "<!-- wp:paragraph --><p>ISI-$key</p><!-- /wp:paragraph -->" ), true );
	if ( is_wp_error( $i ) ) { throw new Exception( $i->get_error_message() ); }
	pll_set_post_language( $i, $lang );
	$ids[] = $i;
	$out[ $key ] = array( 'id' => $i );
	return $i;
};
$tr = array();
foreach ( array( 'id', 'de', 'en' ) as $l ) {
	$tr[ $l ] = $new( "artikel-$l", $l, array( 'post_content' =>
		"<!-- wp:paragraph --><p>ISI-artikel-$l</p><!-- /wp:paragraph -->\n<!--nextpage-->\n<!-- wp:paragraph --><p>HALAMAN-DUA</p><!-- /wp:paragraph -->" ) );
	$new( "laman-$l", $l, array( 'post_type' => 'page' ) );
	$new( "draf-$l", $l, array( 'post_status' => 'draft' ) );
	foreach ( range( 1, 12 ) as $m ) {
		$new( "bulan-$l-$m", $l, array( 'post_date' => sprintf( '2001-%02d-07 10:00:00', $m ) ) );
	}
}
pll_save_post_translations( $tr );
$new( 'tunggal', 'de', array() );
$new( 'draf-laman', 'id', array( 'post_type' => 'page', 'post_status' => 'draft' ) );
$new( 'mirip-lengkap', 'id', array( 'post_type' => 'page' ) );
$old = $new( 'lama', 'id', array() );
wp_update_post( array( 'ID' => $old, 'post_name' => "$p-baru" ) );
$att = wp_insert_attachment( array( 'post_title' => "$p lampiran", 'post_name' => "$p-lampiran", 'post_mime_type' => 'image/jpeg',
	'post_status' => 'inherit', 'post_author' => 2 ), "$p.jpg" );
$ids[] = $att; $out['lampiran'] = array( 'id' => $att );
wp_insert_comment( array( 'comment_post_ID' => $tr['id'], 'comment_content' => "KOMENTAR-$p", 'comment_author' => "PENULIS-$p", 'comment_approved' => 1 ) );
foreach ( $out as $k => $v ) { $out[ $k ]['url'] = get_permalink( $v['id'] ); }
echo wp_json_encode( array( 'ids' => $ids, 'post' => $out ) );
"""

FIX = {}


def wp(*args):
    r = subprocess.run([str(ROOT / "bin" / "wp.sh"), *args], capture_output=True, text=True, timeout=600)
    if r.returncode:
        raise RuntimeError(f"wp {args[0]} failed: {r.stderr[-1500:]}")
    return r.stdout


def setUpModule():
    code = MU_PLUGIN.replace("SECRET", SECRET)
    blob = base64.b64encode(code.encode()).decode()
    wp("eval", f"wp_mkdir_p( WPMU_PLUGIN_DIR ); file_put_contents( WPMU_PLUGIN_DIR . '/{MU}', base64_decode( '{blob}' ) );")
    unittest.addModuleCleanup(wp, "eval", f"@unlink( WPMU_PLUGIN_DIR . '/{MU}' );")
    # Deleting by slug prefix too covers a fixture script that stops half way.
    unittest.addModuleCleanup(
        wp, "eval",
        "global $wpdb; foreach ( $wpdb->get_col( $wpdb->prepare( \"SELECT ID FROM $wpdb->posts WHERE post_title LIKE %s\", "
        f"$wpdb->esc_like( '{P} ' ) . '%' ) ) as $i ) {{ wp_delete_post( (int) $i, true ); }}",
    )
    FIX.update(json.loads(wp("eval", FIXTURES.replace("PREFIX", P)).strip().splitlines()[-1]))


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args):
        return None


class Response:
    def __init__(self, raw):
        self.status = raw.code
        self.headers = raw.headers
        self.body = raw.read().decode("utf-8", "replace")

    def first(self, pattern):
        m = re.search(pattern, self.body, re.S)
        return html.unescape(m.group(1).strip()) if m else None

    @property
    def lang(self):
        return self.first(r'<html lang="([^"]*)"')

    @property
    def h1(self):
        return self.first(r"<h1[^>]*>(.*?)</h1>")

    @property
    def main(self):
        return self.first(r'<main id="isi"[^>]*>(.*?)</main>') or ""


def open_url(opener, path, data=None, headers=None):
    url = path if path.startswith("http") else URL + path
    req = urllib.request.Request(url, data=data, headers=headers or {})
    try:
        return Response(opener.open(req, timeout=120))
    except urllib.error.HTTPError as e:
        return Response(e)


ANONYMOUS = urllib.request.build_opener(NoRedirect)


def get(path, fault=None, data=None):
    fault = fault or GANGGUAN
    headers = {"X-Tguji24": f"{SECRET}:{fault}"} if fault else {}
    return open_url(ANONYMOUS, path, data, headers)


def get_all(paths):
    with ThreadPoolExecutor(4) as pool:
        return list(pool.map(get, paths))


def path_of(key):
    return urllib.parse.urlsplit(FIX["post"][key]["url"]).path


def pid(key):
    return FIX["post"][key]["id"]


class Base(unittest.TestCase):
    def assertNotFoundPage(self, path, lang, r=None):
        r = r or get(path)
        self.assertEqual(r.status, 404, f"{path}: status {r.status}, Location {r.headers.get('Location')}")
        self.assertIsNone(r.headers.get("Location"), path)
        self.assertEqual(r.lang, lang, path)
        title, lead, hint, button = NOT_FOUND[lang]
        self.assertEqual(r.h1, title, path)
        self.assertEqual(r.first(r"<title>(.*?)</title>"), f"{title} | {BRAND}", path)
        for text in (lead, hint):
            self.assertIn(text, r.main, path)
        self.assertEqual(r.first(r'<a class="btn" href="([^"]*)">' + button), URL + HOMES[lang], path)
        self.assertTrue(r.headers.get("Content-Type", "").startswith("text/html"), path)
        self.assertIsNone(r.headers.get("Set-Cookie"), path)
        return r

    def each(self, cases):
        for (path, lang), r in zip(cases, get_all([path for path, _ in cases])):
            with self.subTest(path=path):
                self.assertNotFoundPage(path, lang, r)


class NotFound(Base):
    def test_unknown_paths(self):
        self.each([
            (f"/{P}-x", "id"), (f"/{P}-x/", "id"), (f"/de/{P}-x", "de"), (f"/de/{P}-x/", "de"),
            (f"/en/{P}-x", "en"), (f"/en/{P}-x/", "en"), ("/de/unknown/deeper/", "de"), ("/en/unknown/deeper", "en"),
            ("/id/", "id"), ("/id/nope/", "id"), ("/de/%C3%BCber-x/", "de"), ("/%E2%9C%93", "id"),
            ("/de//nope", "de"), ("/de/%3Cscript%3Ealert(1)%3C/script%3E", "de"), ("/index.php/nope", "id"),
            ("/nope.php", "id"), ("/nope.html", "id"),
        ])

    def test_old_site_addresses(self):
        self.each([
            ("/anggaran-dasar/", "id"), ("/sang-surya", "id"), ("/category/berita/", "id"), ("/tag/x/", "id"),
            ("/2022/06/08/some-post/", "id"), ("/home-2/", "id"), ("/elementor/", "id"), ("/jnews/", "id"),
            ("/wp-content/uploads/2022/06/missing.jpg", "id"), ("/wp-content/uploads/elementor/css/post-1.css", "id"),
            ("/wp-content/themes/jnews/style.css", "id"), ("/?p=99999999", "id"), ("/?page_id=99999999", "id"),
            ("/de/?p=99999999", "de"), ("/en/?page_id=99999999", "en"), ("/page/99/", "id"),
        ])

    def test_archives_author_search_and_feeds_are_closed(self):
        self.each([
            ("/?author=1", "id"), ("/?author=2", "id"), ("/?author_name=admin", "id"), ("/author/admin/", "id"),
            ("/author/admin", "id"), ("/de/author/admin/", "de"), ("/en/?author=1", "en"),
            ("/?s=x", "id"), ("/?s=", "id"), ("/de/?s=x", "de"), ("/en/?s=x", "en"), ("/search/x/", "id"),
            ("/feed", "id"), ("/feed/", "id"), ("/?feed=rss2", "id"), ("/de/feed/", "de"), ("/en/feed/", "en"),
            ("/comments/feed/", "id"), (path_of("artikel-id") + "feed/", "id"), ("/wp-rss2.php", "id"),
            ("/category/uncategorized/", "id"), ("/?cat=1", "id"), ("/2001/", "id"), ("/?m=200103", "id"),
        ])

    def test_attachment_pages_are_closed(self):
        self.each([(f"/{P}-lampiran/", "id"), (f"/{P}-lampiran", "id"), (f"/?attachment_id={pid('lampiran')}", "id"),
                   (f"/?p={pid('lampiran')}", "id")])

    def test_lists_and_further_pages_are_closed(self):
        self.each([("/?post_type=attachment", "id"), ("/de/?post_type=attachment", "de"), ("/?post_type=post", "id"),
                   ("/de/?post_type=post", "de"), ("/en/?post_type=post", "en"),
                   ("/page/2/", "id"), ("/en/page/2/", "en"), (path_of("laman-de") + "page/2/", "de")])

    def test_drafted_page_is_gone(self):
        self.each([(f"/{P}-draf-laman/", "id"), (f"/?page_id={pid('draf-laman')}", "id"),
                   (f"/?p={pid('draf-id')}", "id"), (f"/?page_id={pid('draf-laman')}&preview=true", "id")])

    def test_no_guessing_of_similar_slugs(self):
        self.each([(f"/{P}-mirip/", "id"), (f"/{P}-mirip", "id"), (f"/{P}-artikel/", "id")])

    def test_removed_sitemaps(self):
        self.each([("/wp-sitemap-users-1.xml", "id"), ("/wp-sitemap-taxonomies-category-1.xml", "id"),
                   ("/?sitemap=users", "id")])


class LatestPostsFront(Base):
    """A front page that lists the latest posts, as on a site before the import."""

    def test_the_language_homes_answer_and_the_lists_are_closed(self):
        front = wp("eval", "echo get_option( 'show_on_front' ) . ' ' . (int) get_option( 'page_on_front' );").split()
        show = ("update_option( 'show_on_front', '%s' ); update_option( 'page_on_front', %s );"
                " PLL()->model->clean_languages_cache();")
        self.addCleanup(wp, "eval", show % tuple(front))
        wp("eval", show % ("posts", 0))
        for lang, path in HOMES.items():
            with self.subTest(path=path):
                r = get(path)
                self.assertEqual((r.status, r.lang), (200, lang))
        # Only the status: after an import, the home button still names the page "beranda".
        for lang, path in HOMES.items():
            with self.subTest(path=f"{path}?post_type=post"):
                r = get(f"{path}?post_type=post")
                self.assertEqual((r.status, r.lang, r.headers.get("Location")), (404, lang, None))


class NeverRedirect(Base):
    """ADR-008: an address the site does not have answers 404, without a redirect."""

    def test_wrong_language_prefix(self):
        self.each([("/de" + path_of("artikel-id"), "de"), ("/en" + path_of("laman-id"), "en")])

    def test_renamed_article(self):
        self.each([(f"/{P}-lama/", "id")])

    def test_login_shortcuts(self):
        self.each([("/login", "id"), ("/admin", "id"), ("/dashboard", "id")])

    def test_embed_of_an_unknown_address(self):
        for path, lang in ((f"/{P}-x/embed/", "id"), (f"/de/{P}-x/embed/", "de")):
            with self.subTest(path=path):
                r = get(path)
                self.assertEqual(r.status, 404, path)
                text = re.sub(r"\s+", " ", re.sub(r"<(script|style)\b.*?</\1>|<[^>]+>", " ", r.body, flags=re.S))
                self.assertTrue(NOT_FOUND[lang][1] in r.body, f"{path} is not the 404 page of the theme: {text[:200]}")


class Article(Base):
    def test_three_languages(self):
        date = {"id": "5 Maret 2001", "de": "5. März 2001", "en": "5 March 2001"}
        for lang in HOMES:
            with self.subTest(lang=lang):
                path = path_of(f"artikel-{lang}")
                self.assertEqual(path, ("" if lang == "id" else f"/{lang}") + f"/{P}-artikel-{lang}/")
                r = get(path)
                self.assertEqual(r.status, 200)
                self.assertEqual(r.lang, lang)
                self.assertEqual(r.h1, f"{P} artikel-{lang}")
                self.assertEqual(r.first(r"<title>(.*?)</title>"), f"{P} artikel-{lang} | {BRAND}")
                self.assertIn(f'<time datetime="2001-03-05">{date[lang]}</time>', r.main)
                self.assertIn(f"ISI-artikel-{lang}", r.main)
                self.assertNotIn("HALAMAN-DUA", r.main)
                for other in HOMES:
                    self.assertIn(f'href="{URL}{path_of("artikel-" + other)}" lang="{other}"', r.body)
                second = get(path + "2/")
                self.assertEqual(second.status, 200)
                self.assertIn("HALAMAN-DUA", second.main)

    def test_every_month_in_every_language(self):
        cases = [(lang, number, month) for lang in HOMES for number, month in enumerate(MONTHS[lang], 1)]
        pages = get_all([path_of(f"bulan-{lang}-{number}") for lang, number, _ in cases])
        for (lang, number, month), r in zip(cases, pages):
            with self.subTest(lang=lang, month=number):
                self.assertEqual(r.first(r"<time [^>]*>(.*?)</time>"), DATE[lang].format(d=7, m=month))

    def test_missing_translation_leads_to_that_home_page(self):
        r = get(path_of("tunggal"))
        self.assertEqual(r.status, 200)
        for lang in ("id", "en"):
            self.assertIn(f'href="{URL}{HOMES[lang]}" lang="{lang}"', r.body)

    def test_no_comments_and_no_author(self):
        r = get(path_of("artikel-id"))
        for text in (f"KOMENTAR-{P}", f"PENULIS-{P}", "commentform", "wp-comments-post", "/author/", "admin"):
            self.assertNotIn(text, r.main, text)

    def test_comments_are_refused(self):
        form = urllib.parse.urlencode({"comment_post_ID": pid("artikel-id"), "author": "tguji24",
                                       "email": "tguji24@example.com", "comment": f"kirim {P}"}).encode()
        self.assertEqual(get("/wp-comments-post.php", data=form).status, 403)


class Privacy(unittest.TestCase):
    def test_no_cookie_and_nothing_from_other_hosts(self):
        host = urllib.parse.urlsplit(URL).netloc
        for path in (f"/{P}-x/", f"/de/{P}-x/", path_of("artikel-id"), path_of("artikel-en")):
            with self.subTest(path=path):
                r = get(path)
                self.assertIsNone(r.headers.get("Set-Cookie"))
                loaded = re.findall(r"""<(?:script|img|iframe|source|video|audio)\b[^>]*?\ssrc=["']([^"']+)""", r.body)
                loaded += [re.search(r"""href=["']([^"']+)""", tag).group(1)
                           for tag in re.findall(r"<link\b[^>]*>", r.body)
                           if re.search(r"""rel=["'](stylesheet|preload|preconnect|dns-prefetch|icon)""", tag)]
                self.assertEqual({urllib.parse.urlsplit(u).netloc or host for u in loaded} - {host}, set())
                links = {urllib.parse.urlsplit(u).netloc for u in re.findall(r'<a\b[^>]*href="(https?://[^"]+)"', r.body)}
                self.assertEqual(links - ALLOWED_LINK_HOSTS - {host}, set())


class StillWorking(unittest.TestCase):
    def test_front_pages_and_pages(self):
        for lang, home in HOMES.items():
            with self.subTest(lang=lang):
                for path in (home, path_of(f"laman-{lang}")):
                    r = get(path)
                    self.assertEqual((r.status, r.lang), (200, lang), path)

    def test_plain_query_of_a_published_page_reaches_it(self):
        r = get(f"/?page_id={pid('laman-id')}")
        self.assertEqual((r.status, r.headers.get("Location")), (301, FIX["post"]["laman-id"]["url"]))

    def test_sitemap(self):
        index = get("/wp-sitemap.xml")
        self.assertEqual(index.status, 200)
        maps = re.findall(r"<loc>([^<]+)</loc>", index.body)
        self.assertTrue(maps)
        urls = []
        for loc in maps:
            self.assertNotRegex(loc, "users|taxonomies")
            r = get(loc)
            self.assertEqual(r.status, 200, loc)
            urls += re.findall(r"<loc>([^<]+)</loc>", r.body)
        for key in ("artikel-id", "laman-id", "laman-de", "laman-en"):
            self.assertIn(FIX["post"][key]["url"], urls)
        for url in urls:
            self.assertNotRegex(url, rf"/author/|/category/|{P}-(draf|lampiran)")

    def test_login_and_admin(self):
        self.assertEqual(get("/wp-login.php").status, 200)
        r = get("/wp-admin/")
        self.assertEqual(r.status, 302)
        self.assertIn("/wp-login.php", r.headers["Location"])


class Shortlinks(unittest.TestCase):
    def test_every_advertised_shortlink_leads_to_the_page(self):
        for key in ("laman-id", "laman-de", "laman-en", "artikel-id", "artikel-de"):
            with self.subTest(key=key):
                r = get(path_of(key))
                links = re.findall(r"""<link rel=['"]shortlink['"] href=['"]([^'"]+)""", r.body)
                links += re.findall(r"<([^>]+)>; rel=shortlink", ", ".join(r.headers.get_all("Link") or []))
                for link in set(html.unescape(u) for u in links):
                    s = get(link)
                    target = s.headers.get("Location") if s.status == 301 else link
                    self.assertEqual((s.status in (200, 301), target in (link, FIX["post"][key]["url"])), (True, True),
                                     f"shortlink {link} of {path_of(key)}: {s.status} {s.headers.get('Location')}")


class UserAccounts(unittest.TestCase):
    """A user name is half of a login: visitors get none."""

    def test_user_routes_are_refused(self):
        for path in ("/wp-json/wp/v2/users", "/wp-json/wp/v2/users/1", "/wp-json/WP/V2/USERS/1",
                     "/?rest_route=/wp/v2/users", "/de/?rest_route=/wp/v2/users/1"):
            with self.subTest(path=path):
                self.assertEqual(get(path).status, 401)

    def test_no_author_through_embed_or_oembed(self):
        r = get(f"/wp-json/wp/v2/posts/{pid('artikel-id')}?_embed=author")
        self.assertEqual(r.status, 200)
        self.assertEqual([a.get("code") for a in json.loads(r.body)["_embedded"]["author"]], ["mude_core_pengguna"])
        url = urllib.parse.quote(FIX["post"]["artikel-id"]["url"], safe="")
        for extra in ("", "&format=xml"):
            r = get(f"/wp-json/oembed/1.0/embed?url={url}{extra}")
            self.assertEqual(r.status, 200)
            self.assertNotRegex(r.body, "author_(name|url)")

    def test_a_batch_request_for_users_is_answered_not_a_crash(self):
        headers = {"Content-Type": "application/json"}
        if GANGGUAN:
            headers["X-Tguji24"] = f"{SECRET}:{GANGGUAN}"
        data = json.dumps({"requests": [{"method": "POST", "path": "/wp/v2/users"}]}).encode()
        r = open_url(ANONYMOUS, "/wp-json/batch/v1", data, headers)
        self.assertEqual(r.status, 207, r.body[:300])


class WithoutPlugins(unittest.TestCase):
    """docs/TEST_PLAN.md: no fatal error without the plugin or Polylang."""

    def test_404_and_article_still_load(self):
        for fault in ("tanpa-polylang", "tanpa-core"):
            with self.subTest(fault=fault):
                missing = get(f"/{P}-x/", fault=fault)
                self.assertEqual((missing.status, missing.h1), (404, NOT_FOUND["id"][0]))
                self.assertIn("</footer>", missing.body)
                article = get(path_of("artikel-id"), fault=fault)
                self.assertEqual((article.status, article.h1), (200, f"{P} artikel-id"))
                self.assertIn("5 Maret 2001", article.main)
                self.assertIn("</footer>", article.body)


def editor_password():
    value = os.environ.get("MUDE_EDITOR_PASSWORD")
    env = ROOT / ".env"
    if not value and env.exists():
        for line in env.read_text().splitlines():
            if line.startswith("MUDE_EDITOR_PASSWORD="):
                value = line.split("=", 1)[1].strip().strip("\"'")
    return value


@unittest.skipUnless(editor_password(), "no MUDE_EDITOR_PASSWORD")
class Editor(unittest.TestCase):
    """What an Editor needs must survive the closed addresses."""

    @classmethod
    def setUpClass(cls):
        cls.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        if GANGGUAN:
            cls.opener.addheaders = [("X-Tguji24", f"{SECRET}:{GANGGUAN}")]
        open_url(cls.opener, "/wp-login.php")
        form = urllib.parse.urlencode({"log": "editor", "pwd": editor_password(), "testcookie": "1",
                                       "redirect_to": URL + "/wp-admin/"}).encode()
        r = open_url(cls.opener, "/wp-login.php", form)
        if "wp-admin-bar" not in r.body:
            raise AssertionError(f"Editor login failed with status {r.status}")
        cls.nonce = open_url(cls.opener, "/wp-admin/admin-ajax.php?action=rest-nonce").body.strip()

    def rest(self, route, payload=None):
        headers = {"X-WP-Nonce": self.nonce, "Content-Type": "application/json"}
        data = json.dumps(payload).encode() if payload is not None else None
        r = open_url(self.opener, "/wp-json" + route, data, headers)
        self.assertIn(r.status, (200, 201), f"{route}: {r.body[:200]}")
        return json.loads(r.body)

    def test_admin_screens(self):
        for screen in ("", "edit.php", "edit.php?post_type=page", "post-new.php", "post-new.php?post_type=page",
                       f"post.php?post={pid('laman-id')}&action=edit", "upload.php",
                       "edit.php?post_type=mude_pengurus", "edit.php?post_type=mude_foto"):
            with self.subTest(screen=screen):
                r = open_url(self.opener, "/wp-admin/" + screen)
                self.assertEqual(r.status, 200)
                self.assertNotIn("wp-die-message", r.body)

    def test_block_editor_rest(self):
        for route in (f"/wp/v2/pages/{pid('laman-id')}?context=edit", f"/wp/v2/posts/{pid('draf-de')}?context=edit",
                      "/wp/v2/users/me?context=edit", "/wp/v2/users?who=authors", "/wp/v2/types?context=edit",
                      "/wp/v2/taxonomies?context=edit", "/wp/v2/media?context=edit&per_page=1",
                      f"/wp/v2/search?search={P}"):
            with self.subTest(route=route):
                self.rest(route)

    def test_preview_of_drafts(self):
        for key, lang in (("draf-id", "id"), ("draf-de", "de"), ("draf-en", "en"), ("draf-laman", "id")):
            with self.subTest(key=key):
                kind = "pages" if key == "draf-laman" else "posts"
                link = self.rest(f"/wp/v2/{kind}/{pid(key)}?context=edit")["link"]
                r = open_url(self.opener, link + ("&" if "?" in link else "?") + "preview=true")
                self.assertEqual((r.status, r.lang), (200, lang), link)
                self.assertIn(f"ISI-{key}", r.main)

    def test_preview_of_unsaved_changes(self):
        for key, kind in (("laman-de", "pages"), ("tunggal", "posts")):
            with self.subTest(key=key):
                saved = self.rest(f"/wp/v2/{kind}/{pid(key)}/autosaves",
                                  {"content": f"<p>BELUM-TERBIT-{key}</p>", "title": f"{P} {key}"})
                r = open_url(self.opener, saved["preview_link"])
                self.assertEqual(r.status, 200, saved["preview_link"])
                self.assertIn(f"BELUM-TERBIT-{key}", r.main)


if __name__ == "__main__":
    unittest.main()
