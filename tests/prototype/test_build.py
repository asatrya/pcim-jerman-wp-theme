"""Checks of the HTML prototype build and its GitHub Pages workflow.

Run: python3 tests/prototype/test_build.py
"""
import os
import re
import shutil
import subprocess
import sys
import tempfile
import textwrap
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
WORKFLOW = ROOT / ".github/workflows/pages.yml"
BUILT = ("index.html", "german-english-translations.md")


def run_steps(workflow):
    """Return the shell text of each `run:` step, in order."""
    lines = workflow.splitlines()
    steps = []
    for i, line in enumerate(lines):
        match = re.match(r"( *)(?:- )?run: *(.*)$", line)
        if not match:
            continue
        indent, value = len(match[1]), match[2].strip()
        if value not in ("|", "|-", ">", ">-"):
            steps.append(value)
            continue
        block = []
        for following in lines[i + 1:]:
            if following.strip() and len(following) - len(following.lstrip()) <= indent:
                break
            block.append(following)
        steps.append(textwrap.dedent("\n".join(block)).strip())
    return steps


def files_below(folder):
    return {p.relative_to(folder).as_posix() for p in folder.rglob("*") if p.is_file()}


class PagesWorkflow(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.workflow = WORKFLOW.read_text(encoding="utf-8")
        cls.steps = run_steps(cls.workflow)
        temp = tempfile.TemporaryDirectory()
        cls.addClassCleanup(temp.cleanup)
        cls.copy = Path(temp.name) / "repo"
        shutil.copytree(
            ROOT / "prototype",
            cls.copy / "prototype",
            ignore=shutil.ignore_patterns("__pycache__", ".DS_Store"),
        )
        # Without the committed output, a build that writes elsewhere cannot pass.
        for name in BUILT:
            (cls.copy / "prototype" / name).unlink()
        # The runner has `python`; a developer machine may only have `python3`.
        shims = Path(temp.name) / "bin"
        shims.mkdir()
        (shims / "python").symlink_to(sys.executable)
        env = dict(os.environ, PATH=f"{shims}{os.pathsep}{os.environ['PATH']}")
        cls.results = []
        for step in cls.steps:
            result = subprocess.run(
                ["bash", "-e", "-c", step], cwd=cls.copy, env=env, capture_output=True, text=True
            )
            cls.results.append((step, result))
            if result.returncode:
                break
        cls.site = cls.copy / "_site"

    def test_every_run_step_succeeds(self):
        self.assertEqual(len(self.steps), 2, "expected a build step and a collect step")
        for step, result in self.results:
            self.assertEqual(result.returncode, 0, f"{step}\n{result.stderr}")

    def test_repository_paths_in_the_steps_exist(self):
        paths = re.findall(r"(?<![\w/.-])[\w.-]+/[\w./-]+", "\n".join(self.steps))
        paths = [p for p in paths if not p.startswith("_site")]
        self.assertIn("prototype/src/build.py", paths)
        for path in paths:
            self.assertTrue((ROOT / path).exists(), f"pages.yml names a missing path: {path}")

    def test_site_holds_the_page_and_every_photo(self):
        photos = {
            f"gallery/{p.name}"
            for p in (ROOT / "prototype/gallery").iterdir()
            if p.name != ".DS_Store"
        }
        self.assertTrue(photos)
        self.assertEqual(files_below(self.site), {"index.html"} | photos)

    def test_page_shows_every_photo_and_has_no_open_placeholder(self):
        page = (self.site / "index.html").read_text(encoding="utf-8")
        shown = set(re.findall(r'<img src="(gallery/[^"]+)"', page))
        self.assertEqual(shown, files_below(self.site) - {"index.html"})
        self.assertNotRegex(page, r"@@[A-Z]+")
        self.assertIn("Muhammadiyah Deutschland", page)

    def test_uploaded_folder_is_the_collected_folder(self):
        self.assertRegex(self.workflow, r"upload-pages-artifact@\S+\s+with:\s+path: _site\s")

    def test_committed_output_is_up_to_date(self):
        for name in BUILT:
            fresh, committed = self.copy / "prototype" / name, ROOT / "prototype" / name
            # Not assertEqual: a failure would print the whole page.
            self.assertTrue(
                fresh.read_bytes() == committed.read_bytes(),
                f"prototype/{name} is outdated: run python3 prototype/src/build.py",
            )


if __name__ == "__main__":
    unittest.main()
