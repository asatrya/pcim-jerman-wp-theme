"""TASK-014: the button "Impor isi awal", pressed over HTTP against a running site.

    bin/start.sh
    python3 tests/import/test_import.py

Another instance: COMPOSE_PROJECT_NAME=mude-second MUDE_URL=http://localhost:8089 python3 ...
The test of the imported content runs the real photo processing, which takes minutes on an emulated
machine. A site that was not started from compose.yaml (for example one with the ZIP files installed):
MUDE_WP="docker compose -f other.yaml exec -T cli wp". The administrator password comes from
the environment or .env.

THIS TEST DELETES CONTENT. It needs a fresh site (only the sample pages of WordPress) and
refuses to run on any other. It empties the site again afterwards. MUDE_ALLOW_EMPTYING=1 overrides
the refusal: every page, media file, board member, department and gallery photo is then
deleted for good. Never set it for a site whose content matters.

Expected values are literals from the requirements and from prototype/.
"""

import base64
import http.cookiejar
import json
import os
import re
import shlex
import subprocess
import sys
import threading
import unittest
import urllib.error
import urllib.parse
import urllib.request
from html.parser import HTMLParser
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
URL = os.environ.get("MUDE_URL", "http://localhost:8088").rstrip("/")
SCREEN = "/wp-admin/tools.php?page=mude_import"

sys.dont_write_bytecode = True
sys.path.insert(0, str(ROOT / "prototype/src"))
from gallery import PHOTOS  # noqa: E402
from translations import ROWS  # noqa: E402

LANGUAGES = ("id", "de", "en")
DONE = "Isi awal sudah diimpor seluruhnya"
BLOCKED = "Impor belum bisa dijalankan"


def text(indonesian, german, english):
    return {"id": indonesian, "de": german, "en": english}


CHAIR = text("Vorsitzender", "Vorsitzender", "Chair of the board")
CHAIR_ROLE = text("Ketua", "Vorsitz", "Chair")
DEPUTY_1 = text("Wakil ketua I", "Stellvertretender Vorsitz I", "Deputy chair I")
DEPUTY_2 = text("Wakil ketua II", "Stellvertretender Vorsitz II", "Deputy chair II")
SECRETARY = text("Sekretaris", "Schriftführung", "Secretary")
SECRETARY_1 = text("Sekretaris I", "Schriftführung I", "Secretary I")
TREASURER = text("Bendahara", "Kassenführung", "Treasurer")
ADVISERS_LIST = text("Penasehat", "Beirat", "Advisory board")

DIYAH = "dr. Diyah Nahdiyati, Sp.A., M.Kes., MHBA."
ABDURRAHMAN = "Dr. Abdurrahman Ali El Yumin"
TAQIYUDDIN = "Muhammad Taqiyuddin Ar Rofi"
YOSI = "Yosi Ayu Aulia, M.Sc."
ALDA = "Alda Kartika Yuda, Lc., M.H."
FACHRI = "Fachri Aidulsyah, S.Sos., M.A."
IRMA = "Irma Aulia Ramadhani Kasri, B.A., M.A."
INDAR = "Indar Surahmat, S.T., M.T., IPM."
ADVISERS = [
    "Prof. Dr. dr. med. H. Rasjid Soeparwata, Sp.B., Sp.B.(K)V, Sp.BTKV.(K)",
    "Dr. phil. Ridho Al-Hamdi, M.A.",
    "Hamzah Fansuri, M.A.",
    "Dr. Ervan Nurtawab",
    "Dr. Rahmat Adhi Wibowo",
    "Dr. med. Supriyatiningsih, MMR., Sp.OG.",
]

BOARD = {
    "chair": [(DIYAH, [CHAIR]), (ABDURRAHMAN, [CHAIR]), (TAQIYUDDIN, [CHAIR]), (YOSI, [CHAIR])],
    "executive": [
        (ALDA, [CHAIR_ROLE]), (FACHRI, [DEPUTY_1]), (IRMA, [DEPUTY_2]),
        (TAQIYUDDIN, [SECRETARY]), (INDAR, [SECRETARY_1]), (YOSI, [TREASURER]),
    ],
    "adviser": [(name, [ADVISERS_LIST]) for name in ADVISERS],
}
# The home page of the prototype: each person once, with all roles.
LEADERSHIP = [
    (DIYAH, [CHAIR]), (ABDURRAHMAN, [CHAIR]), (TAQIYUDDIN, [CHAIR, SECRETARY]), (YOSI, [CHAIR, TREASURER]),
    (ALDA, [CHAIR_ROLE]), (FACHRI, [DEPUTY_1]), (IRMA, [DEPUTY_2]), (INDAR, [SECRETARY_1]),
]

DEPARTMENTS = [
    (text("Pendidikan dan pengembangan iptek", "Bildung, Wissenschaft und Technologie",
          "Education, science and technology"),
     ABDURRAHMAN, ["Ashadi Sasongko, S.Si., M.Si."]),
    (text("Perkaderan dan pengembangan manusia", "Nachwuchs- und Persönlichkeitsentwicklung",
          "Member and human development"),
     "Muhammad Ridwan, S.Kom., M.T.", ["Hanson Arronggiyar, B.Sc."]),
    (text("Pemberdayaan perempuan", "Stärkung von Frauen", "Women’s empowerment"),
     "Dr. rer. nat. Pelita Octorina, S.Pi., M.Si.",
     ["Siti Noor Sihan, S.E.", "Dr. phil. Retno Widyastuti, M.A."]),
    (text("Pemberdayaan ekonomi", "Wirtschaftliche Förderung", "Economic empowerment"),
     "Kevin Hernanda Pratama, B.Sc.", []),
    (text("Pustaka dan informasi", "Bibliothek und Information", "Library and information"),
     "Alif Husni Sasmita",
     ["Ilham Akhsanu Ridlo, SKM., M.Kes.", "Luqman Raihan", "Dias Aziz Pramudita, S.Pd., M.Cs.",
      "Muhammad R. Afif"]),
    (text("Hubungan masyarakat dan kerja sama internasional",
          "Öffentlichkeitsarbeit und internationale Zusammenarbeit",
          "Public relations and international cooperation"),
     "Hilal Fathurrahman", []),
]

# Page key => slugs in id, de, en (contract of the conversion).
SLUGS = {
    "home": ("beranda", "startseite", "home"),
    "about": ("tentang", "ueber-uns", "about-us"),
    "foundations": ("landasan", "grundlagen", "foundations"),
    "history": ("sejarah", "geschichte", "history"),
    "board": ("pengurus", "vorstand", "board"),
    "programme": ("program-galeri", "programm-galerie", "programme-gallery"),
    "contact": ("kontak", "kontakt", "contact"),
    "legal-notice": ("informasi-hukum", "impressum", "legal-notice"),
    "privacy": ("privasi", "datenschutz", "privacy"),
}
# The channel links, which have defaults (TASK-015).
DEFAULT_LINKS = {
    "instagram": "https://www.instagram.com/pcim_jermanraya/",
    "youtube": "https://www.youtube.com/@PCIMJermanRaya",
    "substack": "https://muhammadiyahjerman.substack.com",
}
EMPTY_LEGAL = {
    "board_members": "", "register_court": "", "register_number": "", "content_responsible": "",
    "privacy": text("", "", ""),
}
# The prototype says this about its own language switcher; it is not true for WordPress (docs/PRD.md).
DROPPED_SENTENCE = "Pilihan bahasa disimpan di browser Anda."


def secret(name):
    if os.environ.get(name):
        return os.environ[name]
    lines = (ROOT / ".env").read_text().splitlines()
    return [line.split("=", 1)[1] for line in lines if line.startswith(name + "=")][-1]


# One long-running WordPress process: starting WP-CLI for every step takes seconds.
SERVER = r'''
while ( false !== ( $line = fgets( STDIN ) ) ) {
	wp_cache_flush();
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
        command = shlex.split(os.environ.get("MUDE_WP", str(ROOT / "bin/wp.sh")))
        self.process = subprocess.Popen(
            command + ["eval", SERVER], stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True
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


php = None
# Posts that existed before the test: the sample pages of a fresh WordPress.
KEPT = []


class Admin:
    """An administrator in a browser without JavaScript."""

    def __init__(self):
        jar = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))
        self.get("/wp-login.php")
        self.post("/wp-login.php", {
            "log": os.environ.get("MUDE_ADMIN_USER", "admin"),
            "pwd": secret("MUDE_ADMIN_PASSWORD"),
            "wp-submit": "Log In",
            "testcookie": "1",
        })

    def request(self, path, data=None):
        body = urllib.parse.urlencode(data).encode() if data is not None else None
        try:
            with self.opener.open(URL + path, body, timeout=300) as response:
                return response.status, response.read().decode()
        except urllib.error.HTTPError as error:
            return error.code, error.read().decode()

    def get(self, path):
        return self.request(path)

    def post(self, path, data):
        return self.request(path, data)

    def screen(self):
        status, body = self.get(SCREEN)
        if status != 200 or "<h1>Impor isi awal</h1>" not in body:
            raise AssertionError(f"import screen not reachable: status {status}")
        return body

    def nonce(self):
        form = re.search(r'name="action" value="mude_core_import">.*?name="_wpnonce" value="(\w+)"',
                         self.screen(), re.S)
        return form[1]

    def press(self, nonce=None):
        """Presses the button and returns status and the page that follows."""
        return self.post("/wp-admin/admin-post.php",
                         {"action": "mude_core_import", "_wpnonce": nonce or self.nonce()})

    def button_disabled(self):
        button = re.search(r'<input type="submit"[^>]*value="Impor isi awal"[^>]*>', self.screen())
        return "disabled" in button[0]

    def run_until_done(self):
        """Presses the button until the import is complete. Returns the number of presses."""
        for presses in range(1, 61):
            status, body = self.press()
            if status != 200 or BLOCKED in body:
                raise AssertionError(f"press {presses}: status {status}: {visible(body)[:800]}")
            if DONE in body:
                return presses
        raise AssertionError("the import did not finish after 60 presses")


class Text(HTMLParser):
    """The text of an element, of the whole document when no element is named."""

    def __init__(self, element=None):
        super().__init__()
        self.element, self.depth, self.parts, self.hidden = element, 0 if element else 1, [], 0

    def handle_starttag(self, tag, attrs):
        if tag == self.element:
            self.depth += 1
        if tag in ("script", "style", "svg"):
            self.hidden += 1

    def handle_endtag(self, tag):
        if tag == self.element:
            self.depth -= 1
        if tag in ("script", "style", "svg"):
            self.hidden -= 1

    def handle_data(self, data):
        if self.depth and not self.hidden:
            self.parts.append(data)


def normal(text):
    """Without the differences that wptexturize makes."""
    text = text.translate(str.maketrans("’‘“”„″′", "''\"\"\"\"'"))
    return " ".join(text.split())


def visible(html, element=None):
    parser = Text(element)
    parser.feed(html)
    return normal(" ".join(parser.parts))


# The addresses of the prototype (data-page) => page key.
PAGE_KEYS = {"beranda": "home", "tentang": "about", "landasan": "foundations", "sejarah": "history", "pengurus": "board", "program": "programme", "kontak": "contact", "impressum": "legal-notice", "privasi": "privacy"}


class PrototypeTexts(HTMLParser):
    """The text nodes of each page of the prototype, in Indonesian."""

    def __init__(self):
        super().__init__()
        self.page, self.depth, self.hidden, self.pages = None, 0, 0, {}

    def handle_starttag(self, tag, attrs):
        if tag == "div" and "data-page" in dict(attrs):
            self.page, self.depth = PAGE_KEYS[dict(attrs)["data-page"]], 0
            self.pages[self.page] = []
        if tag == "div" and self.page:
            self.depth += 1
        if tag == "svg":
            self.hidden += 1

    def handle_endtag(self, tag):
        if tag == "div" and self.page:
            self.depth -= 1
            if not self.depth:
                self.page = None
        if tag == "svg":
            self.hidden -= 1

    def handle_data(self, data):
        text = " ".join(re.sub(r"@@.*?@@", "", data).split())
        if self.page and not self.hidden and text:
            self.pages[self.page].append(text)


def expected_texts(language):
    """Page key => the texts of the prototype page in one language."""
    parser = PrototypeTexts()
    parser.feed((ROOT / "prototype/src/template.html").read_text(encoding="utf-8"))
    table = {row[0]: dict(zip(LANGUAGES, row)) for row in ROWS}
    pages = {}
    for page, texts in parser.pages.items():
        result = []
        for text in texts:
            translated = table.get(text, {}).get(language, text)
            if DROPPED_SENTENCE in text:
                translated = " ".join(
                    sentence for sentence, original
                    in zip(re.split(r"(?<=\.) ", translated), re.split(r"(?<=\.) ", text))
                    if original != DROPPED_SENTENCE
                )
            result.append(translated)
        pages[page] = result
    return pages


def state():
    """Everything a second run could change: all database rows and all uploaded files."""
    return php(r'''
        global $wpdb;
        $rows = array();
        foreach ( array( 'posts' => 'ID', 'postmeta' => 'meta_id', 'terms' => 'term_id', 'termmeta' => 'meta_id',
                'term_taxonomy' => 'term_taxonomy_id', 'term_relationships' => 'object_id, term_taxonomy_id',
                'users' => 'ID' ) as $table => $order ) {
            foreach ( $wpdb->get_results( "SELECT * FROM {$wpdb->$table} ORDER BY $order", ARRAY_A ) as $row ) {
                $rows[ $table . ':' . implode( '-', array_slice( $row, 0, 'term_relationships' === $table ? 2 : 1 ) ) ] = md5( serialize( $row ) );
            }
        }
        // Without what WordPress changes by itself on any request.
        foreach ( $wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options}
                WHERE option_name NOT LIKE '\\_transient%' AND option_name NOT LIKE '\\_site\\_transient%'
                AND option_name NOT IN ( 'cron', 'recently_activated' ) ORDER BY option_name", ARRAY_A ) as $row ) {
            $rows[ 'option:' . $row['option_name'] ] = md5( $row['option_value'] );
        }
        $base = wp_upload_dir()['basedir'];
        if ( is_dir( $base ) ) {
            clearstatcache();
            $files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $base, FilesystemIterator::SKIP_DOTS ) );
            foreach ( $files as $file ) {
                $rows[ 'file:' . substr( $file->getPathname(), strlen( $base ) ) ] = $file->getMTime() . ':' . md5_file( $file->getPathname() );
            }
        }
        return $rows;
    ''')


def counts():
    return php('''
        global $wpdb;
        $result = array();
        foreach ( $wpdb->get_results( "SELECT post_type, COUNT(*) AS n FROM {$wpdb->posts}
                WHERE post_type IN ( 'page', 'attachment', 'mude_board_member', 'mude_department', 'mude_photo' )
                AND post_status != 'auto-draft' GROUP BY post_type", ARRAY_A ) as $row ) {
            $result[ $row['post_type'] ] = (int) $row['n'];
        }
        return $result;
    ''')


FULL = {"page": 27, "attachment": 34, "mude_board_member": 14, "mude_department": 6, "mude_photo": 34}


def full_counts():
    return {kind: number + (len(KEPT) if kind == "page" else 0) for kind, number in FULL.items()}


# Cleaning and resizing 34 photos takes minutes on an emulated machine. Only the test of the imported
# content needs that; the others are about what gets created, so they make thumbnails only.
FAST_PHOTOS = r'''
add_action( 'plugins_loaded', static function () {
    remove_filter( 'wp_handle_sideload_prefilter', 'mude_core_photo_filter_upload' );
    add_filter( 'intermediate_image_sizes_advanced', static function ( $sizes ) {
        return array_intersect_key( $sizes, array( 'thumbnail' => true ) );
    }, 99 );
} );
'''


def test_plugin(code):
    """Installs a must-use plugin in the site until the next empty_site()."""
    encoded = base64.b64encode(("<?php\n" + code).encode()).decode()
    php(f'''
        wp_mkdir_p( WPMU_PLUGIN_DIR );
        file_put_contents( WPMU_PLUGIN_DIR . '/mude-test-import.php', base64_decode( '{encoded}' ) );
    ''')


def empty_site():
    """Removes everything the import and the tests create."""
    php(f'''
        @unlink( WPMU_PLUGIN_DIR . '/mude-test-import.php' );
        $keep = json_decode( '{json.dumps(KEPT)}' );
        $ids = get_posts( array( 'post_type' => array( 'page', 'attachment', 'mude_board_member', 'mude_department', 'mude_photo' ),
            'post_status' => array_values( get_post_stati() ), 'numberposts' => -1, 'fields' => 'ids', 'lang' => '',
            'exclude' => $keep ) );
        foreach ( $ids as $id ) {{
            'attachment' === get_post_type( $id ) ? wp_delete_attachment( $id, true ) : wp_delete_post( $id, true );
        }}
        foreach ( array( 'mude_import', 'mude_settings', 'mude_test_interrupt', 'mude_core_import.lock' ) as $name ) {{
            delete_option( $name );
        }}
        update_option( 'show_on_front', 'posts' );
        update_option( 'page_on_front', 0 );
        PLL()->model->clean_languages_cache();
    ''')


def setUpModule():
    global php
    php = WordPress()
    unittest.addModuleCleanup(php.close)
    site = php('''
        $posts = get_posts( array( 'post_type' => array( 'page', 'attachment', 'mude_board_member', 'mude_department', 'mude_photo' ),
            'post_status' => array_values( get_post_stati() ), 'numberposts' => -1, 'lang' => '' ) );
        $sample = array( 'sample-page', 'privacy-policy', 'laman-contoh', 'kebijakan-privasi' );
        $found = array();
        $kept = array();
        foreach ( $posts as $post ) {
            if ( 'page' === $post->post_type && in_array( $post->post_name, $sample, true ) ) {
                $kept[] = $post->ID;
            } else {
                $found[] = $post->post_type . ' ' . $post->ID;
            }
        }
        foreach ( array( 'mude_import', 'mude_settings' ) as $name ) {
            if ( false !== get_option( $name, false ) ) {
                $found[] = 'option ' . $name;
            }
        }
        return array(
            'found' => $found,
            'kept' => $kept,
            'ready' => function_exists( 'PLL' ) && function_exists( 'mude_core_import_run' ) && 'mude' === get_stylesheet()
                && array( 'id', 'de', 'en' ) === pll_languages_list() && 'id' === pll_default_language(),
            'home' => home_url(),
        );
    ''')
    if site["found"] and os.environ.get("MUDE_ALLOW_EMPTYING") != "1":
        raise RuntimeError(
            f"REFUSED: {URL} already has content ({len(site['found'])} entries, for example "
            f"{', '.join(site['found'][:3])}). This test deletes content. Use a fresh site."
        )
    if not site["ready"]:
        raise RuntimeError("the site needs Polylang with id (default), de, en, the plugin mude-core and the theme mude")
    if site["home"].rstrip("/") != URL:
        raise RuntimeError(f"MUDE_URL is {URL}, but the site behind WP-CLI is {site['home']}: two different sites?")
    KEPT[:] = site["kept"]
    empty_site()
    unittest.addModuleCleanup(empty_site)


class ImportedContent(unittest.TestCase):
    """One import into the empty site, pressed until it is complete."""

    @classmethod
    def setUpClass(cls):
        empty_site()
        cls.admin = Admin()
        cls.presses = cls.admin.run_until_done()

    def people(self, function):
        return [
            (person["name"], person["roles"])
            for person in php(f"return {function};")
        ]

    def test_board_members_roles_and_order(self):
        for group, expected in BOARD.items():
            with self.subTest(group):
                self.assertEqual(self.people(f"mude_core_board( '{group}' )"), expected)
        self.assertEqual(self.people("mude_core_leadership()"), LEADERSHIP)
        self.assertEqual(counts()["mude_board_member"], 14)

    def test_departments(self):
        departments = php("return mude_core_departments();")
        self.assertEqual([(d["name"], d["chair"], d["members"]) for d in departments], DEPARTMENTS)

    def test_gallery_photos_newest_first_with_dates_and_captions(self):
        photos = php('''
            return array_map( static function ( $photo ) {
                $file = get_attached_file( $photo['image_id'] );
                $size = getimagesize( $file );
                return $photo + array( 'file' => basename( $file ), 'width' => $size[0], 'height' => $size[1],
                    'sizes' => count( wp_get_attachment_metadata( $photo['image_id'] )['sizes'] ?? array() ),
                    'exif' => str_contains( file_get_contents( $file ), 'EXIF' ) );
            }, mude_core_photos() );
        ''')
        # The prototype shows the newest file name first.
        expected = sorted(PHOTOS, reverse=True)
        self.assertEqual(len(photos), 34)
        self.assertEqual(
            [(p["file"], p["date"], p["caption"]) for p in photos],
            [(name, name[:10], text(*captions)) for name, *captions in expected],
        )
        for photo in photos:
            with self.subTest(photo["file"]):
                self.assertFalse(photo["exif"])
                self.assertLessEqual(max(photo["width"], photo["height"]), 1400)
                self.assertGreater(photo["sizes"], 0)

    def test_term_is_set_and_legal_data_stays_empty(self):
        settings = php("return mude_core_settings();")
        self.assertEqual(settings.pop("term_of_office"), "2025–2027")
        self.assertEqual(settings, {**EMPTY_LEGAL, **DEFAULT_LINKS})

    def test_pages_have_slug_language_and_translations(self):
        pages = php('''
            $result = array();
            foreach ( get_posts( array( 'post_type' => 'page', 'numberposts' => -1, 'lang' => '', 'meta_key' => 'mude_page_key' ) ) as $page ) {
                $group = array();
                foreach ( pll_get_post_translations( $page->ID ) as $language => $id ) {
                    $group[ $language ] = get_post_field( 'post_name', $id );
                }
                $result[] = array( get_post_meta( $page->ID, 'mude_page_key', true ), pll_get_post_language( $page->ID ),
                    $page->post_name, $page->post_status, $group );
            }
            return $result;
        ''')
        expected = [
            [key, language, slug, "publish", dict(zip(LANGUAGES, slugs))]
            for key, slugs in SLUGS.items()
            for language, slug in zip(LANGUAGES, slugs)
        ]
        self.assertEqual(sorted(pages), sorted(expected))

    def test_every_page_answers_at_its_address_with_the_text_of_its_language(self):
        anonymous = urllib.request.build_opener()
        for index, language in enumerate(LANGUAGES):
            prototype = expected_texts(language)
            self.assertEqual(sorted(prototype), sorted(SLUGS))
            for key, slugs in SLUGS.items():
                prefix = "" if language == "id" else f"/{language}"
                path = f"{prefix}/" if key == "home" else f"{prefix}/{slugs[index]}/"
                with self.subTest(path):
                    with anonymous.open(URL + path, timeout=120) as response:
                        self.assertEqual(response.url, URL + path, "the address redirects")
                        html = response.read().decode()
                    self.assertIn(f'<html lang="{language}', html)
                    text = visible(html, "main")
                    missing = [t for t in prototype[key] if normal(t) not in text]
                    self.assertEqual(missing, [], "texts of the prototype that the page does not show")

    def test_a_second_run_changes_nothing(self):
        before = state()
        for _ in range(2):
            status, body = self.admin.press()
            self.assertEqual(status, 200)
            self.assertIn("semua isi sudah pernah diimpor", body)
        self.assertEqual(state(), before)


class AfterTheEditorsWork(unittest.TestCase):
    """What an Editor changed or removed stays that way."""

    @classmethod
    def setUpClass(cls):
        empty_site()
        test_plugin(FAST_PHOTOS)
        cls.admin = Admin()
        cls.admin.run_until_done()
        php('''
            $editor = get_users( array( 'role' => 'editor' ) )[0];
            wp_set_current_user( $editor->ID );
            $first = static fn( $type ) => get_posts( array( 'post_type' => $type, 'numberposts' => 3,
                'orderby' => 'ID', 'order' => 'ASC', 'fields' => 'ids', 'lang' => '' ) );
            foreach ( array( 'mude_board_member', 'mude_department', 'mude_photo' ) as $type ) {
                list( $change, $trash, $delete ) = $first( $type );
                wp_update_post( array( 'ID' => $change, 'post_title' => "Diubah editor $type", 'menu_order' => 99 ) );
                wp_trash_post( $trash );
                wp_delete_post( $delete, true );
            }
            $page = static fn( $slug ) => get_page_by_path( $slug )->ID;
            wp_update_post( array( 'ID' => $page( 'about' ), 'post_title' => 'Diubah editor', 'post_name' => 'profil',
                // A change of text only: an Editor cannot change the blocks of the page.
                'post_content' => wp_slash( preg_replace( '/(<p[^>]*>)/', '$1Teks editor ',
                    get_post( $page( 'about' ) )->post_content, 1 ) ) ) );
            wp_trash_post( $page( 'history' ) );
            wp_delete_post( $page( 'contact' ), true );
            wp_delete_attachment( get_posts( array( 'post_type' => 'attachment', 'numberposts' => 1,
                'fields' => 'ids', 'lang' => '' ) )[0], true );
            update_option( 'mude_settings', array( 'term_of_office' => '2027–2029' ) );
            wp_update_post( array( 'ID' => $page( 'foundations' ), 'post_status' => 'draft' ) );
        ''')

    def test_press_after_a_complete_import(self):
        before = state()
        self.assertEqual(self.admin.press()[0], 200)
        self.assertEqual(state(), before)

    def test_press_when_the_end_of_the_import_was_not_recorded(self):
        # As after a run that stopped right after its last step.
        before = state()
        php("$done = get_option( 'mude_import' ); unset( $done['done'] ); update_option( 'mude_import', $done );")
        status, body = self.admin.press()
        self.assertEqual(status, 200)
        self.assertIn(DONE, body)
        self.assertEqual(state(), before)


class InterruptedRuns(unittest.TestCase):
    """PHP dies in the middle of a run; pressing again completes the site without doubles."""

    def setUp(self):
        empty_site()
        self.admin = Admin()

    def die_at(self, hook, number, how, post_type):
        """Lets PHP die at the number-th time that the hook runs."""
        action = {
            "exit": "exit;",
            "time limit": "set_time_limit( 1 ); while ( true ) { md5( 'x' ); }",
        }[how]
        only = f"if ( ! $post instanceof WP_Post || '{post_type}' !== $post->post_type ) {{ return $value; }}" if post_type else ""
        test_plugin(FAST_PHOTOS + f'''
            add_filter( '{hook}', static function ( $value, $post = null ) {{
                {only}
                $left = (int) get_option( 'mude_test_interrupt' );
                if ( $left > 0 ) {{
                    update_option( 'mude_test_interrupt', $left - 1 );
                    if ( 1 === $left ) {{ {action} }}
                }}
                return $value;
            }}, 10, 2 );''')
        php(f"update_option( 'mude_test_interrupt', {number} );")

    def check(self, hook, number, how="exit", post_type=""):
        self.die_at(hook, number, how, post_type)
        nonce = self.admin.nonce()
        for _ in range(60):
            status, body = self.admin.press(nonce)
            if not php("return (int) get_option( 'mude_test_interrupt' );"):
                break
        self.assertEqual(php("return (int) get_option( 'mude_test_interrupt' );"), 0, "the run was never interrupted")
        self.assertNotIn(DONE, body)
        self.admin.run_until_done()
        self.assertEqual(counts(), full_counts())
        found = php('''
            $photos = mude_core_photos();
            $pages = get_posts( array( 'post_type' => 'page', 'numberposts' => -1, 'lang' => '', 'meta_key' => 'mude_page_key' ) );
            return array(
                'sizes' => count( array_filter( $photos, static fn( $p ) => count( wp_get_attachment_metadata( $p['image_id'] )['sizes'] ?? array() ) > 0 ) ),
                'linked' => count( array_filter( $pages, static fn( $p ) => 3 === count( pll_get_post_translations( $p->ID ) ) ) ),
                'front' => get_post_field( 'post_name', (int) get_option( 'page_on_front' ) ),
                'files' => count( array_unique( array_map( static fn( $p ) => basename( get_attached_file( $p['image_id'] ) ), $photos ) ) ),
            );
        ''')
        self.assertEqual(found, {"sizes": 34, "linked": 27, "front": "beranda", "files": 34})

    def test_after_a_page_is_stored_but_not_yet_in_its_language(self):
        self.check("wp_insert_post", 2, post_type="page")

    def test_after_a_board_member_is_stored_but_not_recorded(self):
        self.check("wp_insert_post", 3, post_type="mude_board_member")

    def test_while_the_sizes_of_a_photo_are_made(self):
        self.check("intermediate_image_sizes_advanced", 3)

    def test_at_the_time_limit_of_php(self):
        self.check("intermediate_image_sizes_advanced", 2, "time limit")


class TwoClicksAtOnce(unittest.TestCase):
    def test_the_second_click_is_refused_and_nothing_is_doubled(self):
        empty_site()
        test_plugin(FAST_PHOTOS)
        admins = [Admin(), Admin()]
        nonces = [admin.nonce() for admin in admins]
        results = [None, None]

        def click(index):
            results[index] = admins[index].press(nonces[index])

        threads = [threading.Thread(target=click, args=(index,)) for index in (0, 1)]
        for thread in threads:
            thread.start()
        for thread in threads:
            thread.join()
        self.assertEqual(sorted(status for status, _ in results), [200, 409])
        self.assertIn("Impor sedang berjalan", [body for status, body in results if status == 409][0])
        admins[0].run_until_done()
        self.assertEqual(counts(), full_counts())


class OldSiteWithTheSameAddresses(unittest.TestCase):
    """The old site already uses some of the addresses, as published page, draft and media file."""

    def setUp(self):
        empty_site()
        test_plugin(FAST_PHOTOS)
        self.admin = Admin()
        self.old = php('''
            $page = static fn( $slug, $status ) => wp_insert_post( array( 'post_type' => 'page', 'post_status' => $status,
                'post_title' => "Lama $slug", 'post_name' => $slug, 'post_content' => "Isi lama $slug" ) );
            return array(
                'tentang' => $page( 'tentang', 'publish' ),
                'kontak' => $page( 'kontak', 'draft' ),
                'sejarah' => wp_insert_attachment( array( 'post_title' => 'Lama sejarah', 'post_name' => 'sejarah',
                    'post_mime_type' => 'application/pdf', 'post_status' => 'inherit' ) ),
            );
        ''')

    def test_the_import_changes_nothing_and_names_every_conflict(self):
        nonce = self.admin.nonce()
        screen = visible(self.admin.screen())
        before = state()
        self.assertTrue(self.admin.button_disabled())
        self.assertIn(BLOCKED, screen)
        for slug, post in self.old.items():
            with self.subTest(slug):
                self.assertIn(f"Alamat {slug} untuk halaman", screen)
                self.assertIn(f"(ID {post}", screen)
        # A form that was open before the conflict appeared.
        status, body = self.admin.press(nonce)
        self.assertEqual(status, 200)
        self.assertIn("Tidak ada yang diubah", body)
        self.assertEqual(state(), before)

    def test_after_the_new_slugs_the_import_runs_and_leaves_the_old_entries(self):
        php(f'''
            foreach ( json_decode( '{json.dumps(self.old)}', true ) as $slug => $id ) {{
                wp_update_post( array( 'ID' => $id, 'post_name' => "$slug-lama" ) );
            }}
        ''')
        self.assertFalse(self.admin.button_disabled())
        self.admin.run_until_done()
        old = php(f'''
            return array_map( static fn( $id ) => array( get_post_field( 'post_name', $id ), get_post_field( 'post_title', $id ),
                get_post_status( $id ) ), array_values( json_decode( '{json.dumps(self.old)}', true ) ) );
        ''')
        self.assertEqual([entry[0] for entry in old], ["tentang-lama", "kontak-lama", "sejarah-lama"])
        self.assertEqual([entry[1] for entry in old], ["Lama tentang", "Lama kontak", "Lama sejarah"])
        self.assertEqual(old[1][2], "draft")
        self.assertEqual(
            php("return array_map( static fn( $s ) => get_page_by_path( $s )->post_status, array( 'tentang', 'kontak', 'sejarah' ) );"),
            ["publish", "publish", "publish"],
        )


if __name__ == "__main__":
    unittest.main()
