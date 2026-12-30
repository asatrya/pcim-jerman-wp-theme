"""TASK-012: gallery photos and the cleaning of uploaded images, tested against a running site.

    bin/start.sh
    python3 tests/photo/test_photo.py

Another instance: COMPOSE_PROJECT_NAME=mude-second MUDE_URL=http://localhost:8089 python3 ...
The passwords come from the environment or .env. Everything the test uploads or creates carries
a random prefix or is remembered by ID, and is removed afterwards, as is the Author account.

The fixtures hold only invented metadata. Each text in it contains RAHASIAGPS, and the position
is 12°34'56" N, 65°43'21" E. Upright, every picture has the quarters red, green, blue, yellow.
"""

import base64
import html
import http.cookiejar
import json
import os
import re
import secrets
import struct
import subprocess
import unittest
import urllib.error
import urllib.parse
import urllib.request
import uuid
import xmlrpc.client
import zlib
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
FIXTURES = Path(__file__).resolve().parent / "fixtures"
URL = os.environ.get("MUDE_URL", "http://localhost:8088").rstrip("/")
PREFIX = "testphoto" + secrets.token_hex(3)
MARKER = b"RAHASIAGPS"
REJECTED = "Gambar ini tidak bisa diproses"
FORM = {"Content-Type": "application/x-www-form-urlencoded"}

# Parts of a file that hold the picture and its colours. Anything else is metadata.
JPEG_ALLOWED = {"APP0:JFIF", "APP2:ICC_PROFILE", "APP14:Adobe"}
PNG_ALLOWED = {"IHDR", "PLTE", "tRNS", "cHRM", "gAMA", "sRGB", "iCCP", "IDAT", "IEND", "pHYs"}
WEBP_ALLOWED = {"VP8 ", "VP8L", "VP8X", "ALPH", "ICCP"}


def fixture(name):
    return (FIXTURES / name).read_bytes()


def password(name):
    if os.environ.get(name):
        return os.environ[name]
    lines = (ROOT / ".env").read_text().splitlines()
    return [line.split("=", 1)[1] for line in lines if line.startswith(name + "=")][-1]


# Large pictures are made here when a test needs them, so that none is kept in the repository.
# Their quarters are one colour each, named from top left to bottom right.
RGB = {"R": (220, 30, 30), "G": (30, 170, 60), "B": (30, 60, 200), "Y": (230, 200, 30)}
STORED_TURNED = "GYRB"  # upright after EXIF orientation 6


def large_jpeg(width, height, colours="RGBY", orientation=None, progressive=False):
    """A JPEG of 8 by 8 blocks of one colour. Each row of blocks can be decoded on its own."""
    across, down = width // 8, height // 8

    def segment(marker, body):
        return bytes([0xFF, marker]) + struct.pack(">H", len(body) + 2) + body

    def levels(letter):
        red, green, blue = RGB[letter]
        return [
            round(value) - 128
            for value in (
                0.299 * red + 0.587 * green + 0.114 * blue,
                128 - 0.168736 * red - 0.331264 * green + 0.5 * blue,
                128 + 0.5 * red - 0.418688 * green - 0.081312 * blue,
            )
        ]

    # The usual Huffman table of the first value of a block: its code for each number of bits.
    codes = ("00", "010", "011", "100", "101", "110", "1110", "11110", "111110")
    # A sequential file says for each block that no detail follows. A progressive one may stop before that.
    end = "" if progressive else "0"

    def row(left, right):
        bits, last = [], [0, 0, 0]
        for block in range(across):
            for channel, value in enumerate(levels(left if block < across // 2 else right)):
                change, last[channel] = value - last[channel], value
                size = abs(change).bit_length()
                number = change if change > 0 else change + (1 << size) - 1
                bits.append(codes[size] + (format(number, f"0{size}b") if size else "") + end)
        bits = "".join(bits)
        bits += "1" * (-len(bits) % 8)
        return int(bits, 2).to_bytes(len(bits) // 8, "big").replace(b"\xff", b"\xff\0")

    rows = [row(*colours[:2]), row(*colours[2:])]
    scan = bytearray()
    for number in range(down):
        if number:
            scan += bytes([0xFF, 0xD0 + (number - 1) % 8])
        scan += rows[number >= down // 2]

    exif = b""
    if orientation:
        exif = segment(0xE1, b"Exif\0\0MM" + struct.pack(">HIHHHIHHI", 42, 8, 1, 0x0112, 3, 1, orientation, 0, 0))
    return b"".join(
        (
            b"\xff\xd8",
            exif,
            segment(0xDB, bytes([0]) + bytes([8]) * 64),
            segment(0xC2 if progressive else 0xC0, struct.pack(">BHHB", 8, height, width, 3) + bytes([1, 0x11, 0, 2, 0x11, 0, 3, 0x11, 0])),
            segment(0xC4, bytes([0x00, 0, 1, 5, 1, 1, 1, 1, 1, 1, 0, 0, 0, 0, 0, 0, 0]) + bytes(range(12))),
            segment(0xC4, bytes([0x10, 1]) + bytes(15) + bytes([0])),
            segment(0xDD, struct.pack(">H", across)),
            segment(0xDA, bytes([3, 1, 0, 2, 0, 3, 0, 0, 0 if progressive else 63, 0])),
            bytes(scan),
            b"\xff\xd9",
        )
    )


def large_png(width, height, alpha=False):
    """A PNG of 8 bits for each colour."""

    def chunk(kind, body):
        return struct.pack(">I", len(body)) + kind + body + struct.pack(">I", zlib.crc32(kind + body))

    pixel = {letter: bytes(colour + ((255,) if alpha else ())) for letter, colour in RGB.items()}
    packer, packed = zlib.compressobj(1), []
    for half, rows in (("RG", height // 2), ("BY", height - height // 2)):
        line = b"\0" + pixel[half[0]] * (width // 2) + pixel[half[1]] * (width - width // 2)
        packed += [packer.compress(line) for _ in range(rows)]
    packed.append(packer.flush())
    header = struct.pack(">IIBBBBB", width, height, 8, 6 if alpha else 2, 0, 0, 0)
    return b"\x89PNG\r\n\x1a\n" + chunk(b"IHDR", header) + chunk(b"IDAT", b"".join(packed)) + chunk(b"IEND", b"")


# Starting `docker compose exec` for every step takes seconds, so each container keeps one PHP
# process that runs the code it is sent.
SERVER = r"""
while ( false !== ( $line = fgets( STDIN ) ) ) {
	if ( function_exists( 'wp_cache_flush' ) ) {
		wp_cache_flush();
	}
	ob_start();
	try {
		eval( base64_decode( trim( $line ) ) );
		$result = array( 'ok' => ob_get_clean() );
	} catch ( Throwable $e ) {
		ob_end_clean();
		$result = array( 'error' => $e->getMessage() );
	}
	echo '@@', base64_encode( json_encode( $result ) ), "\n";
	flush();
}
"""


class Php:
    def __init__(self, *command):
        self.command, self.process = command, None

    def __call__(self, code):
        """Runs PHP in the container and returns what the code prints."""
        if not self.process:
            self.process = subprocess.Popen(
                ["docker", "compose", "-f", str(ROOT / "compose.yaml"), "exec", "-T", *self.command, SERVER],
                stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True,
            )
        self.process.stdin.write(base64.b64encode(code.encode()).decode() + "\n")
        self.process.stdin.flush()
        for line in self.process.stdout:
            if line.startswith("@@"):
                result = json.loads(base64.b64decode(line[2:]))
                if "error" in result:
                    raise RuntimeError(result["error"])
                return result["ok"]
        raise RuntimeError("the PHP process stopped")

    def close(self):
        if self.process:
            self.process.stdin.close()
            self.process.wait(timeout=60)
            self.process.stdout.close()
            self.process = None


web = Php("web", "php", "-r")
# The whole of WordPress, through WP-CLI. Its image processing uses GD.
wordpress = Php("cli", "wp", "eval")


def jpeg_parts(data):
    parts, size, position = [], None, 2
    while position + 4 <= len(data):
        marker = data[position + 1]
        if marker == 0xD9:
            break
        length = struct.unpack(">H", data[position + 2 : position + 4])[0]
        body = data[position + 4 : position + 2 + length]
        name = body.split(b"\0")[0][:16].decode("latin1")
        if 0xE0 <= marker <= 0xEF:
            parts.append(f"APP{marker - 0xE0}:{name}")
        elif marker == 0xFE:
            # GD signs its JPEG files with its own name. Nothing of the upload is in it.
            if not body.startswith(b"CREATOR: gd-jpeg"):
                parts.append("COM")
        if marker in (0xC0, 0xC1, 0xC2):
            height, width = struct.unpack(">HH", body[1:5])
            size = (width, height)
        position += 2 + length
        if marker == 0xDA:
            end = re.compile(rb"\xff[^\x00\xd0-\xd7\xff]").search(data, position)
            position = end.start() if end else len(data)
    if data[position:] != b"\xff\xd9":
        parts.append("data after the end")
    return size, parts, JPEG_ALLOWED


def png_parts(data):
    parts, size, position = [], None, 8
    while position + 12 <= len(data):
        length, kind = struct.unpack(">I4s", data[position : position + 8])
        parts.append(kind.decode("latin1"))
        if kind == b"IHDR":
            size = struct.unpack(">II", data[position + 8 : position + 16])
        position += 12 + length
        if kind == b"IEND":
            break
    if position != len(data):
        parts.append("data after the end")
    return size, parts, PNG_ALLOWED


def webp_parts(data):
    parts, size, position = [], None, 12
    end = 8 + struct.unpack("<I", data[4:8])[0]
    while position + 8 <= min(end, len(data)):
        kind, length = struct.unpack("<4sI", data[position : position + 8])
        body = data[position + 8 : position + 8 + length]
        parts.append(kind.decode("latin1"))
        if kind == b"VP8X":
            size = (int.from_bytes(body[4:7], "little") + 1, int.from_bytes(body[7:10], "little") + 1)
        elif kind == b"VP8 " and not size:
            size = tuple(value & 0x3FFF for value in struct.unpack("<HH", body[6:10]))
        elif kind == b"VP8L" and not size:
            bits = int.from_bytes(body[1:5], "little")
            size = ((bits & 0x3FFF) + 1, ((bits >> 14) & 0x3FFF) + 1)
        position += 8 + length + (length & 1)
    if end != len(data):
        parts.append("data after the end")
    return size, parts, WEBP_ALLOWED


def analyse(data):
    """Returns (format, (width, height), list of everything that is metadata)."""
    if data[:2] == b"\xff\xd8":
        kind, (size, parts, allowed) = "jpeg", jpeg_parts(data)
    elif data[:8] == b"\x89PNG\r\n\x1a\n":
        kind, (size, parts, allowed) = "png", png_parts(data)
    elif data[:4] == b"RIFF" and data[8:12] == b"WEBP":
        kind, (size, parts, allowed) = "webp", webp_parts(data)
    else:
        return "other", None, ["not a JPEG, PNG or WebP file"]
    found = [part for part in parts if part not in allowed]
    if MARKER in data:
        found.append("invented metadata text")
    return kind, size, found


# R, G, B, Y for the quarters from top left to bottom right of each picture. GD ignores any EXIF
# orientation, so this is what the stored pixels are.
QUARTERS = r"""
$colours = array( 'R' => array( 220, 30, 30 ), 'G' => array( 30, 170, 60 ), 'B' => array( 30, 60, 200 ), 'Y' => array( 230, 200, 30 ) );
foreach ( json_decode( '%s' ) as $data ) {
	$picture = imagecreatefromstring( base64_decode( $data ) );
	foreach ( array( array( 1, 1 ), array( 3, 1 ), array( 1, 3 ), array( 3, 3 ) ) as $at ) {
		$pixel = imagecolorsforindex( $picture, imagecolorat( $picture, (int) ( imagesx( $picture ) * $at[0] / 4 ), (int) ( imagesy( $picture ) * $at[1] / 4 ) ) );
		$far = array();
		foreach ( $colours as $letter => $c ) {
			$far[ $letter ] = abs( $c[0] - $pixel['red'] ) + abs( $c[1] - $pixel['green'] ) + abs( $c[2] - $pixel['blue'] );
		}
		asort( $far );
		echo array_key_first( $far );
	}
	echo ' ';
}
"""


def quarters(*pictures):
    return web(QUARTERS % json.dumps([base64.b64encode(data).decode() for data in pictures])).split()


def stored(stem):
    """Contents of every file in the uploads folder that belongs to one upload, by file name."""
    paths = web(
        f"""foreach ( glob( '/var/www/html/wp-content/uploads/*/*/{stem}[.-]*' ) as $path ) {{
            echo str_replace( '/var/www/html', '', $path ), "\\n"; }}"""
    ).split()
    files = {}
    for path in paths:
        with urllib.request.urlopen(URL + urllib.parse.quote(path), timeout=60) as response:
            files[path.rsplit("/", 1)[1]] = response.read()
    return files


def sideload(php, name, data):
    """Adds a file as a plugin or WP-CLI would. Returns "ok" or the error message."""
    return php(
        f"""
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/image.php';
file_put_contents( '/tmp/{name}', base64_decode( '{base64.b64encode(data).decode()}' ) );
$file = array( 'name' => '{name}', 'tmp_name' => '/tmp/{name}' );
$id = media_handle_sideload( $file );
if ( is_file( '/tmp/{name}' ) ) {{ unlink( '/tmp/{name}' ); }}
echo is_wp_error( $id ) ? $id->get_error_message() : 'ok';
"""
    )


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None


class Browser:
    def __init__(self, user, secret):
        self.user, self.secret = user, secret
        jar = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar), NoRedirect)
        login = urllib.parse.urlencode({"log": user, "pwd": secret, "testcookie": 1}).encode()
        self.request("/wp-login.php", login, {"Cookie": "wordpress_test_cookie=1", **FORM})
        assert any(cookie.name.startswith("wordpress_logged_in") for cookie in jar), "login failed: " + user
        self.rest = self.request("/wp-admin/admin-ajax.php?action=rest-nonce")[1]
        page = self.request("/wp-admin/media-new.php")[1]
        self.nonce = re.search(r'name="_wpnonce" value="([0-9a-f]+)"', page)[1]

    def request(self, path, data=None, headers=None):
        request = urllib.request.Request(URL + path, data=data, headers=headers or {})
        try:
            with self.opener.open(request, timeout=180) as response:
                return response.status, response.read().decode("utf-8", "replace")
        except urllib.error.HTTPError as error:
            return error.code, error.read().decode("utf-8", "replace")

    def post(self, path, fields):
        return self.request(path, urllib.parse.urlencode(fields).encode(), FORM)

    def multipart(self, path, fields, field, name, data, headers=None):
        boundary = uuid.uuid4().hex
        body = b"".join(
            f'--{boundary}\r\nContent-Disposition: form-data; name="{key}"\r\n\r\n{value}\r\n'.encode()
            for key, value in fields.items()
        )
        body += (
            f'--{boundary}\r\nContent-Disposition: form-data; name="{field}"; filename="{name}"\r\n'
            "Content-Type: application/octet-stream\r\n\r\n"
        ).encode() + data + f"\r\n--{boundary}--\r\n".encode()
        return self.request(path, body, {"Content-Type": "multipart/form-data; boundary=" + boundary, **(headers or {})})

    # The four ways a signed-in person can send a file. Each returns (attachment ID or None, answer).

    def media_window(self, name, data):
        """The upload of the media window and of the media library."""
        fields = {"name": name, "action": "upload-attachment", "_wpnonce": self.nonce}
        answer = self.multipart("/wp-admin/async-upload.php", fields, "async-upload", name, data)[1]
        result = json.loads(answer)
        return (result["data"]["id"], answer) if result["success"] else (None, result["data"]["message"])

    def browser_uploader(self, name, data):
        fields = {"html-upload": "Upload", "_wpnonce": self.nonce, "post_id": 0}
        status, answer = self.multipart("/wp-admin/media-new.php", fields, "async-upload", name, data)
        return (True if status == 302 else None), html.unescape(answer)

    def rest_form(self, name, data, sizes=False):
        """The upload of the block editor."""
        fields = {} if sizes else {"generate_sub_sizes": "false"}
        status, answer = self.multipart("/wp-json/wp/v2/media", fields, "file", name, data, {"X-WP-Nonce": self.rest})
        result = json.loads(answer)
        return (result["id"], answer) if status == 201 else (None, result["message"])

    def rest_body(self, name, data):
        headers = {"X-WP-Nonce": self.rest, "Content-Type": "image/jpeg", "Content-Disposition": f'attachment; filename="{name}"'}
        status, answer = self.request("/wp-json/wp/v2/media?generate_sub_sizes=false", data, headers)
        result = json.loads(answer)
        return (result["id"], answer) if status == 201 else (None, result["message"])


class Base(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.editor = Browser("editor", password("MUDE_EDITOR_PASSWORD"))
        cls.author_name, cls.author_secret = PREFIX + "author", secrets.token_urlsafe(18)
        wordpress(
            f"wp_insert_user( array( 'user_login' => '{cls.author_name}', 'user_pass' => '{cls.author_secret}', "
            f"'user_email' => '{cls.author_name}@example.test', 'role' => 'author' ) );"
        )
        cls.author = Browser(cls.author_name, cls.author_secret)

    @classmethod
    def tearDownClass(cls):
        wordpress(
            rf"""
require_once ABSPATH . 'wp-admin/includes/user.php';
global $wpdb;
$ids = $wpdb->get_col( "SELECT post_id FROM $wpdb->postmeta WHERE meta_key = '_wp_attached_file' AND meta_value LIKE '%/{PREFIX}%'" );
foreach ( $ids as $id ) {{ wp_delete_attachment( $id, true ); }}
foreach ( glob( wp_get_upload_dir()['basedir'] . '/*/*/{PREFIX}*' ) as $path ) {{ unlink( $path ); }}
$author = get_user_by( 'login', '{PREFIX}author' );
if ( $author ) {{ wp_delete_user( $author->ID ); }}
"""
        )

    def name(self, extension):
        return f"{PREFIX}-{uuid.uuid4().hex[:8]}.{extension}"

    def assert_clean(self, files, size=None):
        """Every file is free of metadata and upright, and the largest one has the given size."""
        self.assertTrue(files, "no file was stored")
        for name, data in files.items():
            kind, measured, found = analyse(data)
            self.assertEqual(found, [], name)
            self.assertLessEqual(max(measured), 1400, name)
        # The thumbnail is a centre crop, so its quarters are the same.
        for name, seen in zip(files, quarters(*files.values())):
            self.assertEqual(seen, "RGBY", f"{name} is not upright")
        if size:
            main = min(files, key=len)
            self.assertEqual(analyse(files[main])[1], size, main)


class Cleaning(Base):
    def test_checker_reports_the_metadata_of_every_fixture(self):
        for name in ("large-o6.jpg", "small-o6.jpg", "small-o6.png", "small-o6.webp", "mpf-o6.jpg", "text.png"):
            with self.subTest(name):
                self.assertIn("invented metadata text", analyse(fixture(name))[2])
        self.assertIn("APP1:Exif", analyse(fixture("small-o6.jpg"))[2])
        self.assertIn("eXIf", analyse(fixture("small-o6.png"))[2])
        self.assertIn("EXIF", analyse(fixture("small-o6.webp"))[2])
        self.assertEqual(quarters(fixture("small-o6.jpg")), ["GYRB"], "the fixture is not stored turned")

    def test_large_photo_in_the_media_window_is_resized_in_every_size(self):
        name = self.name("jpg")
        attachment, answer = self.editor.media_window(name, fixture("large-o6.jpg"))
        self.assertIsNotNone(attachment, answer)
        files = stored(name[:-4])
        self.assert_clean(files)
        self.assertEqual(analyse(files[name])[1], (1400, 875))
        self.assertGreaterEqual(len(files), 4, sorted(files))

    def test_every_route_of_editor_and_author(self):
        for who in ("editor", "author"):
            for route in ("media_window", "browser_uploader", "rest_form", "rest_body"):
                with self.subTest(who=who, route=route):
                    name = self.name("jpg")
                    result, answer = getattr(getattr(self, who), route)(name, fixture("small-o6.jpg"))
                    self.assertIsNotNone(result, answer[:300])
                    files = stored(name[:-4])
                    self.assert_clean(files)
                    # Never enlarged.
                    self.assertEqual(analyse(files[name])[1], (300, 200))

    def test_other_formats(self):
        cases = (
            ("small-o6.png", "png", "png", "png"),
            ("text.png", "png", "png", "png"),
            ("small-o6.webp", "webp", "webp", "webp"),
            # Phones add a second picture to their JPEG files.
            ("mpf-o6.jpg", "jpg", "jpg", "jpeg"),
            ("small-o6.heic", "heic", "jpg", "jpeg"),
            # The content decides, not the name.
            ("small-o6.jpg", "png", "jpg", "jpeg"),
        )
        for source, sent_as, kept_as, kind in cases:
            with self.subTest(source=source, sent_as=sent_as):
                name = self.name(sent_as)
                attachment, answer = self.editor.media_window(name, fixture(source))
                self.assertIsNotNone(attachment, answer)
                stem = name.rsplit(".", 1)[0]
                files = stored(stem)
                self.assert_clean(files)
                self.assertEqual(analyse(files[f"{stem}.{kept_as}"])[:2], (kind, (300, 200)))

    def test_unprocessable_images_are_rejected_in_indonesian_and_not_stored(self):
        for source, extension in (("image.gif", "gif"), ("broken.jpg", "jpg")):
            for route in ("media_window", "browser_uploader", "rest_form"):
                with self.subTest(source=source, route=route):
                    name = self.name(extension)
                    result, answer = getattr(self.editor, route)(name, fixture(source))
                    self.assertIsNone(result, answer[:300])
                    self.assertIn(REJECTED, answer)
                    self.assertEqual(stored(name.rsplit(".", 1)[0]), {})

    def test_xml_rpc_and_upload_bits_do_not_store_images(self):
        server = xmlrpc.client.ServerProxy(URL + "/xmlrpc.php")
        for method in (server.wp.uploadFile, server.metaWeblog.newMediaObject):
            with self.subTest(method=method):
                name = self.name("jpg")
                file = {"name": name, "type": "image/jpeg", "bits": xmlrpc.client.Binary(fixture("small-o6.jpg"))}
                with self.assertRaisesRegex(xmlrpc.client.Fault, "Unggah gambar lewat menu Media"):
                    method(1, "editor", password("MUDE_EDITOR_PASSWORD"), file)
                self.assertEqual(stored(name[:-4]), {})
        name = self.name("jpg")
        answer = wordpress(f"$r = wp_upload_bits( '{name}', null, 'x' ); echo $r['error'];")
        self.assertIn("Unggah gambar lewat menu Media", answer)

    def test_sideload_with_gd(self):
        for source in ("small-o6.jpg", "small-o6.png", "small-o6.webp"):
            with self.subTest(source):
                extension = source.rsplit(".", 1)[1]
                name = self.name(extension)
                self.assertEqual(sideload(wordpress, name, fixture(source)), "ok")
                files = stored(name.rsplit(".", 1)[0])
                self.assert_clean(files)
                self.assertEqual(analyse(files[name])[1], (300, 200))

    def test_editing_and_restoring_in_the_image_editor_stays_clean(self):
        name = self.name("jpg")
        attachment, answer = self.editor.media_window(name, fixture("small-o6.jpg"))
        self.assertIsNotNone(attachment, answer)
        for action in ({"do": "save", "history": '[{"r":180}]', "target": "all"}, {"do": "restore"}):
            page = self.editor.request(f"/wp-admin/post.php?post={attachment}&action=edit")[1]
            nonce = re.search(rf'imageEdit\.open\(\s*{attachment},\s*"([0-9a-f]+)"', page)[1]
            fields = {"action": "image-editor", "_ajax_nonce": nonce, "postid": attachment, **action}
            answer = self.editor.post("/wp-admin/admin-ajax.php", fields)[1]
            self.assertIn('"success":true', answer)
        files = stored(name[:-4])
        self.assertGreater(len(files), 2, "editing made no new file")
        for file, data in files.items():
            self.assertEqual(analyse(data)[2], [], file)
        self.assertEqual(quarters(files[name]), ["RGBY"])


class LargeImages(Base):
    """Sizes at which processing can run out of time or memory, which ends the request without a message."""

    def upload(self, data, extension, route="media_window"):
        name = self.name(extension)
        result, answer = getattr(self.editor, route)(name, data)
        return name, result, answer

    def assert_accepted(self, data, extension, size, route="media_window"):
        name, result, answer = self.upload(data, extension, route)
        self.assertIsNotNone(result, answer[:300])
        files = stored(name.rsplit(".", 1)[0])
        self.assert_clean(files)
        self.assertEqual(analyse(files[name])[1], size)

    def test_200_megapixel_phone_photo_is_accepted_and_turned(self):
        photo = large_jpeg(16320, 12240, STORED_TURNED, orientation=6)
        for route in ("media_window", "rest_form"):
            with self.subTest(route):
                self.assert_accepted(photo, "jpg", (1050, 1400), route)
        self.assertEqual(web("echo count( glob( '/tmp/magick-*' ) );"), "0", "temporary files are left behind")

    def test_large_images_within_the_limits_are_accepted(self):
        cases = (
            ("48 MP JPEG", large_jpeg(8000, 6000), "jpg", (1400, 1050)),
            ("108 MP JPEG", large_jpeg(12000, 9000), "jpg", (1400, 1050)),
            ("108 MP progressive JPEG", large_jpeg(12000, 9000, progressive=True), "jpg", (1400, 1050)),
            ("30 MP PNG with transparency", large_png(6000, 5000, alpha=True), "png", (1400, 1167)),
        )
        for label, data, extension, size in cases:
            with self.subTest(label):
                self.assert_accepted(data, extension, size)

    def test_images_beyond_the_limits_are_rejected_in_indonesian_and_not_stored(self):
        cases = (
            ("220.2 MP JPEG", large_jpeg(16384, 13440), "jpg"),
            ("113 MP progressive JPEG", large_jpeg(12288, 9216, progressive=True), "jpg"),
            ("30.7 MP PNG", large_png(6400, 4800), "png"),
        )
        for label, data, extension in cases:
            with self.subTest(label):
                name, result, answer = self.upload(data, extension)
                self.assertIsNone(result, answer[:300])
                self.assertIn(REJECTED, answer)
                self.assertEqual(stored(name.rsplit(".", 1)[0]), {})

    def test_gd_rejects_a_png_it_has_no_memory_for(self):
        # A process of its own: running out of memory would end the one the other tests share.
        alone = Php("cli", "wp", "eval")
        self.addCleanup(alone.close)
        name = self.name("png")
        self.assertIn(REJECTED, sideload(alone, name, large_png(6320, 4740)))
        self.assertEqual(stored(name[:-4]), {})

    def test_gd_accepts_large_photos_it_can_hold(self):
        cases = (
            ("30 MP JPEG", large_jpeg(6320, 4736), "jpg", (1400, 1049)),
            ("12 MP PNG", large_png(4000, 3000), "png", (1400, 1050)),
        )
        for label, data, extension, size in cases:
            with self.subTest(label):
                alone = Php("cli", "wp", "eval")
                self.addCleanup(alone.close)
                name = self.name(extension)
                self.assertEqual(sideload(alone, name, data), "ok")
                files = stored(name.rsplit(".", 1)[0])
                self.assert_clean(files)
                self.assertEqual(analyse(files[name])[1], size)


class GalleryEntry(Base):
    CAPTION = {"id": "Test keterangan", "de": "Test Bildunterschrift", "en": "Test caption"}

    @classmethod
    def setUpClass(cls):
        super().setUpClass()
        cls.posts = []
        cls.image, answer = cls.editor.media_window(f"{PREFIX}-entry.jpg", fixture("small-o6.jpg"))
        assert cls.image, answer

    @classmethod
    def tearDownClass(cls):
        if cls.posts:
            wordpress("".join(f"wp_delete_post( {post}, true );" for post in cls.posts))
        super().tearDownClass()

    def publish(self, date="2001-05-06", image=None, **caption):
        """Fills in the screen "Tambah Foto" and presses "Terbitkan". Returns the post ID."""
        page = self.editor.request("/wp-admin/post-new.php?post_type=mude_photo")[1]

        def hidden(name):
            return re.search(rf"name=['\"]{name}['\"] value=['\"]([^'\"]*)['\"]", page)[1]

        post = int(re.search(r"name=['\"]post_ID['\"] value=['\"](\d+)", page)[1])
        self.posts.append(post)
        fields = {
            "post_ID": post, "post_type": "mude_photo", "action": "editpost", "original_post_status": "auto-draft",
            "_wpnonce": re.search(r'id="_wpnonce" name="_wpnonce" value="([0-9a-f]+)"', page)[1],
            "mude_photo_nonce": hidden("mude_photo_nonce"),
            "_thumbnail_id": self.image if image is None else image,
            "mude_photo[date]": date, "post_status": "publish", "publish": "Terbitkan",
        }
        for language, text in {**self.CAPTION, **caption}.items():
            fields[f"mude_photo[caption][{language}]"] = text
        self.assertEqual(self.editor.post("/wp-admin/post.php", fields)[0], 302)
        return post

    def status(self, post):
        return wordpress(f"echo get_post_status( {post} );")

    def test_complete_entry_is_published_and_listed_newest_first(self):
        older = self.publish(date="2001-05-06")
        newer = self.publish(date="2002-01-01")
        same_day = self.publish(date="2001-05-06")
        listed = json.loads(wordpress("echo wp_json_encode( mude_core_photos() );"))
        mine = [photo for photo in listed if photo["id"] in (older, newer, same_day)]
        self.assertEqual([photo["id"] for photo in mine], [newer, same_day, older])
        self.assertEqual(
            mine[0], {"id": newer, "image_id": self.image, "date": "2002-01-01", "caption": self.CAPTION}
        )

    def test_incomplete_entry_stays_a_draft_and_says_why(self):
        cases = (
            ({"image": -1}, "gambar"),
            ({"date": ""}, "tanggal yang benar"),
            ({"date": "2001-02-30"}, "tanggal yang benar"),
            ({"id": ""}, "keterangan (Indonesia)"),
            ({"de": "  "}, "keterangan (Deutsch)"),
            ({"en": ""}, "keterangan (English)"),
        )
        for change, missing in cases:
            with self.subTest(change):
                post = self.publish(**change)
                self.assertEqual(self.status(post), "draft")
                page = html.unescape(self.editor.request(f"/wp-admin/post.php?post={post}&action=edit")[1])
                self.assertIn(f"Foto ini belum terbit.</strong> Yang belum ada: {missing}.", page)

    def test_author_cannot_use_the_gallery(self):
        post = self.publish()
        for path in (
            "/wp-admin/post-new.php?post_type=mude_photo",
            "/wp-admin/edit.php?post_type=mude_photo",
            f"/wp-admin/post.php?post={post}&action=edit",
        ):
            with self.subTest(path):
                self.assertEqual(self.author.request(path)[0], 403)


def tearDownModule():
    web.close()
    wordpress.close()


if __name__ == "__main__":
    unittest.main()
