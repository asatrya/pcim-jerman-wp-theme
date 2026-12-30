"""TASK-021 and TASK-027: locked layout and free items of the text sections, against a running site.

    bin/start.sh
    python3 tests/patterns/test_patterns.py

Another instance: COMPOSE_PROJECT_NAME=mude-second MUDE_URL=http://localhost:8089 python3 ...

The test makes its own temporary copy of the 27 pages of the filter mude_core_initial_pages
and deletes them at the end, so it does not change pages that exist. It sets the term of
office for one test and puts the option back. The expected texts come from
prototype/src/template.html and prototype/src/translations.py.

tests/patterns/browser_test.js covers what only the block editor shows.

"""

import base64
import http.cookiejar
import json
import os
import re
import secrets
import subprocess
import sys
import unittest
import urllib.error
import urllib.parse
import urllib.request
import xmlrpc.client
from concurrent.futures import ThreadPoolExecutor
from html.parser import HTMLParser
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
URL = os.environ.get("MUDE_URL", "http://localhost:8088").rstrip("/")
sys.dont_write_bytecode = True
sys.path.insert(0, str(ROOT / "prototype/src"))
from translations import ROWS  # noqa: E402

TRANSLATIONS = {row[0]: {"de": row[1], "en": row[2]} for row in ROWS}
LANGUAGES = ("id", "de", "en")
# Page key => slugs in id, de, en (the contract of the conversion).
SLUGS = {
    "home": ("", "", ""),
    "about": ("tentang", "ueber-uns", "about-us"),
    "foundations": ("landasan", "grundlagen", "foundations"),
    "history": ("sejarah", "geschichte", "history"),
    "board": ("pengurus", "vorstand", "board"),
    "programme": ("program-galeri", "programm-galerie", "programme-gallery"),
    "contact": ("kontak", "kontakt", "contact"),
    "legal-notice": ("informasi-hukum", "impressum", "legal-notice"),
    "privacy": ("privasi", "datenschutz", "privacy"),
}
# Areas that the plugin data fills. The prototype fills them by script, so its markup is empty.
DATA_IDS = {"summary", "chairs", "executives", "advisers", "departments", "load-more"}
DATA_CLASSES = {"photo-gallery"}
# Prototype texts that no block holds: fixed names and addresses, and texts of the administrator.
NOT_EDITABLE = {
    "home": {"muhammadiyah.de", "Instagram", "YouTube", "Newsletter"},
    "legal-notice": {
        "muhammadiyah.de",
        "Belum diisi: nama pengurus yang tercatat di register",
        "Belum diisi: pengadilan register dan nomor VR",
        "Belum diisi: nama dan alamat",
    },
    "privacy": {"muhammadiyah.de", "Belum diisi: penyedia hosting, catatan server, dan hak pengguna menurut DSGVO"},
}
VOID = {"meta", "link", "br", "img", "input", "hr", "source", "path", "rect", "circle", "stop", "wbr"}


def normal(text):
    return " ".join(text.split())


class Texts(HTMLParser):
    """Text nodes, aria-labels and internal links inside one element of a document."""

    def __init__(self, html, attribute, value):
        super().__init__()
        self.scope = (attribute, value)
        self.stack = []
        self.texts, self.labels, self.links = [], [], []
        self.node = ""
        self.feed(html)
        self.flush()

    def flush(self):
        if normal(self.node) and any(e["in"] for e in self.stack) and not any(e["skip"] for e in self.stack):
            self.texts.append(normal(self.node))
        self.node = ""

    def handle_starttag(self, tag, attrs):
        self.flush()
        attrs = dict(attrs)
        element = {
            "tag": tag,
            "in": attrs.get(self.scope[0]) == self.scope[1],
            "skip": tag in ("svg", "script", "style")
            or attrs.get("id") in DATA_IDS
            or bool(DATA_CLASSES & set((attrs.get("class") or "").split())),
        }
        inside = element["in"] or any(e["in"] for e in self.stack)
        if inside and not any(e["skip"] for e in self.stack):
            if attrs.get("aria-label"):
                self.labels.append(attrs["aria-label"])
            if tag == "a" and attrs.get("href"):
                self.links.append(attrs["href"])
        if tag not in VOID:
            self.stack.append(element)

    def handle_startendtag(self, tag, attrs):
        self.handle_starttag(tag, attrs)
        if tag not in VOID:
            self.stack.pop()

    def handle_endtag(self, tag):
        self.flush()
        for index in range(len(self.stack) - 1, -1, -1):
            if self.stack[index]["tag"] == tag:
                del self.stack[index:]
                break

    def handle_data(self, data):
        self.node += data


# Page key => the address of the page in the prototype (data-page).
ROUTES = {"home": "beranda", "about": "tentang", "foundations": "landasan", "history": "sejarah", "board": "pengurus", "programme": "program", "contact": "kontak", "legal-notice": "impressum", "privacy": "privasi"}


def prototype(key):
    """The page of the prototype as its build script makes it, without the gallery."""
    template = (ROOT / "prototype/src/template.html").read_text()
    template = re.sub(
        r"@@SIGN\|(.*?)\|(.*?)@@",
        lambda m: f'<div class="sign"><div class="bar">{m[2]}</div><div class="tab"><span>muhammadiyah.de</span></div></div>',
        template,
    ).replace("@@GALLERY@@", "")
    return Texts(template, "data-page", ROUTES[key])


def expected(key, language):
    """(texts, aria-labels) that a visitor gets, with the two agreed differences."""
    page = prototype(key)

    def translate(text):
        browser_sentence = " Pilihan bahasa disimpan di browser Anda."
        removed = text.endswith(browser_sentence)
        if language != "id":
            text = TRANSLATIONS.get(text, {}).get(language, text)
        if removed:
            # docs/PRD.md: the sentence about the stored language choice is removed. It is the last one.
            text = re.sub(r"(?<=\.)[^.]+\.$", "", text)
        return text

    return [translate(t) for t in page.texts], [translate(t) for t in page.labels]


def password(name):
    if os.environ.get(name):
        return os.environ[name]
    lines = (ROOT / ".env").read_text().splitlines()
    return [line.split("=", 1)[1] for line in lines if line.startswith(name + "=")][-1]


# One long-running WordPress process: starting WP-CLI for every step takes seconds.
SERVER = r"""
while ( false !== ( $line = fgets( STDIN ) ) ) {
	wp_cache_flush();
	wp_set_current_user( get_user_by( 'login', 'admin' )->ID );
	try {
		$result = array( 'ok' => eval( base64_decode( trim( $line ) ) ) );
	} catch ( Throwable $e ) {
		$result = array( 'error' => $e->getMessage() );
	}
	echo '@@', base64_encode( wp_json_encode( $result ) ), "\n";
	flush();
}
"""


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


def literal(value):
    """A PHP expression for a JSON value."""
    encoded = base64.b64encode(json.dumps(value).encode()).decode()
    return f"json_decode( base64_decode( '{encoded}' ), true )"


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None


class Client:
    def __init__(self, user=None, secret=None):
        self.jar = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar), NoRedirect)
        self.nonce = None
        if user:
            self.request("/wp-login.php")
            status, _, headers = self.request("/wp-login.php", {"log": user, "pwd": secret, "testcookie": "1"})
            if status != 302 or "wp-login" in headers.get("Location", ""):
                raise RuntimeError(f"login failed for {user}")
            self.nonce = self.request("/wp-admin/admin-ajax.php?action=rest-nonce")[1].strip()

    def request(self, path, data=None, headers=None, method=None):
        """Returns (status, body, headers) without following redirects."""
        url = path if path.startswith("http") else URL + path
        if isinstance(data, dict):
            data = urllib.parse.urlencode(data).encode()
        request = urllib.request.Request(url, data=data, headers=headers or {}, method=method)
        try:
            response = self.opener.open(request, timeout=180)
        except urllib.error.HTTPError as error:
            response = error
        with response:
            return response.status, response.read().decode("utf-8", "replace"), response.headers

    def rest(self, method, route, body=None):
        status, text, _ = self.request(
            f"/?rest_route={route}",
            None if body is None else json.dumps(body).encode(),
            {"X-WP-Nonce": self.nonce, "Content-Type": "application/json"},
            method,
        )
        return status, json.loads(text)


def setUpModule():
    global php, TAG, PAGES, EDITOR
    php = WordPress()
    unittest.addModuleCleanup(php.close)
    home = php("return get_option( 'home' );")
    if home.rstrip("/") != URL:
        raise RuntimeError(f"bin/wp.sh runs in the site {home}, not {URL}. Set COMPOSE_PROJECT_NAME.")
    TAG = secrets.token_hex(3)
    # Temporary copies. The theme takes the oldest page of a key, so existing pages keep their links.
    unittest.addModuleCleanup(
        php,
        f"foreach ( get_posts( array( 'post_type' => 'page', 'post_status' => array_values( get_post_stati() ), 'numberposts' => -1, 'lang' => '',"
        f" 'meta_key' => 'mude_test_pattern', 'meta_value' => '{TAG}', 'fields' => 'ids' ) ) as $id ) {{ wp_delete_post( $id, true ); }} return true;",
    )
    pages = php(
        "$result = array(); foreach ( apply_filters( 'mude_core_initial_pages', array() ) as $p ) {"
        " $id = wp_insert_post( wp_slash( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => $p['title'],"
        f" 'post_name' => 'test-pattern-{TAG}-' . $p['key'] . '-' . $p['language'], 'post_content' => $p['content'],"
        f" 'meta_input' => array( 'mude_page_key' => $p['key'], 'mude_test_pattern' => '{TAG}' ) ) ), true );"
        " pll_set_post_language( $id, $p['language'] );"
        " $result[] = array( 'id' => $id, 'key' => $p['key'], 'language' => $p['language'], 'content' => get_post( $id )->post_content,"
        " 'url' => get_permalink( $id ) ); } return $result;"
    )
    PAGES = {(p["key"], p["language"]): p for p in pages}
    EDITOR = Client("editor", password("MUDE_EDITOR_PASSWORD"))


def visit(url):
    status, body, _ = Client().request(url)
    if status != 200:
        raise AssertionError(f"GET {url} returned {status}")
    return body


def visit_all():
    """(page key, language) => HTML, four requests at a time."""
    with ThreadPoolExecutor(4) as pool:
        return dict(zip(PAGES, pool.map(lambda page: visit(page["url"]), PAGES.values())))


def stored(page):
    return php(f"return get_post( {page['id']} )->post_content;")


def restore(page):
    php(f"wp_update_post( wp_slash( array( 'ID' => {page['id']}, 'post_status' => 'publish', 'post_content' => {literal(page['content'])} ) ) );"
        f" update_post_meta( {page['id']}, 'mude_page_key', '{page['key']}' ); return true;")


def texts_in_blocks(content):
    """Texts an Editor can change: the text of the text blocks and of the theme blocks."""
    found = set()
    for comment in re.findall(r"<!-- wp:mude/\S+ (\{.*?\}) /-->", content):
        found.update(v for k, v in json.loads(comment).items() if k in ("text", "ig", "yt", "nl"))
    for element in re.findall(r"<(h[1-4]|p|li)\b[^>]*>(.*?)</\1>", content, re.S):
        found.update(Texts(f'<div id="x">{element[1]}</div>', "id", "x").texts)
    return found


class Frontend(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.html = visit_all()

    def test_27_pages_from_the_theme(self):
        self.assertEqual(set(PAGES), {(key, language) for key in SLUGS for language in LANGUAGES})

    def test_texts_and_labels_equal_the_prototype(self):
        for (key, language), html in self.html.items():
            with self.subTest(page=key, language=language):
                got = Texts(html, "id", "content")
                texts, labels = expected(key, language)
                got_texts = [t.replace("[mude_term_of_office]", "?") for t in got.texts]
                self.assertEqual(got_texts, texts)
                self.assertEqual(got.labels, labels)
                self.assertNotIn("[mude_", html)

    def test_internal_links_stay_in_the_language(self):
        for (key, language), html in self.html.items():
            pages = {route: page for page, route in ROUTES.items()}
            wanted = [pages[h[1:]] for h in prototype(key).links if h.startswith("#")]
            got = [h for h in Texts(html, "id", "content").links if h.startswith(URL)]
            with self.subTest(page=key, language=language):
                self.assertEqual(len(got), len(wanted))
                prefix = "" if language == "id" else f"/{language}"
                for target, href in zip(wanted, got):
                    slug = SLUGS[target][LANGUAGES.index(language)]
                    real = f"{URL}{prefix}/{slug}/" if slug else f"{URL}{prefix}/"
                    temporary = f"{URL}{prefix}/test-pattern-{TAG}-{target}-{language}/"
                    self.assertIn(href, (real, temporary))

    def test_content_holds_no_literal_term(self):
        for (key, language), page in PAGES.items():
            with self.subTest(page=key, language=language):
                self.assertNotRegex(page["content"], r"202[57]\s*(–|-|&#8211;)\s*(2027|27)")

    def test_changed_term_leaves_no_old_value(self):
        original = php("return get_option( 'mude_settings', null );")
        self.addCleanup(
            php,
            "delete_option( 'mude_settings' ); return true;"
            if original is None
            else f"update_option( 'mude_settings', {literal(original)} ); return true;",
        )
        php("update_option( 'mude_settings', array( 'term_of_office' => '2041–2043' ) + (array) get_option( 'mude_settings', array() ) ); return true;")
        for (key, language), html in visit_all().items():
            with self.subTest(page=key, language=language):
                html = html.replace("&#8211;", "–")
                main = Texts(html, "id", "content")
                old = " ".join(expected(key, language)[0])
                new = " ".join(main.texts)
                self.assertNotIn("2025–2027", html)
                self.assertEqual(new.count("2041–2043"), old.count("2025–2027"))
                if key == "home":
                    self.assertIn("2041", main.texts)
                    self.assertNotIn("2025", main.texts)


class EditorText(unittest.TestCase):
    def test_every_prototype_text_is_in_a_block_or_is_known_to_be_fixed(self):
        for key in SLUGS:
            with self.subTest(page=key):
                content = PAGES[key, "id"]["content"].replace("[mude_term_of_office]", "2025–2027")
                content = content.replace('[mude_term_of_office part="start"]', "2025")
                content = content.replace("[mude_term_of_office part=\\u0022start\\u0022]", "2025")
                missing = set(expected(key, "id")[0]) - texts_in_blocks(content)
                self.assertEqual(missing, NOT_EDITABLE.get(key, {"muhammadiyah.de"} if key != "home" else set()))

    def test_editor_saves_a_change_of_every_text_and_visitors_see_it(self):
        for (key, language), page in PAGES.items():
            with self.subTest(page=key, language=language):
                self.addCleanup(restore, page)
                content, inner = re.subn(r"((?:</a>)?</(?:h[1-4]|p|li)>)", r" Ubah77\1", page["content"])
                content, attrs = re.subn(r'("(?:text|ig|yt|nl)":"(?:[^"\\]|\\.)*)"', r'\1 Ubah77"', content)
                status, body = EDITOR.rest("POST", f"/wp/v2/pages/{page['id']}", {"content": content})
                self.assertEqual(status, 200, body.get("message"))
                self.assertEqual(visit(page["url"]).count("Ubah77"), inner + attrs)


def structure_changes(content):
    """Name => content with a changed layout or design. Made from the page 'about'."""
    first = content.index("<!-- wp:group", 10)
    paragraph = re.search(r"<!-- wp:paragraph -->\n<p>.*?</p>\n<!-- /wp:paragraph -->\n", content).group(0)
    heading = re.search(r"<!-- wp:heading -->\n<h2.*?</h2>\n<!-- /wp:heading -->\n", content, re.S).group(0)
    sections = re.findall(r"<!-- wp:group \{\"tagName\":\"section\".*?</section>\s*<!-- /wp:group -->", content, re.S)
    if len(sections) < 3:
        raise AssertionError(f"found {len(sections)} sections in the page, the test needs 3")
    changes = {
        "everything removed": "",
        "heading removed": content.replace(heading, "", 1),
        "heading added": content.replace(heading, heading * 2, 1),
        "section added": content.replace(sections[0], sections[0] * 2, 1),
        "item with its own colour added": content.replace(paragraph, paragraph + paragraph.replace("<!-- wp:paragraph -->", '<!-- wp:paragraph {"style":{"color":{"text":"#f00"}}} -->'), 1),
        "colour inside a text": content.replace("<p>", '<p><span style="color:#f00">x</span>', 1),
        "box inside a text": content.replace("<p>", "<p><div>x</div>", 1),
        "HTML added after the page": content + "\n<div style='height:999px'>x</div>",
        "custom HTML block added": content + "\n<!-- wp:html -->\n<marquee>x</marquee>\n<!-- /wp:html -->",
        "sections swapped": content.replace(sections[1], "@@").replace(sections[2], sections[1]).replace("@@", sections[2]),
        "class changed": content.replace('"className":"sec wrap two"', '"className":"sec wrap"', 1),
        "element changed": content.replace('"tagName":"section"', '"tagName":"article"', 1),
        "unlocked": content.replace('"templateLock":"all",', "", 1),
        "heading level changed": content.replace("<!-- wp:heading -->", '<!-- wp:heading {"level":4} -->', 1),
        "colour added": content.replace("<!-- wp:paragraph -->", '<!-- wp:paragraph {"style":{"color":{"text":"#f00"}}} -->', 1),
        "other block content": content[:first],
        "link target changed": content.replace('"page":"foundations"', '"page":"contact"', 1),
        "link look changed": content.replace('"linkClass":"go"', '"linkClass":"more"', 1),
        "block binding added": content.replace("<!-- wp:paragraph -->", '<!-- wp:paragraph {"metadata":{"noteId":[1],"bindings":{}}} -->', 1),
    }
    for name, value in changes.items():
        if value == content:
            raise AssertionError(f"the change '{name}' did nothing")
    return changes


class Timeline(unittest.TestCase):
    def test_year_stays_large_when_the_editor_retypes_the_line(self):
        page = PAGES["home", "id"]
        self.addCleanup(restore, page)
        content, count = re.subn(r"<li><b>[^<]*</b>[^<]*</li>", "<li>2008 baris baru</li>", page["content"])
        self.assertEqual(count, 3)
        status, body = EDITOR.rest("POST", f"/wp/v2/pages/{page['id']}", {"content": content})
        self.assertEqual(status, 200, body.get("message"))
        self.assertEqual(len(re.findall(r"<li[^>]*><b>2008</b> baris baru</li>", visit(page["url"]))), 3)


# Changes the items of every run of a page the way the menu of the editor does.
ITEMS = r"""
$change = function ( array $block, string $how ) use ( &$change ) {
	$runs = array();
	foreach ( $block['innerBlocks'] as $child ) {
		$kind = mude_item_type( $block, $child );
		$child  = $change( $child, $how );
		$last = count( $runs ) - 1;
		if ( null !== $kind && $last >= 0 && $runs[ $last ][0] === $kind ) {
			$runs[ $last ][1][] = $child;
		} else {
			$runs[] = array( $kind, array( $child ) );
		}
	}
	$counts = array();
	$inner  = array();
	foreach ( $runs as list( $kind, $items ) ) {
		if ( null !== $kind ) {
			if ( 'add' === $how ) {
				$items[] = $items[0];
			} elseif ( 'keep-one' === $how ) {
				$items = array( $items[0] );
			} else {
				$items = array_reverse( $items );
			}
		}
		$counts[] = count( $items );
		$inner    = array_merge( $inner, $items );
	}
	if ( $runs ) {
		$html = array_values( array_filter( $block['innerContent'], 'is_string' ) );
		$block['innerContent'] = array_merge( array( $html[0] ?? '' ), array_fill( 0, count( $inner ), null ), array( count( $html ) > 1 ? end( $html ) : '' ) );
		$block['innerBlocks']  = $inner;
	}
	return $block;
};
return serialize_blocks( array_map( static fn( $b ) => $change( $b, $how ), parse_blocks( $content ) ) );
"""


def with_items(content, how):
    """The content with one item more ('add'), one item left ('keep-one') or reversed ('reverse') in every run."""
    return php(f"$content = {literal(content)}; $how = '{how}'; " + ITEMS)


class Items(unittest.TestCase):
    """TASK-027: the number and order of the items of a section are free."""

    def save(self, page, content):
        self.addCleanup(restore, page)
        status, body = EDITOR.rest("POST", f"/wp/v2/pages/{page['id']}", {"content": content})
        self.assertEqual(status, 200, body.get("message"))
        return visit(page["url"])

    def test_editor_adds_reorders_and_removes_items_on_every_page(self):
        changed = 0
        for (key, language), page in PAGES.items():
            for how in ("add", "reverse", "keep-one"):
                with self.subTest(page=key, language=language, how=how):
                    content = with_items(page["content"], how)
                    changed += content != page["content"]
                    self.save(page, content)
        self.assertGreater(changed, 40)

    def test_visitors_see_a_new_event(self):
        page = PAGES["history", "id"]
        before = visit(page["url"])
        after = self.save(page, with_items(page["content"], "add"))
        self.assertGreater(after.count("<li"), before.count("<li"))

    def test_a_revision_brings_back_an_item_shape_that_was_removed(self):
        page = PAGES["programme", "id"]
        few = with_items(page["content"], "keep-one")
        self.save(page, few)
        self.save(page, page["content"])
        self.assertEqual(stored(page), page["content"])


class Lock(unittest.TestCase):
    def setUp(self):
        self.page = PAGES["about", "id"]
        self.addCleanup(restore, self.page)

    def test_editor_cannot_change_the_structure_through_rest(self):
        for name, content in structure_changes(self.page["content"]).items():
            for route in (f"/wp/v2/pages/{self.page['id']}", f"/wp/v2/pages/{self.page['id']}/autosaves"):
                with self.subTest(change=name, route=route.rsplit("/", 1)[1]):
                    status, _ = EDITOR.rest("POST", route, {"content": content})
                    if not route.endswith("autosaves"):
                        self.assertEqual(status, 403)
                    self.assertEqual(stored(self.page), self.page["content"])

    def test_batch_request_is_refused_too(self):
        request = {"method": "POST", "path": f"/wp/v2/pages/{self.page['id']}", "body": {"content": "x"}}
        _, body = EDITOR.rest("POST", "/batch/v1", {"requests": [request]})
        self.assertIn(body.get("code", body.get("responses", [{}])[0].get("status")), (403, "rest_batch_not_allowed"))
        self.assertEqual(stored(self.page), self.page["content"])

    def test_administrator_cannot_change_the_structure_either(self):
        admin = Client("admin", password("MUDE_ADMIN_PASSWORD"))
        status, _ = admin.rest("POST", f"/wp/v2/pages/{self.page['id']}", {"content": "<!-- wp:paragraph -->\n<p>x</p>\n<!-- /wp:paragraph -->"})
        self.assertEqual(status, 403)
        self.assertEqual(stored(self.page), self.page["content"])

    def test_a_block_template_cannot_take_header_and_footer_away(self):
        # A template made in the editor of a page would replace page.php, with header, menu and footer.
        page, slug = self.page["id"], f"test-pattern-{TAG}"
        template = php(
            "$id = wp_insert_post( array( 'post_type' => 'wp_template', 'post_status' => 'publish', 'post_title' => 'test',"
            f" 'post_name' => '{slug}', 'post_content' => '<!-- wp:post-content /-->' ) );"
            " wp_set_object_terms( $id, get_stylesheet(), 'wp_theme' ); return $id;"
        )
        self.addCleanup(php, f"wp_delete_post( {template}, true ); delete_post_meta( {page}, '_wp_page_template' ); return true;")
        admin = Client("admin", password("MUDE_ADMIN_PASSWORD"))
        status, _ = admin.rest("POST", f"/wp/v2/pages/{page}", {"template": slug})
        self.assertEqual(status, 400)
        # A page that got such a template before the theme turned templates off.
        php(f"update_post_meta( {page}, '_wp_page_template', '{slug}' ); return true;")
        html = visit(self.page["url"])
        for part in ('<header class="top">', '<nav class="nav"', "<footer>"):
            self.assertIn(part, html)

    def test_editor_saves_a_page_after_adding_a_note_to_a_block(self):
        # WordPress offers notes (Ctrl/Cmd+Alt+M). It stores the note number in the block.
        content = self.page["content"].replace("<!-- wp:paragraph -->", '<!-- wp:paragraph {"metadata":{"noteId":[1]}} -->', 1)
        status, body = EDITOR.rest("POST", f"/wp/v2/pages/{self.page['id']}", {"content": content})
        self.assertEqual(status, 200, body.get("message"))

    def test_editor_cannot_remove_the_page_key_in_the_custom_fields_panel(self):
        # Preferences > Custom fields shows the panel to Editors. Its Delete button sends this request.
        meta_id = php(f"global $wpdb; return (int) $wpdb->get_var( \"SELECT meta_id FROM $wpdb->postmeta WHERE post_id = {self.page['id']} AND meta_key = 'mude_page_key'\" );")
        edit = EDITOR.request(f"/wp-admin/post.php?post={self.page['id']}&action=edit")[1]
        nonce = re.search(r'data-wp-lists="delete:the-list:meta-%d::_ajax_nonce=(\w+)"' % meta_id, edit)
        if nonce:
            EDITOR.request("/wp-admin/admin-ajax.php", {"action": "delete-meta", "id": meta_id, "_ajax_nonce": nonce[1]})
        self.assertEqual(php(f"return get_post_meta( {self.page['id']}, 'mude_page_key', true );"), "about")


class PageKey(unittest.TestCase):
    """The lock and the menu links depend on the page meta mude_page_key. No user may touch it."""

    def setUp(self):
        self.page = PAGES["about", "id"]
        had = php("return get_user_meta( get_user_by( 'login', 'editor' )->ID, 'enable_custom_fields', true );")
        # What Preferences > Custom fields stores.
        php("update_user_meta( get_user_by( 'login', 'editor' )->ID, 'enable_custom_fields', '1' ); return true;")
        self.addCleanup(php, f"update_user_meta( get_user_by( 'login', 'editor' )->ID, 'enable_custom_fields', {literal(had)} ); return true;")
        self.addCleanup(restore, self.page)
        self.addCleanup(php, f"delete_post_meta( {self.page['id']}, 'test_free_meta' ); delete_post_meta( {self.page['id']}, 'mude_page_key' ); return true;")

    def keys(self):
        """[key, value] of every meta row of the page whose key is not internal."""
        return php(
            f"global $wpdb; return $wpdb->get_results( \"SELECT meta_key, meta_value FROM $wpdb->postmeta WHERE post_id = {self.page['id']}"
            " AND meta_key IN ( 'mude_page_key', 'test_free_meta' ) ORDER BY meta_key\", ARRAY_N );"
        )

    def test_editor_cannot_add_change_or_delete_the_page_key(self):
        page = self.page["id"]
        row = int(php(f"global $wpdb; return $wpdb->get_var( \"SELECT meta_id FROM $wpdb->postmeta WHERE post_id = {page} AND meta_key = 'mude_page_key'\" );"))
        edit = EDITOR.request(f"/wp-admin/post.php?post={page}&action=edit")[1]
        self.assertIn('id="postcustom"', edit)
        self.assertNotIn("mude_page_key", edit.split('id="postcustom"', 1)[1].split("</table>", 1)[0])
        add = re.search(r'name="_ajax_nonce-add-meta" value="(\w+)"', edit)[1]
        save = re.search(r'name="_wpnonce" value="(\w+)"', edit)[1]

        def ajax(fields):
            EDITOR.request("/wp-admin/admin-ajax.php", {"action": "add-meta", "post_id": page, "_ajax_nonce-add-meta": add, **fields})

        def form(fields):
            EDITOR.request("/wp-admin/post.php", {"action": "editpost", "post_ID": page, "post_type": "page", "_wpnonce": save, **fields})

        # The requests work for another key, so a refusal below is the protection.
        ajax({"metakeyinput": "test_free_meta", "metavalue": "1"})
        self.assertEqual(self.keys(), [["mude_page_key", "about"], ["test_free_meta", "1"]])

        for name in ("mude_page_key", "MUDE_PAGE_KEY"):
            ajax({"metakeyinput": name, "metavalue": "contact"})
            form({"metakeyinput": name, "metavalue": "contact"})
        ajax({f"meta[{row}][key]": "mude_page_key", f"meta[{row}][value]": "contact"})
        ajax({f"meta[{row}][key]": "test_other_meta", f"meta[{row}][value]": "contact"})
        form({f"meta[{row}][key]": "test_other_meta", f"meta[{row}][value]": "contact"})
        form({f"deletemeta[{row}]": "Delete"})
        EDITOR.rest("POST", f"/wp/v2/pages/{page}", {"meta": {"mude_page_key": ""}})
        self.assertEqual(self.keys(), [["mude_page_key", "about"], ["test_free_meta", "1"]])

    def test_xml_rpc_cannot_touch_the_page_key_of_a_new_page(self):
        server = xmlrpc.client.ServerProxy(URL + "/xmlrpc.php")
        fields = [{"key": "mude_page_key", "value": "contact"}, {"key": "test_free_meta", "value": "1"}]
        new = int(server.wp.newPost(0, "editor", password("MUDE_EDITOR_PASSWORD"), {"post_type": "page", "post_title": "test", "custom_fields": fields}))
        self.addCleanup(php, f"wp_delete_post( {new}, true ); return true;")
        self.assertEqual(php(f"return array( get_post_meta( {new}, 'mude_page_key' ), get_post_meta( {new}, 'test_free_meta' ) );"), [[], ["1"]])


class OtherWritePaths(unittest.TestCase):
    """The server guard sits in wp_insert_post(). The everyday actions of an Editor go through it too."""

    def setUp(self):
        self.page = PAGES["about", "id"]
        self.addCleanup(restore, self.page)

    def action_link(self, listing, action):
        html = EDITOR.request(f"/wp-admin/edit.php?post_type=page&lang=id&s=test-pattern-{TAG}-marker{listing}")[1]
        link = re.search(rf'post\.php\?post={self.page["id"]}(?:&#038;|&amp;)action={action}(?:&#038;|&amp;)_wpnonce=\w+', html)
        self.assertIsNotNone(link, f"no link for {action}")
        return "/wp-admin/" + link[0].replace("&#038;", "&").replace("&amp;", "&")

    def test_editor_trashes_and_restores_a_locked_page(self):
        php(f"wp_update_post( array( 'ID' => {self.page['id']}, 'post_excerpt' => 'test-pattern-{TAG}-marker' ) ); return true;")
        self.addCleanup(php, f"wp_update_post( array( 'ID' => {self.page['id']}, 'post_excerpt' => '' ) ); return true;")
        for listing, action, status in (("", "trash", "trash"), ("&post_status=trash", "untrash", "draft")):
            EDITOR.request(self.action_link(listing, action))
            self.assertEqual(php(f"return get_post( {self.page['id']} )->post_status;"), status)
            self.assertEqual(stored(self.page), self.page["content"])

    def revision(self, client, needle):
        """Opens the restore link of the newest revision that holds the needle."""
        revision = int(php(f"foreach ( wp_get_post_revisions( {self.page['id']} ) as $r ) {{ if ( false !== strpos( $r->post_content, '{needle}' ) ) {{ return $r->ID; }} }} return 0;"))
        screen = client.request(f"/wp-admin/revision.php?revision={revision}")[1]
        data = json.loads(re.search(r"var _wpRevisionsSettings = (\{.*?\});", screen, re.S)[1])
        url = next(r["restoreUrl"] for r in data["revisionData"] if r["id"] == revision)
        return client.request(url.replace("&amp;", "&"))

    def test_editor_restores_a_revision_of_the_same_structure_only(self):
        for text in ("Satu77", "Dua77"):
            content = self.page["content"].replace("</p>", f" {text}</p>", 1)
            self.assertEqual(EDITOR.rest("POST", f"/wp/v2/pages/{self.page['id']}", {"content": content})[0], 200)
        self.assertEqual(self.revision(EDITOR, "Satu77")[0], 302)
        self.assertIn("Satu77", stored(self.page))

        # Only the server itself, without a user, can still store another layout.
        other = "<!-- wp:paragraph -->\n<p>Admin77</p>\n<!-- /wp:paragraph -->"
        php(f"wp_set_current_user( 0 ); wp_update_post( wp_slash( array( 'ID' => {self.page['id']}, 'post_content' => {literal(other)} ) ) ); return true;")
        # A revision with the layout of the page pattern repairs the page ...
        self.assertEqual(self.revision(EDITOR, "Satu77")[0], 302)
        self.assertIn("Satu77", stored(self.page))
        repaired = stored(self.page)
        # ... and the revision with the other layout cannot come back.
        status, body, _ = self.revision(EDITOR, "Admin77")
        self.assertEqual(status, 403)
        self.assertIn("Susunan halaman ini terkunci", body)
        self.assertEqual(stored(self.page), repaired)


class CraftedRequests(unittest.TestCase):
    """Gaps that need a request written by hand. The editor screens do not send these."""

    def setUp(self):
        self.page = PAGES["about", "id"]
        self.addCleanup(restore, self.page)

    def test_markup_inside_an_unchanged_block_is_refused(self):
        content = self.page["content"].replace('<section class="wp-block-group ph ph-about">', '<section class="wp-block-group ph ph-about"><div style="height:900px">x</div>', 1)
        self.assertNotEqual(content, self.page["content"])
        EDITOR.rest("POST", f"/wp/v2/pages/{self.page['id']}", {"content": content})
        self.assertEqual(stored(self.page), self.page["content"])

    def test_older_xml_rpc_methods_cannot_change_the_structure(self):
        server = xmlrpc.client.ServerProxy(URL + "/xmlrpc.php")
        secret, page = password("MUDE_EDITOR_PASSWORD"), self.page["id"]
        content = {"description": "<p>x</p>", "post_type": "page"}
        calls = {
            "metaWeblog.editPost": lambda: server.metaWeblog.editPost(page, "editor", secret, content, True),
            "wp.editPage": lambda: server.wp.editPage(0, page, "editor", secret, content, True),
            "blogger.editPost": lambda: server.blogger.editPost("", page, "editor", secret, "<p>x</p>", True),
        }
        for name, call in calls.items():
            with self.subTest(method=name):
                with self.assertRaises(xmlrpc.client.Fault):
                    call()
                self.assertEqual(stored(self.page), self.page["content"])

    def test_classic_edit_form_cannot_change_the_structure(self):
        # No editor screen sends "content" to post.php. A request written by hand can.
        page = self.page["id"]
        edit = EDITOR.request(f"/wp-admin/post.php?post={page}&action=edit")[1]
        nonce = re.search(r'name="_wpnonce" value="(\w+)"', edit)[1]
        fields = {"action": "editpost", "post_ID": page, "post_type": "page", "_wpnonce": nonce, "content": "<p>x</p>"}
        status, body, _ = EDITOR.request("/wp-admin/post.php", {**fields, "post_status": "publish", "original_post_status": "publish"})
        self.assertEqual(status, 403)
        self.assertIn("Susunan halaman ini terkunci", body)
        self.assertEqual(stored(self.page), self.page["content"])

    def test_xml_rpc_cannot_change_the_structure(self):
        server = xmlrpc.client.ServerProxy(URL + "/xmlrpc.php")
        try:
            server.wp.editPost(0, "editor", password("MUDE_EDITOR_PASSWORD"), self.page["id"], {"post_content": "<p>x</p>"})
        except xmlrpc.client.Fault:
            pass
        self.assertEqual(stored(self.page), self.page["content"])


if __name__ == "__main__":
    unittest.main()
