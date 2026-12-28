"""Board members (TASK-010), checked on the running local site.

Run: python3 tests/pengurus/test_pengurus.py

Needs the site of bin/mulai.sh. MUDE_URL (default http://localhost:8088) and, for a second
instance, COMPOSE_PROJECT_NAME must name the same site. Creates its own members, photo and
accounts and deletes only those. The move buttons number all members 1, 2, 3 and so on, so
on a site with a board the numbers change, but the order of those members does not.
"""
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
from concurrent.futures import ThreadPoolExecutor
from html.parser import HTMLParser
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
BASE = os.environ.get("MUDE_URL", "http://localhost:8088").rstrip("/")
TAG = "UjiPgr" + secrets.token_hex(4)
GROUPS = ("vorsitzender", "harian", "penasehat")


def teks(id_, de, en):
    return {"id": id_, "de": de, "en": en}


# Literal values of prototype/src/terjemahan.py.
ROLES = {
    "Vorsitzender": teks("Vorsitzender", "Vorsitzender", "Chair of the board"),
    "Ketua": teks("Ketua", "Vorsitz", "Chair"),
    "Wakil ketua I": teks("Wakil ketua I", "Stellvertretender Vorsitz I", "Deputy chair I"),
    "Wakil ketua II": teks("Wakil ketua II", "Stellvertretender Vorsitz II", "Deputy chair II"),
    "Sekretaris": teks("Sekretaris", "Schriftführung", "Secretary"),
    "Sekretaris I": teks("Sekretaris I", "Schriftführung I", "Secretary I"),
    "Bendahara": teks("Bendahara", "Kassenführung", "Treasurer"),
    "Penasehat": teks("Penasehat", "Beirat", "Advisory board"),
}

# Literal board of prototype/src/template.html (decree 664/KEP/I.0/D/2025).
DIYAH = "dr. Diyah Nahdiyati, Sp.A., M.Kes., MHBA."
YUMIN = "Dr. Abdurrahman Ali El Yumin"
TAQI = "Muhammad Taqiyuddin Ar Rofi"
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

created, users = set(), []
editor = author = contributor = None


def password(name):
    if os.environ.get(name):
        return os.environ[name]
    for line in (ROOT / ".env").read_text().splitlines():
        if line.startswith(name + "="):
            return line.split("=", 1)[1]
    raise RuntimeError(f"{name} is missing: run bin/mulai.sh")


def php(code, data=None):
    """Runs PHP inside WordPress. `data` arrives as $in, the value of `return` is returned."""
    encoded = json.dumps(data).replace("\\", "\\\\").replace("'", "\\'")
    script = (
        f"<?php $in = json_decode( '{encoded}', true ); $out = ( function () use ( $in ) {{ {code} }} )();"
        ' echo "\\n@@" . wp_json_encode( $out );'
    )
    run = subprocess.run(
        ["bash", str(ROOT / "bin/wp.sh"), "eval-file", "-"],
        input=script, capture_output=True, text=True, timeout=180,
    )
    if run.returncode or "\n@@" not in run.stdout:
        raise RuntimeError(f"WP-CLI failed: {run.stderr[-800:]} {run.stdout[-800:]}")
    return json.loads(run.stdout.rsplit("\n@@", 1)[1])


def read(*ids):
    """Returns the read functions reduced to `ids`, and the raw stored state per id."""
    out = php(
        """
        $pos = array();
        foreach ( $in['ids'] as $id ) {
            $p = get_post( $id );
            $pos[ $id ] = $p ? array(
                'status'  => $p->post_status,
                'title'   => $p->post_title,
                'order'   => $p->menu_order,
                'jabatan' => get_post_meta( $id, 'mude_jabatan', true ),
                'foto'    => (int) get_post_thumbnail_id( $id ),
            ) : null;
        }
        $hasil = array( 'pimpinan' => mude_core_pimpinan() );
        foreach ( $in['groups'] as $g ) {
            $hasil[ $g ] = mude_core_pengurus( $g );
        }
        $hasil['pos'] = (object) $pos;
        return $hasil;
        """,
        {"ids": list(ids), "groups": GROUPS},
    )
    for key in GROUPS + ("pimpinan",):
        out[key] = [entry for entry in out[key] if entry["id"] in ids]
    out["pos"] = {int(key): value for key, value in out["pos"].items()}
    return out


def pairs(entries):
    """[(name, [role, ...]), ...] as the theme would print one language."""
    return [(entry["nama"], entry["jabatan"]) for entry in entries]


class Form(HTMLParser):
    """Collects what a browser would send for the form with the given id."""

    def __init__(self, page, form_id="post"):
        super().__init__(convert_charrefs=True)
        self.form_id, self.inside, self.fields = form_id, False, {}
        self.textarea = self.select = None
        self.template = 0
        self.feed(page)

    def handle_starttag(self, tag, attrs):
        a = dict(attrs)
        if tag == "form":
            self.inside = a.get("id") == self.form_id
        if tag == "template":
            self.template += 1
        if not self.inside or self.template:
            return
        name = a.get("name")
        if tag == "input" and name:
            kind = a.get("type", "text")
            if kind in ("submit", "button", "file") or (kind in ("checkbox", "radio") and "checked" not in a):
                return
            self.fields[name] = a.get("value") or ""
        elif tag == "textarea" and name:
            self.textarea = name
            self.fields[name] = ""
        elif tag == "select" and name:
            self.select = name
        elif tag == "option" and self.select:
            if "selected" in a or self.select not in self.fields:
                self.fields[self.select] = a.get("value") or ""

    def handle_endtag(self, tag):
        if tag == "form":
            self.inside = False
        elif tag == "template":
            self.template -= 1
        elif tag == "textarea":
            self.textarea = None
        elif tag == "select":
            self.select = None

    def handle_data(self, data):
        if self.textarea:
            self.fields[self.textarea] += data


def with_positions(fields, positions):
    """Replaces the positions of a form. A position is (group, Teks or prototype role name)."""
    data = {key: value for key, value in fields.items() if not key.startswith("mude_jabatan[")}
    for i, (group, role) in enumerate(positions):
        role = ROLES[role] if isinstance(role, str) else role
        data[f"mude_jabatan[{i}][kelompok]"] = group
        for code in ("id", "de", "en"):
            data[f"mude_jabatan[{i}][jabatan][{code}]"] = role[code]
    return data


class Session:
    def __init__(self, user=None, secret=None):
        self.jar = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar))
        if user:
            self.request("/wp-login.php")
            self.request("/wp-login.php", {"log": user, "pwd": secret, "testcookie": "1"})
            if not any(cookie.name.startswith("wordpress_logged_in_") for cookie in self.jar):
                raise RuntimeError(f"login failed for {user}")

    def request(self, path, data=None):
        url = path if path.startswith("http") else BASE + path
        body = urllib.parse.urlencode(data, doseq=True).encode() if data is not None else None
        try:
            with self.opener.open(url, body, timeout=90) as response:
                return response.status, response.read().decode("utf-8", "replace")
        except urllib.error.HTTPError as error:
            return error.code, error.read().decode("utf-8", "replace")

    def new_form(self):
        status, page = self.request("/wp-admin/post-new.php?post_type=mude_pengurus")
        assert status == 200, status
        fields = Form(page).fields
        created.add(int(fields["post_ID"]))
        return fields

    def edit_page(self, pid):
        status, page = self.request(f"/wp-admin/post.php?post={pid}&action=edit")
        assert status == 200, status
        return page

    def list_page(self, extra=""):
        status, page = self.request(f"/wp-admin/edit.php?post_type=mude_pengurus{extra}")
        assert status == 200, status
        return page

    def submit(self, fields, button="save"):
        data = dict(fields)
        data[button] = "x"
        return self.request("/wp-admin/post.php", data)

    def create(self, name, positions, button="publish", **changes):
        """Creates a member through the form. Returns (id, page shown after saving)."""
        fields = self.new_form()
        data = with_positions(fields, positions)
        data["post_title"] = name
        data.update(changes)
        status, page = self.submit(data, button)
        assert status == 200, (status, page[-500:])
        return int(fields["post_ID"]), page

    def update(self, pid, button="save", positions=None, **changes):
        fields = Form(self.edit_page(pid)).fields
        if positions is not None:
            fields = with_positions(fields, positions)
        fields.update(changes)
        status, page = self.submit(fields, button)
        assert status == 200, status
        return page

    def find_row(self, pid):
        """The list shows 20 rows a page. Returns the HTML of the page that holds the row."""
        for number in range(1, 20):
            page = self.list_page(f"&paged={number}")
            if f'<tr id="post-{pid}"' in page:
                return page
        raise AssertionError(f"member {pid} is not in the list")

    def move_link(self, pid, direction):
        found = re.search(
            rf'href="([^"]*action=mude_core_geser_pengurus&#038;pengurus={pid}&#038;arah={direction}[^"]*)"',
            self.find_row(pid),
        )
        assert found, f"no move link for {pid}"
        return html.unescape(found.group(1))

    def bulk(self, action, *ids, **extra):
        nonce = re.search(r'name="_wpnonce" value="(\w+)"', self.list_page()).group(1)
        query = {"post_type": "mude_pengurus", "post_status": "all", "action": action,
                 "action2": "-1", "post[]": list(ids), "_wpnonce": nonce, **extra}
        return self.request("/wp-admin/edit.php?" + urllib.parse.urlencode(query, doseq=True))


def name(label):
    return f"{TAG} {label}"


def setUpModule():
    global editor, author, contributor
    editor = Session("editor", password("MUDE_EDITOR_PASSWORD"))
    sessions = []
    for role in ("author", "contributor"):
        login, secret = f"{TAG}_{role}".lower(), secrets.token_urlsafe(24)
        users.append(php(
            "return wp_insert_user( array( 'user_login' => $in[0], 'user_pass' => $in[1], 'role' => $in[2],"
            " 'user_email' => $in[0] . '@example.test' ) );",
            [login, secret, role],
        ))
        sessions.append(Session(login, secret))
    author, contributor = sessions


def tearDownModule():
    php(
        """
        require_once ABSPATH . 'wp-admin/includes/user.php';
        $ids = $in['ids'];
        foreach ( get_posts( array( 'post_type' => 'mude_pengurus', 'post_status' => 'any,trash,auto-draft', 'numberposts' => -1 ) ) as $p ) {
            if ( false !== stripos( $p->post_title . wp_json_encode( get_post_meta( $p->ID ) ), $in['tag'] ) ) {
                $ids[] = $p->ID;
            }
        }
        foreach ( array_unique( $ids ) as $id ) {
            if ( 'mude_pengurus' === get_post_type( $id ) ) {
                wp_delete_post( $id, true );
            }
        }
        foreach ( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any', 'numberposts' => -1 ) ) as $p ) {
            if ( $in['tag'] === $p->post_title ) {
                wp_delete_attachment( $p->ID, true );
            }
        }
        foreach ( $in['users'] as $user ) {
            wp_delete_user( $user );
        }
        return true;
        """,
        {"ids": sorted(created), "users": users, "tag": TAG},
    )


class PrototypeBoard(unittest.TestCase):
    """The board of the prototype, entered through the edit form, gives both orders of the prototype."""

    @classmethod
    def setUpClass(cls):
        # An Editor would probably type the four Vorsitzender first. The order field then
        # moves the two who are also in the daily leadership to their place.
        people = [
            (DIYAH, [("vorsitzender", "Vorsitzender")], 1),
            (YUMIN, [("vorsitzender", "Vorsitzender")], 2),
            (TAQI, [("harian", "Sekretaris"), ("vorsitzender", "Vorsitzender")], 6),
            (YOSI, [("vorsitzender", "Vorsitzender"), ("harian", "Bendahara")], 8),
            (ALDA, [("harian", "Ketua")], 3),
            (FACHRI, [("harian", "Wakil ketua I")], 4),
            (IRMA, [("harian", "Wakil ketua II")], 5),
            (INDAR, [("harian", "Sekretaris I")], 7),
        ]
        people += [(adviser, [("penasehat", "Penasehat")], 9 + i) for i, adviser in enumerate(ADVISERS)]
        # Each person has an own number, so the requests can run side by side.
        with ThreadPoolExecutor(4) as pool:
            jobs = {
                person: pool.submit(editor.create, person, positions, menu_order=str(9000 + number))
                for person, positions, number in people
            }
        cls.ids = {person: job.result()[0] for person, job in jobs.items()}
        cls.out = read(*cls.ids.values())

    def expected(self, rows):
        return [(person, [ROLES[role] for role in roles]) for person, roles in rows]

    def test_board_page_order(self):
        self.assertEqual(pairs(self.out["vorsitzender"]), self.expected([
            (DIYAH, ["Vorsitzender"]), (YUMIN, ["Vorsitzender"]),
            (TAQI, ["Vorsitzender"]), (YOSI, ["Vorsitzender"]),
        ]))
        self.assertEqual(pairs(self.out["harian"]), self.expected([
            (ALDA, ["Ketua"]), (FACHRI, ["Wakil ketua I"]), (IRMA, ["Wakil ketua II"]),
            (TAQI, ["Sekretaris"]), (INDAR, ["Sekretaris I"]), (YOSI, ["Bendahara"]),
        ]))
        self.assertEqual([entry["nama"] for entry in self.out["penasehat"]], ADVISERS)

    def test_home_page_order_each_person_once_with_all_roles(self):
        self.assertEqual(pairs(self.out["pimpinan"]), self.expected([
            (DIYAH, ["Vorsitzender"]), (YUMIN, ["Vorsitzender"]),
            (TAQI, ["Vorsitzender", "Sekretaris"]), (YOSI, ["Vorsitzender", "Bendahara"]),
            (ALDA, ["Ketua"]), (FACHRI, ["Wakil ketua I"]), (IRMA, ["Wakil ketua II"]),
            (INDAR, ["Sekretaris I"]),
        ]))

    def test_entry_shape(self):
        first = self.out["pimpinan"][0]
        self.assertEqual(first, {
            "id": self.ids[DIYAH], "nama": DIYAH, "foto_id": 0, "jabatan": [ROLES["Vorsitzender"]],
        })
        for key in GROUPS + ("pimpinan",):
            for entry in self.out[key]:
                self.assertEqual(list(entry), ["id", "nama", "foto_id", "jabatan"])
                self.assertIs(type(entry["id"]), int)
                self.assertIs(type(entry["foto_id"]), int)


class Publishing(unittest.TestCase):
    NOTICE = "Disimpan sebagai draf dan tidak tampil di situs, karena belum lengkap"

    def assert_held_back(self, pid, page):
        out = read(pid)
        self.assertEqual(out["pos"][pid]["status"], "draft")
        self.assertEqual([out[key] for key in GROUPS + ("pimpinan",)], [[], [], [], []])
        self.assertIn(self.NOTICE, page)
        self.assertIn("Draf disimpan.", page)
        self.assertNotIn("Pengurus diterbitkan", page)

    def test_form_says_what_is_missing_keeps_the_input_and_publishes_when_complete(self):
        half = teks("Humas", "", "")
        pid, page = editor.create("   ", [("harian", "Ketua"), ("", half)])
        self.assert_held_back(pid, page)
        self.assertIn("Nama belum diisi.", page)
        self.assertIn("Jabatan 2: kelompok belum dipilih.", page)
        self.assertIn("Jabatan 2: nama jabatan belum diisi untuk bahasa Deutsch, English.", page)
        self.assertEqual(read(pid)["pos"][pid]["jabatan"], [
            {"kelompok": "harian", "jabatan": ROLES["Ketua"]},
            {"kelompok": "", "jabatan": half},
        ])

        page = editor.update(pid, "publish", positions=[], post_title=name("formulir"))
        self.assert_held_back(pid, page)
        self.assertIn("Belum ada jabatan.", page)
        self.assertIn("Belum lengkap, tidak tampil di situs", editor.find_row(pid))

        page = editor.update(pid, "publish", positions=[("harian", "Ketua")])
        self.assertIn("Pengurus diterbitkan dan tampil di situs.", page)
        self.assertNotIn(self.NOTICE, page)
        self.assertEqual(pairs(read(pid)["harian"]), [(name("formulir"), [ROLES["Ketua"]])])

        # A published member that loses one language leaves the site.
        page = editor.update(pid, positions=[("harian", teks("Ketua", "Vorsitz", ""))])
        self.assert_held_back(pid, page)
        self.assertIn("Jabatan 1: nama jabatan belum diisi untuk bahasa English.", page)

    def test_direct_api_calls_cannot_publish_incomplete_data(self):
        full = {"kelompok": "harian", "jabatan": ROLES["Ketua"]}
        cases = {
            "complete": (name("c"), [full]),
            "no name": ("", [full]),
            "blank name": ("   ", [full]),
            "markup name": ("<b></b>", [full]),
            "no position": (name("p"), []),
            "no id": (name("i"), [{"kelompok": "harian", "jabatan": teks("", "B", "C")}]),
            "no de": (name("d"), [{"kelompok": "harian", "jabatan": teks("A", "  ", "C")}]),
            "no en": (name("e"), [{"kelompok": "harian", "jabatan": teks("A", "B", "")}]),
            "no group": (name("g"), [{"kelompok": "", "jabatan": teks("A", "B", "C")}]),
            "unknown group": (name("u"), [{"kelompok": "bendahara", "jabatan": teks("A", "B", "C")}]),
            "one of two": (name("o"), [full, {"kelompok": "harian", "jabatan": teks("A", "", "")}]),
        }
        out = php(
            """
            $ids = array();
            foreach ( $in['cases'] as $key => $case ) {
                $ids[ $key ] = wp_insert_post( array(
                    'post_type' => 'mude_pengurus', 'post_status' => 'publish', 'post_title' => $case[0],
                    'meta_input' => array( 'mude_jabatan' => $case[1], 'mude_uji' => $in['tag'] ),
                ) );
            }
            $base = array( 'post_type' => 'mude_pengurus', 'post_title' => $in['tag'] . ' later' );
            $ids['added without positions'] = wp_insert_post( $base + array( 'post_status' => 'publish' ) );
            $ids['updated to publish']      = wp_insert_post( $base + array( 'post_status' => 'draft' ) );
            wp_update_post( array( 'ID' => $ids['updated to publish'], 'post_status' => 'publish' ) );
            return array( 'ids' => $ids, 'status' => array_map( 'get_post_status', $ids ) );
            """,
            {"tag": TAG, "cases": cases},
        )
        created.update(out["ids"].values())
        expected = {key: "draft" for key in out["ids"]}
        expected["complete"] = "publish"
        self.assertEqual(out["status"], expected)
        listed = read(*out["ids"].values())["harian"]
        self.assertEqual([entry["id"] for entry in listed], [out["ids"]["complete"]])

    def test_bulk_edit_and_quick_edit_publish_only_complete_members(self):
        complete, _ = editor.create(name("massal"), [("harian", "Ketua")], "save")
        incomplete, _ = editor.create(name("massal kurang"), [("harian", teks("A", "", ""))], "save")
        self.assertEqual(read(complete)["pos"][complete]["status"], "draft")

        self.assertEqual(editor.bulk("edit", complete, incomplete, _status="publish", bulk_edit="x")[0], 200)
        pos = read(complete, incomplete)["pos"]
        self.assertEqual([pos[complete]["status"], pos[incomplete]["status"]], ["publish", "draft"])
        self.assertEqual(pos[complete]["jabatan"], [{"kelompok": "harian", "jabatan": ROLES["Ketua"]}])

        page = editor.list_page()
        self.assertNotIn("editinline", page)
        self.assertNotIn('<option value="edit"', page)
        # The request of Quick Edit, sent although the screen offers no Quick Edit.
        nonce = re.search(r'name="_inline_edit" value="(\w+)"', page)
        self.assertIsNotNone(nonce)
        status, answer = editor.request("/wp-admin/admin-ajax.php", {
            "action": "inline-save", "_inline_edit": nonce.group(1), "post_ID": incomplete,
            "post_type": "mude_pengurus", "post_title": name("massal disunting"), "_status": "publish",
            "screen": "edit-mude_pengurus", "post_view": "list",
        })
        self.assertEqual(status, 200)
        out = read(incomplete)["pos"][incomplete]
        self.assertEqual((out["title"], out["status"]), (name("massal disunting"), "draft"))

    def test_trash_hides_and_restore_keeps_the_data(self):
        pid, _ = editor.create(name("dibuang"), [("vorsitzender", "Vorsitzender")])
        before = read(pid)["pos"][pid]
        self.assertEqual(editor.bulk("trash", pid)[0], 200)
        out = read(pid)
        self.assertEqual(out["pos"][pid]["status"], "trash")
        self.assertEqual(out["vorsitzender"] + out["pimpinan"], [])
        self.assertEqual(editor.bulk("untrash", pid)[0], 200)
        after = read(pid)["pos"][pid]
        self.assertEqual(after["status"], "draft")  # WordPress restores as a draft.
        self.assertEqual(after["jabatan"], before["jabatan"])
        editor.update(pid, "publish")
        self.assertEqual([entry["id"] for entry in read(pid)["vorsitzender"]], [pid])


class Order(unittest.TestCase):
    def rows(self, ids):
        found = []
        for number in range(1, 20):
            page = editor.list_page(f"&paged={number}")
            found += [int(i) for i in re.findall(r'<tr id="post-(\d+)"', page)]
            if set(ids) <= set(found):
                break
        return [i for i in found if i in ids]

    def listed(self, ids):
        return [entry["id"] for entry in read(*ids)["harian"]]

    def test_number_then_age_decides_and_move_buttons_swap_neighbours(self):
        a, _ = editor.create(name("urut a"), [("harian", "Ketua")], menu_order="9502")
        b, _ = editor.create(name("urut b"), [("harian", "Ketua")], menu_order="9501")
        c, _ = editor.create(name("urut c"), [("harian", "Ketua")], menu_order="9502")
        ids = (a, b, c)
        self.assertEqual(self.listed(ids), [b, a, c])
        self.assertEqual(self.rows(ids), [b, a, c])
        self.assertGreater(int(editor.new_form()["menu_order"]), 9502)

        editor.update(c, menu_order="9500")
        self.assertEqual(self.listed(ids), [c, b, a])

        link = editor.move_link(a, "naik")
        forged = re.sub(r"_wpnonce=\w+", "_wpnonce=0123456789", link)
        self.assertEqual(editor.request(forged)[0], 403)
        for session in (author, contributor, Session()):
            session.request(link)
        self.assertEqual(self.listed(ids), [c, b, a], "a refused request moved a member")

        status, page = editor.request(link)
        self.assertEqual(status, 200)
        self.assertIn("Urutan disimpan: " + name("urut a"), page)
        self.assertEqual(self.listed(ids), [c, a, b])
        editor.request(editor.move_link(a, "turun"))
        self.assertEqual(self.listed(ids), [c, b, a])
        out = read(*ids)["pos"]
        self.assertEqual([out[i]["status"] for i in ids], ["publish"] * 3)
        self.assertEqual(out[a]["jabatan"], [{"kelompok": "harian", "jabatan": ROLES["Ketua"]}])


class Access(unittest.TestCase):
    def test_authors_and_contributors_cannot_manage(self):
        pid, _ = editor.create(name("hak"), [("harian", "Ketua")])
        fields = Form(editor.edit_page(pid)).fields
        before = read(pid)["pos"][pid]
        for session in (author, contributor, Session()):
            for path in ("edit.php?post_type=mude_pengurus", "post-new.php?post_type=mude_pengurus",
                         f"post.php?post={pid}&action=edit"):
                status, page = session.request("/wp-admin/" + path)
                self.assertNotIn(name("hak"), page)
                self.assertNotIn("mude_core_pengurus_nonce", page)
            attempt = dict(fields, post_title=name("diambil alih"), save="x")
            session.request("/wp-admin/post.php", attempt)
        self.assertEqual(author.request("/wp-admin/edit.php?post_type=mude_pengurus")[0], 403)
        self.assertEqual(read(pid)["pos"][pid], before)

    def test_wrong_nonce_changes_no_positions(self):
        pid, _ = editor.create(name("nonce"), [("harian", "Ketua")])
        fields = with_positions(Form(editor.edit_page(pid)).fields, [("vorsitzender", "Vorsitzender")])
        fields["mude_core_pengurus_nonce"] = "0123456789"
        editor.submit(fields)
        self.assertEqual(read(pid)["pos"][pid]["jabatan"], [{"kelompok": "harian", "jabatan": ROLES["Ketua"]}])

        fields = with_positions(Form(editor.edit_page(pid)).fields, [])
        fields["_wpnonce"] = "0123456789"
        self.assertEqual(editor.submit(fields)[0], 403)
        self.assertEqual(read(pid)["pos"][pid]["status"], "publish")

    def test_no_public_url_and_no_rest_route(self):
        pid, _ = editor.create(name("rahasia"), [("harian", "Ketua")])
        slug = php("return get_post( $in )->post_name ?: sanitize_title( get_post( $in )->post_title );", pid)
        visitor = Session()
        for path in (f"/?p={pid}", f"/?post_type=mude_pengurus&p={pid}"):
            status, page = visitor.request(path)
            self.assertEqual(status, 404, path)
            self.assertNotIn(name("rahasia"), page)
        for path in (f"/?mude_pengurus={slug}", f"/mude_pengurus/{slug}/", "/?post_type=mude_pengurus",
                     "/feed/?post_type=mude_pengurus", f"/?s={TAG}", "/wp-sitemap.xml"):
            page = visitor.request(path)[1]
            self.assertNotIn("single-mude_pengurus", page, path)
            self.assertNotIn(f"mude_pengurus={slug}", page, path)
            self.assertNotIn("post-type-archive-mude_pengurus", page, path)
        for session in (visitor, editor):
            self.assertEqual(session.request("/wp-json/wp/v2/mude_pengurus")[0], 404)
            self.assertNotIn("mude_pengurus", session.request("/wp-json/wp/v2/types")[1])
        self.assertNotIn(name("rahasia"), visitor.request(f"/wp-json/wp/v2/search?search={TAG}")[1])


class Input(unittest.TestCase):
    def test_quotes_and_backslashes_survive_repeated_saving(self):
        value = 'O\'Neil "Abu" \\ C:\\dir \\\\ & Söhne ’ محمد 🌙'
        pid, _ = editor.create(f"{TAG} {value}", [("harian", teks(value, value, value))])
        editor.update(pid)
        editor.update(pid)
        out = read(pid)
        self.assertEqual(pairs(out["harian"]), [(f"{TAG} {value}", [teks(value, value, value)])])

    def test_html_and_script_are_removed_or_escaped(self):
        attack = "<script>alert(1)</script><img src=x onerror=alert(2)><b>tebal</b>"
        breakout = '" autofocus onfocus="alert(3)'
        pid, _ = editor.create(
            f"{TAG} {attack}{breakout}",
            [("harian", teks(f"</textarea>{attack}", breakout, f"x{attack}"))],
        )
        out = read(pid)
        self.assertNotRegex(json.dumps([out["harian"], out["pos"][pid]]), r"<\s*/?\s*(script|img|b|textarea)\b")
        self.assertEqual(out["harian"][0]["jabatan"][0]["de"], breakout)
        for page in (editor.edit_page(pid), editor.find_row(pid)):
            self.assertNotIn("alert(1)</script>", page)
            self.assertNotIn("onerror=alert(2)", page)
            self.assertNotIn('" autofocus onfocus="alert(3)', page)


class Photo(unittest.TestCase):
    def test_photo_is_optional_and_can_be_removed(self):
        photo = php(
            """
            require_once ABSPATH . 'wp-admin/includes/image.php';
            $png  = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==' );
            // Written directly: the plugin accepts uploads only through the Media screens.
            $file = wp_upload_dir()['path'] . '/' . $in . '.png';
            file_put_contents( $file, $png );
            $id = wp_insert_attachment( array( 'post_title' => $in, 'post_mime_type' => 'image/png', 'post_status' => 'inherit' ), $file );
            wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $file ) );
            return $id;
            """,
            TAG,
        )
        pid, _ = editor.create(name("berfoto"), [("harian", "Ketua")], _thumbnail_id=str(photo))
        self.assertEqual(read(pid)["harian"][0]["foto_id"], photo)
        self.assertIn('alt="Ada foto"', editor.find_row(pid))
        editor.update(pid, _thumbnail_id="-1")
        out = read(pid)
        self.assertEqual(out["harian"][0]["foto_id"], 0)
        self.assertEqual(out["pos"][pid]["status"], "publish")


if __name__ == "__main__":
    unittest.main(verbosity=2)
