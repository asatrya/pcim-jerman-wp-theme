"""TASK-012: cases of the independent test that test_foto.py does not hold.

    bin/mulai.sh
    python3 tests/foto/test_foto_batas.py

Same settings and cleanup as test_foto.py. Every picture is made while the test runs.
"""

import base64
import struct
import subprocess
import unittest
import zlib

import test_foto as dasar

MARKER = dasar.MARKER


def webp(width, height):
    """A WebP of one colour, made by Imagick in the web container."""
    return base64.b64decode(
        dasar.web(
            f"$i = new Imagick(); $i->newImage( {width}, {height}, 'red' ); $i->setImageFormat( 'webp' );"
            "echo base64_encode( $i->getImageBlob() );"
        )
    )


def segment(marker, body):
    return bytes([0xFF, marker]) + struct.pack(">H", len(body) + 2) + body


def jpeg_with_metadata():
    photo = dasar.large_jpeg(1600, 1200)
    extra = (
        segment(0xE1, b"http://ns.adobe.com/xap/1.0/\0<x>" + MARKER + b"</x>")
        + segment(0xED, b"Photoshop 3.0\x008BIM\x04\x04\0\0\0\0\0\x0f\x1c\x02\x78\0\x0a" + MARKER + b"\0")
        + segment(0xFE, MARKER)
    )
    # Motion photos of phones keep a video after the end of the picture.
    return photo[:2] + extra + photo[2:] + b"ftypmp4" + MARKER


def png_with_metadata():
    photo = dasar.large_png(1600, 1200)

    def chunk(kind, body):
        return struct.pack(">I", len(body)) + kind + body + struct.pack(">I", zlib.crc32(kind + body))

    extra = (
        chunk(b"tEXt", b"Comment\0" + MARKER)
        + chunk(b"zTXt", b"c\0\0" + zlib.compress(MARKER))
        + chunk(b"iTXt", b"XML:com.adobe.xmp\0\0\0\0\0<x>" + MARKER + b"</x>")
    )
    start = photo.index(b"IDAT") - 4
    return photo[:start] + extra + photo[start:] + MARKER


# One PHP process that answers several requests keeps freed memory between them, as a web server worker does.
ROUTER = r"""<?php
if ( '/ping' === $_SERVER['REQUEST_URI'] ) {
	exit( 'ping' );
}
if ( '/busy' === $_SERVER['REQUEST_URI'] ) {
	// What a large request leaves behind: 100 MB in blocks below 2 MB.
	ini_set( 'memory_limit', '256M' );
	for ( $blocks = array(); count( $blocks ) < 100; ) {
		$blocks[] = str_repeat( 'x', 1048576 );
	}
	exit( 'busy' );
}
require '/var/www/html/wp-load.php';
wp_raise_memory_limit( 'image' );
$held = memory_get_usage( true ) >> 20;
copy( __DIR__ . '/photo.jpg', __DIR__ . '/work.jpg' );
echo $held, ' ', mude_core_foto_olah_gd( __DIR__ . '/work.jpg', 'image/jpeg' ) ?? 'rejected';
"""

SERVE = """
dir=$(mktemp -d)
IFS= read -r photo
printf %s "$photo" | base64 -d > $dir/photo.jpg
cat > $dir/router.php
php -S 127.0.0.1:8765 $dir/router.php > /dev/null 2>&1 &
server=$!
trap 'kill $server; rm -rf $dir' EXIT
until curl -s -o /dev/null http://127.0.0.1:8765/ping; do sleep 0.2; done
for request in {requests}; do curl -s http://127.0.0.1:8765/$request; echo; done
"""


def one_worker(photo, requests):
    """Sends the requests one after another to one PHP process and returns the answers."""
    script = SERVE.format(requests=" ".join(requests))
    command = ["docker", "compose", "-f", str(dasar.ROOT / "compose.yaml"), "exec", "-T", "web", "sh", "-c", script]
    sent = base64.b64encode(photo).decode() + "\n" + ROUTER
    return subprocess.run(command, input=sent, stdout=subprocess.PIPE, text=True, timeout=300, check=True).stdout.split("\n")


def gd_jpeg(width, height):
    """A JPEG of any size with the four quarters, made by GD in the web container."""
    png = base64.b64encode(dasar.large_png(width, height)).decode()
    return base64.b64decode(
        dasar.web(f"ob_start(); imagejpeg( imagecreatefromstring( base64_decode( '{png}' ) ), null, 90 ); echo base64_encode( ob_get_clean() );")
    )


class Limits(dasar.Base):
    def test_webp_just_over_the_limit_is_rejected_and_just_under_is_accepted(self):
        for label, data, accepted in (("49.9 MP", webp(8160, 6120), True), ("50.4 MP", webp(8200, 6150), False)):
            with self.subTest(label):
                name = self.name("webp")
                result, answer = self.editor.media_window(name, data)
                files = dasar.stored(name[:-5])
                if accepted:
                    self.assertIsNotNone(result, answer[:300])
                    self.assertEqual(dasar.analyse(files[name])[1], (1400, 1050))
                else:
                    self.assertIsNone(result, answer[:300])
                    self.assertIn(dasar.REJECTED, answer)
                    self.assertEqual(files, {})

    def test_text_metadata_and_appended_data_are_removed(self):
        for extension, data in (("jpg", jpeg_with_metadata()), ("png", png_with_metadata())):
            with self.subTest(extension):
                self.assertIn("invented metadata text", dasar.analyse(data)[2])
                name = self.name(extension)
                result, answer = self.editor.media_window(name, data)
                self.assertIsNotNone(result, answer[:300])
                self.assert_clean(dasar.stored(name[:-4]))

    def test_gd_gives_the_same_answer_after_the_worker_did_large_work(self):
        answers = one_worker(dasar.large_jpeg(6320, 4736), ["photo", "busy", "busy", "busy", "photo"])
        first, last = answers[0].split(), answers[4].split()
        # Without held memory at the start of the last request this test would show nothing.
        self.assertGreater(int(last[0]), 100, answers)
        self.assertEqual((first[1], last[1]), ("image/jpeg", "image/jpeg"), answers)

    def test_gd_rejects_a_tall_narrow_picture_it_has_no_memory_for(self):
        # Rows of 1080 pixels take twice their size in PHP memory.
        alone = dasar.Php("cli", "wp", "eval")
        self.addCleanup(alone.close)
        name = self.name("jpg")
        self.assertIn(dasar.REJECTED, dasar.sideload(alone, name, dasar.large_jpeg(1080, 27000)))
        self.assertEqual(dasar.stored(name[:-4]), {})

    def test_gd_accepts_a_photo_one_pixel_over_the_longest_side(self):
        cases = (
            ("png", dasar.large_png(1401, 1051), (1400, 1050)),
            ("jpg", gd_jpeg(1401, 900), (1400, 899)),
            ("png", dasar.large_png(900, 1401), (899, 1400)),
        )
        for extension, data, size in cases:
            with self.subTest(extension=extension, size=size):
                name = self.name(extension)
                self.assertEqual(dasar.sideload(dasar.wordpress, name, data), "ok")
                files = dasar.stored(name[:-4])
                self.assert_clean(files)
                self.assertEqual(dasar.analyse(files[name])[1], size)

if __name__ == "__main__":
    unittest.main()
