"""Departments (TASK-011), checked on the running local site.

Run: python3 tests/departments/test_departments.py

Needs the site of bin/start.sh. MUDE_URL (default http://localhost:8088) and, for a second
instance, COMPOSE_PROJECT_NAME must name the same site. Creates its own departments and
accounts and deletes only those.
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
from html.parser import HTMLParser
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
BASE = os.environ.get("MUDE_URL", "http://localhost:8088").rstrip("/")
TAG = "TestDept" + secrets.token_hex(4)
CHAIR_TAG = "Ketua" + secrets.token_hex(4)
LANGUAGES = {"id": "Indonesia", "de": "Deutsch", "en": "English"}

created = set()
users = []
editor = author = contributor = None


def password(name):
    if os.environ.get(name):
        return os.environ[name]
    for line in (ROOT / ".env").read_text().splitlines():
        if line.startswith(name + "="):
            return line.split("=", 1)[1]
    raise RuntimeError(f"{name} is missing: run bin/start.sh")


def php(code, data=None):
    """Runs PHP inside WordPress. `data` arrives as $in, the value of `return` is returned."""
    encoded = json.dumps(data).replace("\\", "\\\\").replace("'", "\\'")
    script = (
        f"<?php $in = json_decode( '{encoded}', true ); $out = ( function () use ( $in ) {{ {code} }} )();"
        ' echo "\\n@@" . wp_json_encode( $out );'
    )
    run = subprocess.run(
        ["bash", str(ROOT / "bin/wp.sh"), "eval-file", "-"],
        input=script, capture_output=True, text=True, timeout=120,
    )
    if run.returncode or "\n@@" not in run.stdout:
        raise RuntimeError(f"WP-CLI failed: {run.stderr[-800:]} {run.stdout[-800:]}")
    return json.loads(run.stdout.rsplit("\n@@", 1)[1])


def read(*ids):
    """Returns (entries of mude_core_departments() that are in `ids`, raw stored state per id)."""
    out = php(
        """
        $pos = array();
        foreach ( $in as $id ) {
            $p = get_post( $id );
            $pos[ $id ] = $p ? array(
                'status'     => $p->post_status,
                'title'      => $p->post_title,
                'order'      => $p->menu_order,
                'name'       => get_post_meta( $id, 'mude_name', true ),
                'chair'      => get_post_meta( $id, 'mude_chair', true ),
                'members'    => get_post_meta( $id, 'mude_members', true ),
            ) : null;
        }
        return array( 'list' => mude_core_departments(), 'pos' => (object) $pos );
        """,
        list(ids),
    )
    listed = [entry for entry in out["list"] if entry["id"] in ids]
    return listed, {int(key): value for key, value in out["pos"].items()}


class Form(HTMLParser):
    """Collects what a browser would send for the form with the given id."""

    def __init__(self, page, form_id="post"):
        super().__init__(convert_charrefs=True)
        self.form_id, self.inside, self.fields = form_id, False, {}
        self.textarea = self.select = None
        self.feed(page)

    def handle_starttag(self, tag, attrs):
        a = dict(attrs)
        if tag == "form":
            self.inside = a.get("id") == self.form_id
        if not self.inside:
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
        elif tag == "textarea":
            self.textarea = None
        elif tag == "select":
            self.select = None

    def handle_data(self, data):
        if self.textarea:
            self.fields[self.textarea] += data


class Session:
    def __init__(self, user=None, secret=None):
        self.jar = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar))
        if user:
            self.request("/wp-login.php")
            self.request("/wp-login.php", {"log": user, "pwd": secret, "testcookie": "1"})
            if not self.logged_in_cookie():
                raise RuntimeError(f"login failed for {user}")

    def logged_in_cookie(self):
        for cookie in self.jar:
            if cookie.name.startswith("wordpress_logged_in_"):
                return urllib.parse.unquote(cookie.value)
        return None

    def request(self, path, data=None):
        url = path if path.startswith("http") else BASE + path
        body = urllib.parse.urlencode(data, doseq=True).encode() if data is not None else None
        try:
            with self.opener.open(url, body, timeout=60) as response:
                return response.status, response.read().decode("utf-8", "replace")
        except urllib.error.HTTPError as error:
            return error.code, error.read().decode("utf-8", "replace")

    def new_form(self):
        status, page = self.request("/wp-admin/post-new.php?post_type=mude_department")
        assert status == 200, status
        fields = Form(page).fields
        created.add(int(fields["post_ID"]))
        return fields

    def edit_page(self, pid):
        status, page = self.request(f"/wp-admin/post.php?post={pid}&action=edit")
        assert status == 200, status
        return page

    def list_page(self, search="", extra=""):
        """The list shows 20 rows a page, so a test that looks for a row searches for its name."""
        if search:
            extra += "&s=" + urllib.parse.quote(search)
        status, page = self.request(f"/wp-admin/edit.php?post_type=mude_department{extra}")
        assert status == 200, status
        return page

    def submit(self, fields, button="save", **changes):
        data = dict(fields)
        for key, value in changes.items():
            if key in ("name_id", "name_de", "name_en"):
                key = f"mude_department[name][{key[5:]}]"
            elif key in ("chair", "members"):
                key = f"mude_department[{key}]"
            data[key] = value
        data[button] = "x"
        return self.request("/wp-admin/post.php", data)

    def create(self, button="publish", **values):
        """Creates a department through the form. Returns (id, page shown after saving)."""
        fields = self.new_form()
        status, page = self.submit(fields, button, **values)
        assert status == 200, (status, page[-500:])
        return int(fields["post_ID"]), page

    def update(self, pid, button="save", **changes):
        status, page = self.submit(Form(self.edit_page(pid)).fields, button, **changes)
        assert status == 200, status
        return page

    def row_link(self, pid, action, search, view=""):
        page = self.list_page(search, view)
        links = (html.unescape(href) for href in re.findall(r"href=[\"']([^\"']*post\.php[^\"']*)", page))
        found = [link for link in links if f"post={pid}&action={action}&" in link]
        assert found, f"no {action} link for {pid}"
        return found[0]

    def bulk_publish(self, *ids, nonce=None):
        nonce = nonce or re.search(r'name="_wpnonce" value="(\w+)"', self.list_page()).group(1)
        query = {
            "post_type": "mude_department", "post_status": "all", "action": "edit", "action2": "-1",
            "post[]": list(ids), "_status": "publish", "bulk_edit": "x", "_wpnonce": nonce,
        }
        return self.request("/wp-admin/edit.php?" + urllib.parse.urlencode(query, doseq=True))

    def quick_publish(self, pid, nonce=None):
        nonce = nonce or re.search(r'name="_inline_edit" value="(\w+)"', self.list_page()).group(1)
        return self.request("/wp-admin/admin-ajax.php", {
            "action": "inline-save", "_inline_edit": nonce, "post_ID": pid, "post_type": "mude_department",
            "_status": "publish", "screen": "edit-mude_department", "post_view": "list",
        })


def names(label):
    return {f"name_{code}": f"{TAG} {label} {code}" for code in LANGUAGES}


def text(label):
    return {code: f"{TAG} {label} {code}" for code in LANGUAGES}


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
        foreach ( get_posts( array( 'post_type' => 'mude_department', 'post_status' => 'any,trash,auto-draft', 'numberposts' => -1 ) ) as $p ) {
            if ( false !== stripos( $p->post_title . wp_json_encode( get_post_meta( $p->ID ) ), $in['tag'] ) ) {
                $ids[] = $p->ID;
            }
        }
        foreach ( array_unique( $ids ) as $id ) {
            if ( 'mude_department' === get_post_type( $id ) ) {
                wp_delete_post( $id, true );
            }
        }
        foreach ( $in['users'] as $user ) {
            wp_delete_user( $user );
        }
        return true;
        """,
        {"ids": sorted(created), "users": users, "tag": TAG},
    )


class Fields(unittest.TestCase):
    def test_full_department_is_published_in_the_contract_shape(self):
        pid, _ = editor.create(
            chair="Dr. Contoh Satu, M.Sc.",
            members="Contoh Dua, S.T., M.Eng.\r\nContoh Tiga",
            **names("lengkap"),
        )
        listed, stored = read(pid)
        self.assertEqual(listed, [{
            "id": pid, "name": text("lengkap"), "chair": "Dr. Contoh Satu, M.Sc.",
            "members": ["Contoh Dua, S.T., M.Eng.", "Contoh Tiga"],
        }])
        self.assertEqual(stored[pid]["status"], "publish")
        self.assertEqual(stored[pid]["title"], f"{TAG} lengkap id")

    def test_chair_and_members_are_optional_and_can_be_cleared(self):
        empty, _ = editor.create(**names("empty"))
        full, _ = editor.create(chair="Contoh Ketua", members="A\r\nB", **names("content"))
        listed, _ = read(empty)
        self.assertEqual((listed[0]["chair"], listed[0]["members"]), ("", []))

        editor.update(full, chair="", members="", name_de=f"{TAG} geändert")
        listed, stored = read(full)
        self.assertEqual((listed[0]["chair"], listed[0]["members"]), ("", []))
        self.assertEqual(listed[0]["name"]["de"], f"{TAG} geändert")
        self.assertEqual(stored[full]["status"], "publish")

    def test_members_are_split_at_line_breaks_only(self):
        pid, _ = editor.create(
            members="\r\n  Satu, S.Ag.  \r\n\r\n\tDua; Tiga \r\n   \r\nEmpat / Lima\r\n", **names("lines")
        )
        listed, _ = read(pid)
        self.assertEqual(listed[0]["members"], ["Satu, S.Ag.", "Dua; Tiga", "Empat / Lima"])

    def test_quotes_and_backslashes_survive_repeated_saving(self):
        value = 'O\'Neil "Abu" \\ C:\\dir \\\\ & Söhne ’ محمد 🌙'
        pid, _ = editor.create(
            name_id=f"{TAG} {value}", name_de=f"{TAG} {value}", name_en=f"{TAG} {value}",
            chair=value, members=f"{value}\r\n{value}",
        )
        editor.update(pid)
        editor.update(pid)
        listed, stored = read(pid)
        self.assertEqual(listed[0]["name"], {code: f"{TAG} {value}" for code in LANGUAGES})
        self.assertEqual(listed[0]["chair"], value)
        self.assertEqual(listed[0]["members"], [value, value])
        self.assertEqual(stored[pid]["title"], f"{TAG} {value}")

    def test_html_and_script_are_removed_or_escaped(self):
        attack = '<script>alert(1)</script><img src=x onerror=alert(2)><b>tebal</b>'
        breakout = '" autofocus onfocus="alert(3)'
        pid, _ = editor.create(
            name_id=f"{TAG} {attack}", name_de=f"{TAG} </textarea>{attack}", name_en=f"{TAG} {breakout}",
            chair=breakout, members=f"</textarea>{attack}\r\n{breakout}",
        )
        listed, stored = read(pid)
        self.assertNotRegex(json.dumps([listed, stored[pid]]), r"<\s*/?\s*(script|img|b|textarea)\b")
        self.assertEqual(listed[0]["chair"], breakout)
        self.assertEqual(listed[0]["members"], ["tebal", breakout])
        rows = editor.list_page(f"{TAG} tebal")
        self.assertIn(f'<tr id="post-{pid}"', rows)
        for page in (editor.edit_page(pid), rows):
            self.assertNotIn("alert(1)</script>", page)
            self.assertNotIn("onerror=alert(2)", page)
            self.assertNotIn('" autofocus onfocus="alert(3)', page)

    def test_very_long_input_is_kept(self):
        long_name = f"{TAG} " + "long " * 600 + "end"
        members = [f"Anggota {number}, M.A." for number in range(400)]
        pid, _ = editor.create(
            name_id=long_name, name_de=long_name, name_en=long_name,
            chair="K" * 3000, members="\r\n".join(members),
        )
        listed, _ = read(pid)
        self.assertEqual(listed[0]["name"]["id"], long_name)
        self.assertEqual(listed[0]["chair"], "K" * 3000)
        self.assertEqual(listed[0]["members"], members)

    def test_wrong_field_types_do_not_break_the_save(self):
        fields = editor.new_form()
        pid = int(fields["post_ID"])
        fields = {key: value for key, value in fields.items() if not key.startswith("mude_department[")}
        fields.update({"mude_department[name]": "bukan array", "mude_department[chair][x]": "y",
                       "mude_department[members][0][1]": "z"})
        status, page = editor.submit(fields, "publish")
        self.assertEqual(status, 200)
        self.assertNotIn("Fatal error", page)
        listed, stored = read(pid)
        self.assertEqual(listed, [])
        self.assertEqual((stored[pid]["status"], stored[pid]["chair"], stored[pid]["members"]), ("draft", "", []))


class Order(unittest.TestCase):
    def test_order_number_then_age_decides_and_can_be_changed(self):
        first, _ = editor.create(menu_order="7002", **names("urut1"))
        second, _ = editor.create(menu_order="7001", **names("urut2"))
        third, _ = editor.create(menu_order="7002", **names("urut3"))
        ids = (first, second, third)
        listed, _ = read(*ids)
        self.assertEqual([entry["id"] for entry in listed], [second, first, third])

        def admin_order(extra=""):
            page = editor.list_page(f"{TAG} urut", extra)
            rows = [int(found) for found in re.findall(r'<tr id="post-(\d+)"', page)]
            return [pid for pid in rows if pid in ids]

        self.assertEqual(admin_order(), [second, first, third])
        self.assertEqual(admin_order("&orderby=menu_order&order=desc"), [third, first, second])
        self.assertGreater(int(editor.new_form()["menu_order"]), 7002)

        editor.update(third, menu_order="7000")
        listed, _ = read(*ids)
        self.assertEqual([entry["id"] for entry in listed], [third, second, first])


class Publishing(unittest.TestCase):
    def assert_held_back(self, pid):
        listed, stored = read(pid)
        self.assertEqual(stored[pid]["status"], "draft")
        self.assertEqual(listed, [])

    def test_each_missing_language_keeps_a_draft_with_a_notice(self):
        for code, language in LANGUAGES.items():
            for blank in ("", "   "):
                with self.subTest(language=code, blank=blank):
                    values = names(f"kurang-{code}")
                    values[f"name_{code}"] = blank
                    pid, page = editor.create(chair="Contoh", members="A", **values)
                    self.assertIn("<strong>Majelis ini belum terbit.</strong>", page)
                    self.assertIn(f"Nama belum diisi dalam bahasa: {language}.", page)
                    self.assertIn("Konsep majelis disimpan.", page)
                    self.assertNotIn("Majelis diterbitkan.", page)
                    self.assert_held_back(pid)

        _, stored = read(pid)
        self.assertEqual((stored[pid]["chair"], stored[pid]["members"]), ("Contoh", ["A"]), "input was lost")
        self.assertIn("Nama belum lengkap", editor.list_page(f"{TAG} kurang-en"))
        page = editor.update(pid, "publish", **names("sudah-lengkap"))
        self.assertIn("Majelis diterbitkan.", page)
        self.assertNotIn("belum terbit", page)
        self.assertEqual(read(pid)[1][pid]["status"], "publish")

    def test_removing_a_name_unpublishes(self):
        pid, _ = editor.create(**names("dicabut"))
        page = editor.update(pid, name_en="")
        self.assertIn("Nama belum diisi dalam bahasa: English.", page)
        self.assert_held_back(pid)

    def test_bulk_edit_publishes_only_complete_departments(self):
        complete, _ = editor.create("save", menu_order="7100", chair='A "B" \\ C', members="D, S.H.", **names("massal"))
        values = names("massal-kurang")
        values["name_de"] = ""
        incomplete, _ = editor.create("save", **values)
        _, before = read(complete)
        self.assertEqual(before[complete]["status"], "draft")

        self.assertEqual(editor.bulk_publish(complete, incomplete)[0], 200)
        listed, stored = read(complete, incomplete)
        self.assertEqual(stored[complete]["status"], "publish")
        self.assertEqual(stored[incomplete]["status"], "draft")
        self.assertEqual(listed, [{"id": complete, "name": text("massal"), "chair": 'A "B" \\ C', "members": ["D, S.H."]}])
        self.assertEqual(stored[complete]["order"], 7100)

    def test_quick_edit_publishes_only_complete_departments(self):
        complete, _ = editor.create("save", menu_order="7200", **names("quick"))
        values = names("quick-missing")
        values["name_id"] = ""
        incomplete, _ = editor.create("save", **values)
        for pid in (complete, incomplete):
            self.assertEqual(editor.quick_publish(pid)[0], 200)
        _, stored = read(complete, incomplete)
        self.assertEqual(stored[complete]["status"], "publish")
        self.assertEqual(stored[complete]["order"], 7200)
        self.assertEqual(stored[complete]["name"], text("quick"))
        self.assertEqual(stored[incomplete]["status"], "draft")
        rows = editor.list_page(f"{TAG} quick")
        self.assertIn(f'<tr id="post-{complete}"', rows)
        self.assertNotIn('class="button-link editinline"', rows)

    def test_trash_restore_delete_and_republish(self):
        complete, _ = editor.create(chair="Contoh", members="A", **names("trash"))
        values = names("trash-missing")
        values["name_en"] = ""
        incomplete, _ = editor.create("save", **values)
        for pid in (complete, incomplete):
            editor.request(editor.row_link(pid, "trash", f"{TAG} trash"))
        listed, stored = read(complete, incomplete)
        self.assertEqual(listed, [])
        self.assertEqual([stored[complete]["status"], stored[incomplete]["status"]], ["trash", "trash"])

        for pid in (complete, incomplete):
            editor.request(editor.row_link(pid, "untrash", f"{TAG} trash", "&post_status=trash"))
        _, stored = read(complete, incomplete)
        self.assertEqual([stored[complete]["status"], stored[incomplete]["status"]], ["draft", "draft"])

        editor.bulk_publish(complete, incomplete)
        listed, stored = read(complete, incomplete)
        self.assertEqual(listed, [{"id": complete, "name": text("trash"), "chair": "Contoh", "members": ["A"]}])
        self.assertEqual(stored[incomplete]["status"], "draft")

        editor.request(editor.row_link(complete, "trash", f"{TAG} trash"))
        editor.request(editor.row_link(complete, "delete", f"{TAG} trash", "&post_status=trash"))
        self.assertEqual(read(complete), ([], {complete: None}))

    def test_scheduling_an_incomplete_department_keeps_a_draft(self):
        next_year = str(int(editor.new_form()["aa"]) + 1)
        complete, _ = editor.create(aa=next_year, **names("scheduled"))
        values = names("scheduled-missing")
        values["name_de"] = ""
        incomplete, _ = editor.create(aa=next_year, **values)
        listed, stored = read(complete, incomplete)
        self.assertEqual(stored[complete]["status"], "future")
        self.assertEqual(stored[incomplete]["status"], "draft")
        self.assertEqual(listed, [])

    def test_writing_by_program_follows_the_same_rule(self):
        ids = php(
            """
            $ids = array();
            foreach ( $in as $name ) {
                $ids[] = wp_insert_post( wp_slash( array(
                    'post_type' => 'mude_department', 'post_status' => 'publish', 'menu_order' => 7300,
                    'meta_input' => array( 'mude_name' => $name, 'mude_members' => array( 'A \\\\ B, M.A.' ) ),
                ) ) );
            }
            return $ids;
            """,
            [text("programme"), {"id": f"{TAG} hanya id"}],
        )
        created.update(ids)
        listed, stored = read(*ids)
        self.assertEqual(listed, [{"id": ids[0], "name": text("programme"), "chair": "", "members": ["A \\ B, M.A."]}])
        self.assertEqual(stored[ids[0]]["title"], f"{TAG} programme id")
        self.assertEqual(stored[ids[1]]["status"], "draft")


class Access(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.pid, _ = editor.create(chair=CHAIR_TAG, members="A", **names("akses"))
        cls.before = read(cls.pid)

    def nonces(self, session, pid):
        """Nonces that are valid for the session, so that only the permission check can refuse."""
        return php(
            """
            $_COOKIE[ LOGGED_IN_COOKIE ] = $in['cookie'];
            $user = wp_validate_auth_cookie( $in['cookie'], 'logged_in' );
            wp_set_current_user( $user );
            $out = array();
            foreach ( array( 'update-post_' . $in['id'], 'mude_department_' . $in['id'], 'bulk-posts',
                             'inlineeditnonce', 'trash-post_' . $in['id'] ) as $action ) {
                $out[] = wp_create_nonce( $action );
            }
            return $out;
            """,
            {"cookie": session.logged_in_cookie(), "id": pid},
        )

    def attack(self, session, pid):
        update, mude, bulk, inline, trash = self.nonces(session, pid)
        return [
            session.request("/wp-admin/post.php", {
                "action": "editpost", "post_ID": pid, "post_type": "mude_department", "_wpnonce": update,
                "mude_department_nonce": mude, "mude_department[name][id]": f"{TAG} dibajak",
                "mude_department[name][de]": "x", "mude_department[name][en]": "x", "mude_department[chair]": "dibajak",
            }),
            session.bulk_publish(pid, nonce=bulk),
            session.quick_publish(pid, nonce=inline),
            session.request(f"/wp-admin/post.php?post={pid}&action=trash&_wpnonce={trash}"),
        ]

    def test_authors_and_contributors_cannot_manage(self):
        for role, session in (("author", author), ("contributor", contributor)):
            with self.subTest(role=role):
                for path in ("edit.php?post_type=mude_department", "post-new.php?post_type=mude_department",
                             f"post.php?post={self.pid}&action=edit"):
                    status, page = session.request("/wp-admin/" + path)
                    self.assertEqual(status, 403, path)
                    self.assertNotIn(CHAIR_TAG, page)
                self.assertNotIn("post_type=mude_department", session.request("/wp-admin/profile.php")[1])
                self.attack(session, self.pid)
                self.assertEqual(read(self.pid), self.before)

    def test_the_same_requests_work_for_an_editor(self):
        pid, _ = editor.create(**names("kontrol"))
        self.attack(editor, pid)
        _, stored = read(pid)
        self.assertEqual((stored[pid]["chair"], stored[pid]["status"]), ("dibajak", "trash"))

    def test_save_needs_both_nonces(self):
        other, _ = editor.create(**names("other"))
        good = Form(editor.edit_page(self.pid)).fields
        other_nonce = Form(editor.edit_page(other)).fields["mude_department_nonce"]
        changes = {"chair": "tanpa izin", "members": "x", "name_id": f"{TAG} tanpa izin"}
        for label, nonce in (("missing", None), ("wrong", "0000000000"), ("of another entry", other_nonce)):
            with self.subTest(nonce=label):
                data = dict(good)
                if nonce is None:
                    del data["mude_department_nonce"]
                else:
                    data["mude_department_nonce"] = nonce
                self.assertEqual(editor.submit(data, **changes)[0], 200)
                listed, _ = read(self.pid)
                self.assertEqual(listed, self.before[0])
        without_core = {key: value for key, value in good.items() if key != "_wpnonce"}
        self.assertEqual(editor.submit(without_core, **changes)[0], 403)
        self.assertEqual(read(self.pid)[0], self.before[0])

    def test_no_public_url_and_no_rest_route(self):
        visitor = Session()
        status, types = visitor.request("/?rest_route=/wp/v2/types")
        self.assertEqual(status, 200)
        self.assertNotIn("mude_department", types)
        for path in (f"/?p={self.pid}", f"/?post_type=mude_department&p={self.pid}", f"/?page_id={self.pid}",
                     f"/?p={self.pid}&preview=true", "/?rest_route=/wp/v2/mude_department",
                     f"/?rest_route=/wp/v2/mude_department/{self.pid}", f"/?rest_route=/wp/v2/posts/{self.pid}",
                     f"/?rest_route=/wp/v2/pages/{self.pid}", f"/mude_department/{self.pid}/"):
            status, page = visitor.request(path)
            self.assertEqual(status, 404, path)
            self.assertNotIn(CHAIR_TAG, page, path)
        for path, control in ((f"/?mude_department={self.pid}", "</html>"), (f"/?s={TAG}", "</html>"),
                              ("/?post_type=mude_department", "</html>"), ("/?feed=rss2&post_type=mude_department", "Halaman tidak ditemukan"),
                              ("/?rest_route=/", "routes"), ("/?sitemap=index", "<sitemapindex"),
                              (f"/?rest_route=/wp/v2/search&search={TAG}", "[]")):
            _, page = visitor.request(path)
            self.assertIn(control, page, path)
            self.assertNotIn(CHAIR_TAG, page, path)
            self.assertNotIn(f"{TAG} akses", page, path)
        for path in ("/?rest_route=/", "/?sitemap=index"):
            self.assertNotIn("departments", visitor.request(path)[1], path)
        status, page = visitor.request("/wp-admin/edit.php?post_type=mude_department")
        self.assertIn('name="log"', page)
        self.assertNotIn(CHAIR_TAG, page)


class Screens(unittest.TestCase):
    def test_admin_screens_are_in_indonesian(self):
        pid, _ = editor.create(members="A\r\nB\r\nC", menu_order="7400", **names("screen"))
        page = editor.list_page(f"{TAG} screen")
        headers = {
            found.group(1): html.unescape(re.sub(r"<[^>]+>|\s+", " ", found.group(2))).split()
            for found in re.finditer(r"<th scope=\"col\" id='(\w+)'[^>]*>(.*?)</th>", page, re.S)
        }
        self.assertEqual(headers["title"][0], "Nama")
        self.assertEqual(headers["chair"], ["Ketua"])
        self.assertEqual(headers["members"], ["Jumlah", "anggota"])
        self.assertEqual(headers["order"][:2], ["Urutan", "tampil"])
        row = re.search(rf'<tr id="post-{pid}".*?</tr>', page, re.S).group(0)
        for cell in (">Belum diisi<", ">3<", ">7400<"):
            self.assertIn(cell, row)
        form = editor.edit_page(pid)
        for label in ("Data majelis", "Nama majelis (Indonesia)", "Nama majelis (Deutsch)", "Nama majelis (English)",
                      "Ketua (boleh kosong)", "Anggota (boleh kosong)", "Urutan tampil", "Terbitkan"):
            self.assertIn(label, form)
        self.assertNotIn('id="edit-slug-box"', form)


if __name__ == "__main__":
    unittest.main()
