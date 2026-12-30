"""Checks of the theme and plugin ZIP files and of the workflows that build and release them.

Run: python3 tests/package/test_package.py
"""
import os
import re
import shutil
import struct
import subprocess
import tempfile
import unittest
import zipfile
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
WORKFLOW = ROOT / ".github/workflows/package.yml"
RELEASE = ROOT / ".github/workflows/release.yml"
THEME = "wp-content/themes/mude"
PLUGIN = "wp-content/plugins/mude-core"
MU = "wp-content/mu-plugins"

# Stands in for PHP, so the result does not depend on the machine.
FAKE_PHP = """#!/bin/sh
[ "$1" = "-l" ] || exit 0
if grep -q SYNTAX_ERROR "$2"; then echo "Errors parsing $2"; exit 255; fi
"""


class Repo(unittest.TestCase):
    def setUp(self):
        temp = tempfile.TemporaryDirectory()
        self.addCleanup(temp.cleanup)
        self.temp = Path(temp.name)
        self.repo = self.temp / "repo"
        shutil.copytree(ROOT / "bin", self.repo / "bin")
        php = self.temp / "path/php"
        php.parent.mkdir()
        php.write_text(FAKE_PHP)
        php.chmod(0o755)

    def write(self, path, text=""):
        target = self.repo / path
        target.parent.mkdir(parents=True, exist_ok=True)
        target.write_text(text)
        return target

    def small_source(self):
        self.write(f"{THEME}/style.css", "/*\nTheme Name: Mude\nVersion: 1.2.3\n*/\n")
        self.write(f"{THEME}/index.php", "<?php\n")
        self.write(f"{PLUGIN}/mude-core.php", "<?php\n/**\n * Version: 1.2.3\n */\n")
        self.write(f"{PLUGIN}/includes/photos.php", "<?php\n")
        self.write(f"{MU}/maintenance.php", "<?php\n")
        self.write("prototype/gallery/2026-01-01-01-a.webp", "photo")

    def build(self):
        path = f"{self.temp / 'path'}{os.pathsep}{os.environ['PATH']}"
        return subprocess.run(
            ["bash", "bin/package.sh"], cwd=self.repo, env={**os.environ, "PATH": path},
            stdout=subprocess.PIPE, stderr=subprocess.STDOUT, text=True, timeout=60,
        )

    def names(self, package):
        with zipfile.ZipFile(self.repo / "dist" / package) as opened:
            return opened.namelist()

    def zips(self):
        return sorted(p.name for p in self.repo.glob("dist/*"))


class Contents(Repo):
    def test_only_production_files_are_packed(self):
        self.small_source()
        for path in ("assets/font.woff2", "theme.json", "LICENSE",
                     ".DS_Store", ".git/config", ".env", "README.md", "script.js.map",
                     "tool.py", "tests/sample.php", "node_modules/x/x.js", "__pycache__/a.pyc"):
            self.write(f"{THEME}/{path}")
        for path in (".htaccess", "includes/.secret.php", "tests/sample.php", "data/seed.json"):
            self.write(f"{PLUGIN}/{path}")
        result = self.build()
        self.assertEqual(result.returncode, 0, result.stdout)
        self.assertEqual(sorted(self.names("mude.zip")), [
            "mude/LICENSE", "mude/assets/font.woff2", "mude/index.php",
            "mude/style.css", "mude/theme.json",
        ])
        self.assertEqual(sorted(self.names("mude-core.zip")), [
            "mude-core/data/gallery/2026-01-01-01-a.webp", "mude-core/data/seed.json",
            "mude-core/includes/photos.php", "mude-core/mude-core.php",
        ])

    def test_real_source_gives_two_installable_packages(self):
        ignore = shutil.ignore_patterns(".DS_Store")
        shutil.copytree(ROOT / "wp-content", self.repo / "wp-content", ignore=ignore)
        shutil.copytree(ROOT / "prototype/gallery", self.repo / "prototype/gallery", ignore=ignore)
        result = self.build()
        self.assertEqual(result.returncode, 0, result.stdout)
        self.assertEqual(self.zips(), ["mude-core.zip", "mude.zip"])
        for package, folder, source, needed in (
            ("mude.zip", "mude", THEME, {"mude/style.css", "mude/index.php", "mude/functions.php"}),
            ("mude-core.zip", "mude-core", PLUGIN,
             {"mude-core/mude-core.php", "mude-core/includes/languages.php"}),
        ):
            with self.subTest(package), zipfile.ZipFile(self.repo / "dist" / package) as opened:
                self.assertIsNone(opened.testzip())
                names = opened.namelist()
                self.assertLessEqual(needed, set(names))
                self.assertEqual(len(names), len(set(names)))
                for name in names:
                    self.assertTrue(name.startswith(f"{folder}/"), name)
                    self.assertNotIn("/.", name)
                    self.assertNotRegex(name, r"\.(md|py|pyc|map|sh)$|/(tests|node_modules)/")
                    inner = name.split("/", 1)[1]
                    original = (ROOT / "prototype/gallery" / Path(inner).name
                                if inner.startswith("data/gallery/") else ROOT / source / inner)
                    self.assertEqual(opened.read(name), original.read_bytes(), name)
                if folder == "mude":
                    # The thumbnail of Appearance, Themes: a PNG header holds width and height.
                    self.assertEqual(struct.unpack(">II", opened.read("mude/screenshot.png")[16:24]), (1200, 900))
                if folder == "mude-core":
                    self.assertEqual(sum(n.startswith("mude-core/data/gallery/") for n in names), 34)

    def test_same_source_gives_same_bytes(self):
        self.small_source()
        builds = []
        for stamp, mode in ((1_000_000_000, 0o600), (1_700_000_000, 0o755)):
            for path in (self.repo / "wp-content").rglob("*.*"):
                if path.is_file():
                    path.chmod(mode)
                    os.utime(path, (stamp, stamp))
            self.assertEqual(self.build().returncode, 0)
            builds.append([(self.repo / "dist" / n).read_bytes() for n in ("mude.zip", "mude-core.zip")])
        self.assertEqual(builds[0], builds[1])


class Failures(Repo):
    def setUp(self):
        super().setUp()
        self.small_source()
        self.assertEqual(self.build().returncode, 0)
        self.assertEqual(self.zips(), ["mude-core.zip", "mude.zip"])

    def assert_stops(self, *messages):
        result = self.build()
        self.assertNotEqual(result.returncode, 0, result.stdout)
        for message in messages:
            self.assertIn(message, result.stdout)
        self.assertEqual(self.zips(), [], "an old package is left in dist/")

    def test_php_syntax_errors_are_all_listed(self):
        # More files than parallel checks, so a check that stops early misses some.
        broken = [f"{folder}/broken{i}.php" for folder in (THEME, PLUGIN) for i in range(12)]
        for path in broken:
            self.write(path, "SYNTAX_ERROR")
        self.assert_stops(*broken)

    def test_syntax_error_in_a_must_use_plugin(self):
        self.write(f"{MU}/maintenance.php", "SYNTAX_ERROR")
        self.assert_stops(f"{MU}/maintenance.php")

    def test_missing_gallery_photos(self):
        shutil.rmtree(self.repo / "prototype")
        self.assert_stops("no files", "gallery")

    def test_missing_theme_version(self):
        self.write(f"{THEME}/style.css", "/*\nTheme Name: Mude\nVersion:\n*/\n")
        self.assert_stops("no version", "style.css")

    def test_missing_plugin_version(self):
        self.write(f"{PLUGIN}/mude-core.php", "<?php\n/**\n * Plugin Name: Mude Core\n */\n")
        self.assert_stops("no version", "mude-core.php")

    def test_missing_header_file(self):
        (self.repo / THEME / "style.css").unlink()
        self.assert_stops("style.css")

    def test_unknown_file_type_in_the_theme(self):
        self.write(f"{THEME}/cadangan.sql")
        self.assert_stops("unknown file type", "cadangan.sql")

    def test_unknown_file_type_in_the_plugin(self):
        self.write(f"{PLUGIN}/data/cadangan.zip")
        self.assert_stops("unknown file type", "cadangan.zip")

    def test_symbolic_link(self):
        secret = self.write("rahasia.txt", "x")
        (self.repo / THEME / "link.txt").symlink_to(secret)
        self.assert_stops("symbolic link", "link.txt")


class Workflow(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        text = WORKFLOW.read_text(encoding="utf-8")
        cls.text = re.sub(r"(?m)^\s*#.*\n", "", text)

    def test_does_not_run_on_a_push_to_a_branch(self):
        triggers = re.search(r"(?ms)^on:\n(.*?)^\S", self.text)[1]
        self.assertEqual(
            [line.split("#")[0].strip() for line in triggers.splitlines() if line.strip()],
            ["pull_request:", "workflow_call:", "workflow_dispatch:"],
        )

    def test_can_only_read(self):
        self.assertEqual(re.findall(r"(?m)^( *)permissions:\n((?:\1 +.*\n)+)", self.text),
                         [("", "  contents: read\n")])
        self.assertNotRegex(self.text, r"write|secrets\.|deploy|environment:")

    def test_uploads_each_package_without_a_second_zip(self):
        uploads = re.findall(r"uses: actions/upload-artifact@v(\d+)\n\s+with:\n((?: {10}.*\n?)+)", self.text)
        self.assertEqual(len(uploads), 2)
        for (version, inputs), path in zip(uploads, ("dist/mude.zip", "dist/mude-core.zip")):
            self.assertGreaterEqual(int(version), 7)
            self.assertEqual(
                {line.strip() for line in inputs.splitlines() if line.strip()},
                {f"path: {path}", "archive: false", "if-no-files-found: error"},
            )


class Release(Repo):
    """Runs the shell steps of release.yml, with a stand-in for the GitHub CLI."""

    def setUp(self):
        super().setUp()
        self.small_source()  # both packages have version 1.2.3
        text = RELEASE.read_text(encoding="utf-8")
        self.text = re.sub(r"(?m)^\s*#.*\n", "", text)
        blocks = re.findall(r"(?m)^ {8}run: \|\n((?:(?: {10}.*)?\n)+)", text)
        self.build_step, self.create_step = (re.sub(r"(?m)^ {10}", "", b) for b in blocks)
        gh = self.temp / "path/gh"
        gh.write_text('#!/bin/sh\nprintf "%s\\n" "$@" > "$RUNNER_TEMP/gh.args"\n')
        gh.chmod(0o755)

    def step(self, script, tag):
        env = {
            **os.environ,
            "PATH": f"{self.temp / 'path'}{os.pathsep}{os.environ['PATH']}",
            "RUNNER_TEMP": str(self.temp),
            "GITHUB_REF_NAME": tag,
            "GITHUB_REPOSITORY": "a/b",
            "GITHUB_SERVER_URL": "https://github.com",
        }
        return subprocess.run(
            ["bash", "--noprofile", "--norc", "-eo", "pipefail", "-c", script], cwd=self.repo,
            env=env, stdout=subprocess.PIPE, stderr=subprocess.STDOUT, text=True, timeout=60,
        )

    def test_runs_only_for_a_version_tag(self):
        triggers = re.search(r"(?ms)^on:\n(.*?)^\S", self.text)[1]
        self.assertEqual(triggers.split(), ["push:", "tags:", '["v*"]'])

    def test_only_the_release_job_can_write_and_it_waits_for_the_checks(self):
        self.assertEqual(re.findall(r"(?m)^( *)permissions:\n((?:\1 +.*\n)+)", self.text),
                         [("", "  contents: read\n"), ("    ", "      contents: write\n")])
        self.assertIn("uses: ./.github/workflows/package.yml", self.text)
        self.assertIn("  release:\n    needs: checks\n", self.text)

    def test_tag_that_matches_both_versions(self):
        result = self.step(self.build_step, "v1.2.3")
        self.assertEqual(result.returncode, 0, result.stdout)

    def test_tag_that_does_not_match(self):
        for tag in ("v1.2.4", "v1.2", "v1.2.3-rc1"):
            with self.subTest(tag):
                result = self.step(self.build_step, tag)
                self.assertNotEqual(result.returncode, 0, result.stdout)
                self.assertIn("mude has another version", result.stdout)

    def test_one_package_with_another_version(self):
        self.write(f"{PLUGIN}/mude-core.php", "<?php\n/**\n * Version: 1.2.2\n */\n")
        result = self.step(self.build_step, "v1.2.3")
        self.assertNotEqual(result.returncode, 0, result.stdout)
        self.assertIn("mude-core has another version", result.stdout)

    def test_failed_build_stops_the_step(self):
        self.write(f"{THEME}/index.php", "SYNTAX_ERROR")
        self.assertNotEqual(self.step(self.build_step, "v1.2.3").returncode, 0)

    def test_release_is_a_draft_with_both_packages(self):
        result = self.step(self.create_step, "v1.2.3")
        self.assertEqual(result.returncode, 0, result.stdout)
        args = (self.temp / "gh.args").read_text().splitlines()
        self.assertEqual(args[:5], ["release", "create", "v1.2.3", "dist/mude.zip", "dist/mude-core.zip"])
        self.assertLessEqual({"--draft", "--verify-tag"}, set(args))
        self.assertIn("https://github.com/a/b/blob/v1.2.3/docs/DEPLOYMENT.md", "\n".join(args))


if __name__ == "__main__":
    unittest.main()
