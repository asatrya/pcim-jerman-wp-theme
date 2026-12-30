"""TASK-002: bin/docker/db.sh deletes files of an unfinished first database setup only.

    python3 tests/local/test_db_sh.py

Needs Docker and the image mariadb:11.4. Each case runs db.sh in a throwaway container, with a
stub in place of the image's entrypoint, so no database server starts and no site is touched.
MUDE_DB_SH names another copy of db.sh, to prove that the checks can fail.
"""

import os
import subprocess
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SCRIPT = Path(os.environ.get("MUDE_DB_SH", ROOT / "bin/docker/db.sh")).resolve()
IMAGE = "mariadb:11.4"
MARK = ".mude-setup-unfinished"

# Stands for the image's entrypoint. db.sh only changes its start limit, {30..0}.
STUB = """#!/usr/bin/env bash
: {30..0}
echo "ENTRYPOINT $*"
cd /var/lib/mysql
find . -mindepth 1 | sort | sed 's/^/FILE /'
if [ "${RUN_INIT:-}" = 1 ]; then
    for f in /docker-entrypoint-initdb.d/*.sh; do . "$f"; done
    find . -mindepth 1 | sort | sed 's/^/AFTER /'
fi
"""


def run(setup, run_init=False):
    """Fills the data folder with `setup`, runs db.sh and returns (status, output, files seen).

    Both scripts go in as variables, not as mounts: Docker may not see the temporary folder.
    """
    inside = f"""set -e
mkdir -p /scripts
printf '%s' "$STUB" > /usr/local/bin/docker-entrypoint.sh
printf '%s' "$DB_SH" > /scripts/db.sh
cd /var/lib/mysql
{setup}
cd /
code=0
bash /scripts/db.sh --skip-ssl || code=$?
find /var/lib/mysql -mindepth 1 | sed 's|^/var/lib/mysql/|LEFT ./|'
exit $code
"""
    result = subprocess.run(
        [
            "docker", "run", "--rm",
            "-e", f"STUB={STUB}",
            "-e", f"DB_SH={SCRIPT.read_text()}",
            "-e", "MARIADB_DATABASE=wordpress",
            "-e", "MUDE_PROJECT=example",
            "-e", f"RUN_INIT={int(run_init)}",
            "--entrypoint", "bash", IMAGE, "-c", inside,
        ],
        capture_output=True, text=True, timeout=600,
    )
    output = result.stdout + result.stderr

    def files(prefix):
        return {line[len(prefix):] for line in output.splitlines() if line.startswith(prefix)}

    return result.returncode, output, files


COMPLETE = "mkdir mysql wordpress && echo post > wordpress/wp_posts.ibd && touch .my-healthcheck.cnf ibdata1"


class DbScript(unittest.TestCase):
    def assert_kept(self, setup, expected):
        status, output, files = run(setup)
        self.assertEqual(status, 0, output)
        self.assertIn("ENTRYPOINT --skip-ssl", output)
        self.assertEqual(files("LEFT "), expected, output)
        self.assertNotIn("did not finish", output)

    def test_a_complete_database_is_left_as_it_is(self):
        self.assert_kept(COMPLETE, {
            "./mysql", "./wordpress", "./wordpress/wp_posts.ibd", "./.my-healthcheck.cnf", "./ibdata1",
        })

    def test_a_complete_database_without_the_healthcheck_file_is_left_as_it_is(self):
        self.assert_kept("mkdir mysql wordpress && echo post > wordpress/wp_posts.ibd",
                         {"./mysql", "./wordpress", "./wordpress/wp_posts.ibd"})

    def test_an_empty_folder_gets_the_mark_and_the_init_script_removes_it(self):
        status, output, files = run("true", run_init=True)
        self.assertEqual(status, 0, output)
        self.assertEqual(files("FILE "), {f"./{MARK}"}, output)
        self.assertEqual(files("AFTER "), set(), output)

    def test_a_marked_folder_is_emptied_and_set_up_again(self):
        status, output, files = run(
            f"touch {MARK} .my-healthcheck.cnf .hidden ibdata1 && mkdir -p mysql wordpress/deep")
        self.assertEqual(status, 0, output)
        self.assertIn("did not finish", output)
        self.assertEqual(files("LEFT "), {f"./{MARK}"}, output)

    def test_an_unmarked_setup_that_never_finished_is_refused_and_not_deleted(self):
        status, output, files = run("mkdir mysql && touch ibdata1")
        self.assertEqual(status, 1, output)
        self.assertNotIn("ENTRYPOINT", output)
        self.assertIn("docker compose -p example down --volumes", output)
        self.assertEqual(files("LEFT "), {"./mysql", "./ibdata1"}, output)

    def test_the_image_still_runs_init_scripts_and_has_the_start_limit_that_db_sh_changes(self):
        # Without the init script call the mark would stay, and the next start would empty the database.
        entrypoint = subprocess.run(
            ["docker", "run", "--rm", "--entrypoint", "cat", IMAGE, "/usr/local/bin/docker-entrypoint.sh"],
            capture_output=True, text=True, timeout=600, check=True,
        ).stdout
        setup = entrypoint.index("\tdocker_setup_db\n")
        init = entrypoint.index("docker_process_init_files /docker-entrypoint-initdb.d/*")
        self.assertLess(setup, init)
        self.assertIn("{30..0}", entrypoint)


if __name__ == "__main__":
    unittest.main()
