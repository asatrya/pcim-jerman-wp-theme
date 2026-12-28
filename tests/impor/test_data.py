"""Checks of the seed data of "Impor isi awal".

Run: python3 tests/impor/test_data.py
"""
import json
import subprocess
import sys
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
DATA = ROOT / "wp-content/plugins/mude-core/data/awal.json"


class SeedData(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.data = json.loads(DATA.read_text(encoding="utf-8"))

    def names(self, group):
        return [
            person["nama"].split(",")[0] for person in self.data["pengurus"]
            if group in [role["kelompok"] for role in person["jabatan"]]
        ]

    def test_data_is_generated_from_the_current_prototype(self):
        result = subprocess.run(
            [sys.executable, str(ROOT / "bin/data-awal.py"), "--cek"],
            stdout=subprocess.PIPE, stderr=subprocess.STDOUT, text=True, timeout=30,
        )
        self.assertEqual(result.returncode, 0, result.stdout)

    def test_one_order_gives_the_board_page_of_the_prototype(self):
        self.assertEqual(self.names("vorsitzender"), [
            "dr. Diyah Nahdiyati", "Dr. Abdurrahman Ali El Yumin",
            "Muhammad Taqiyuddin Ar Rofi", "Yosi Ayu Aulia",
        ])
        self.assertEqual(self.names("harian"), [
            "Alda Kartika Yuda", "Fachri Aidulsyah", "Irma Aulia Ramadhani Kasri",
            "Muhammad Taqiyuddin Ar Rofi", "Indar Surahmat", "Yosi Ayu Aulia",
        ])
        self.assertEqual(self.names("penasehat"), [
            "Prof. Dr. dr. med. H. Rasjid Soeparwata", "Dr. phil. Ridho Al-Hamdi", "Hamzah Fansuri",
            "Dr. Ervan Nurtawab", "Dr. Rahmat Adhi Wibowo", "Dr. med. Supriyatiningsih",
        ])
        self.assertEqual(len(self.data["pengurus"]), 14)

    def test_departments_term_and_no_legal_data(self):
        self.assertEqual(sorted(self.data), ["foto", "majelis", "masa_khidmat", "pengurus"])
        self.assertEqual(self.data["masa_khidmat"], "2025–2027")
        self.assertEqual(len(self.data["majelis"]), 6)
        self.assertEqual(self.data["majelis"][0]["nama"], {
            "id": "Pendidikan dan pengembangan iptek",
            "de": "Bildung, Wissenschaft und Technologie",
            "en": "Education, science and technology",
        })

    def test_photos_are_dated_and_in_ascending_file_name_order(self):
        photos = self.data["foto"]
        files = [photo["berkas"] for photo in photos]
        self.assertEqual(len(files), 34)
        self.assertEqual(files, sorted(p.name for p in (ROOT / "prototype/galeri").glob("*.webp")))
        self.assertEqual((files[0], photos[0]["tanggal"]), ("2022-06-08-01-pcim.webp", "2022-06-08"))
        self.assertEqual((files[-1], photos[-1]["tanggal"]), ("2026-11-14-04-austria.webp", "2026-11-14"))
        self.assertEqual(photos[-1]["keterangan"]["de"], "Amtseinführung der PRIM Österreich")


if __name__ == "__main__":
    unittest.main()
