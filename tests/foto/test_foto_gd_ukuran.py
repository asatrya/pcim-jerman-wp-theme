"""TASK-012: image sizes on the GD path, from the independent test of the GD change.

    bin/mulai.sh
    python3 tests/foto/test_foto_gd_ukuran.py

Same settings and cleanup as test_foto.py. WP-CLI has no usable Imagick, so it takes the GD path.
"""

import base64
import struct
import unittest

import test_foto as dasar


def plain(kind, width, height):
    """A JPEG or WebP of one colour, made by Imagick in the web container."""
    return base64.b64decode(
        dasar.web(
            f"$i = new Imagick(); $i->newImage( {width}, {height}, 'red' ); $i->setImageFormat( '{kind}' );"
            "echo base64_encode( $i->getImageBlob() );"
        )
    )


def turned(jpeg):
    """The same JPEG with EXIF orientation 6: to be shown turned by a quarter."""
    exif = b"Exif\0\0MM" + struct.pack(">HIHHHIHHI", 42, 8, 1, 0x0112, 3, 1, 6, 0, 0)
    return jpeg[:2] + b"\xff\xe1" + struct.pack(">H", len(exif) + 2) + exif + jpeg[2:]


def gd_size(data, mime):
    """Size of what the GD path stores, or "rejected"."""
    return dasar.wordpress(
        f"""
$path = '/tmp/{dasar.PREFIX}-gd';
file_put_contents( $path, base64_decode( '{base64.b64encode(data).decode()}' ) );
$mime = mude_core_foto_olah_gd( $path, '{mime}' );
clearstatcache();
$size = getimagesize( $path );
echo $mime ? $size[0] . 'x' . $size[1] : 'rejected';
unlink( $path );
"""
    )


class Sizes(dasar.Base):
    def test_one_pixel_over_in_every_format_and_shape(self):
        shapes = (((1401, 1401), "1400x1400"), ((1401, 1), "1400x1"), ((1, 1401), "1x1400"), ((1400, 1401), "1399x1400"))
        for (width, height), expected in shapes:
            for kind in ("jpeg", "png", "webp"):
                with self.subTest(kind=kind, size=(width, height)):
                    self.assertEqual(gd_size(plain(kind, width, height), "image/" + kind), expected)

    def test_turned_photo_one_pixel_over(self):
        self.assertEqual(gd_size(turned(plain("jpeg", 1401, 900)), "image/jpeg"), "899x1400")

    # Known gap, older than the change: each row of such a picture takes just over half a 2 MB allocator chunk,
    # so the rows take twice the estimated memory. Remove the decorator when it is closed.
    @unittest.expectedFailure
    def test_very_wide_picture_is_accepted_or_rejected_but_does_not_stop_php(self):
        alone = dasar.Php("cli", "wp", "eval")
        self.addCleanup(alone.close)
        name = self.name("png")
        # A process that stops leaves its copy of the upload behind.
        self.addCleanup(dasar.wordpress, f"@unlink( '/tmp/{name}' );")
        try:
            answer = dasar.sideload(alone, name, dasar.large_png(262200, 70, alpha=True))
        except RuntimeError:
            self.fail("PHP stopped without an answer")
        self.assertTrue(answer == "ok" or dasar.REJECTED in answer, answer)

    # Known gap: after a tall picture, pages that are free inside their chunks still count. A call of
    # gc_mem_caches() gives them back. One WP-CLI import of several files meets this; a web upload does not.
    @unittest.expectedFailure
    def test_second_file_of_one_process_gets_the_same_answer_as_alone(self):
        tall, photo = self.name("png"), self.name("jpg")
        for name, data in ((tall, dasar.large_png(1080, 12000)), (photo, dasar.large_jpeg(6320, 4736))):
            dasar.wordpress(f"file_put_contents( '/tmp/{name}-asal', base64_decode( '{base64.b64encode(data).decode()}' ) );")
            self.addCleanup(dasar.wordpress, f"@unlink( '/tmp/{name}-asal' );")

        def import_in(process, name):
            # From a file that is already there: data in the code itself would change what PHP holds.
            return process(
                f"""
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/image.php';
copy( '/tmp/{name}-asal', '/tmp/{name}' );
$file = array( 'name' => '{name}', 'tmp_name' => '/tmp/{name}' );
$id = media_handle_sideload( $file );
@unlink( '/tmp/{name}' );
echo is_wp_error( $id ) ? $id->get_error_message() : 'ok';
"""
            )

        alone, after = dasar.Php("cli", "wp", "eval"), dasar.Php("cli", "wp", "eval")
        self.addCleanup(alone.close)
        self.addCleanup(after.close)
        self.assertEqual(import_in(alone, photo), "ok")
        self.assertEqual(import_in(after, tall), "ok")
        self.assertEqual(import_in(after, photo), "ok")


if __name__ == "__main__":
    unittest.main()
