#!/usr/bin/env bash
# Writes dist/mude.zip and dist/mude-core.zip for the wp-admin upload form.
#
# Usage: bin/package.sh          (needs Python 3; also checks PHP syntax if `php` exists)
set -euo pipefail
cd "$(dirname "$0")/.."

# A failed run must not leave old packages that look new.
rm -f dist/mude.zip dist/mude-core.zip

if command -v php >/dev/null; then
	sh bin/check-php.sh
else
	echo "NOTE: php not found, PHP syntax not checked. GitHub Actions checks it."
fi

python3 - <<'PYTHON'
import re
import sys
import zipfile
from pathlib import Path

PACKAGES = (
    # ZIP and top folder, source folder, file with the version header
    ("mude", "wp-content/themes/mude", "style.css"),
    ("mude-core", "wp-content/plugins/mude-core", "mude-core.php"),
)
SKIP_FOLDERS = {"__pycache__", "node_modules", "tests"}
SKIP_TYPES = {".md", ".map", ".py"}
SHIP_TYPES = {
    ".css", ".html", ".js", ".json", ".mo", ".php", ".po", ".pot", ".txt",
    ".ico", ".jpeg", ".jpg", ".png", ".svg", ".webp", ".woff", ".woff2",
}
SHIP_NAMES = {"LICENSE"}
# The gallery photos of the first import exist only once in the repository.
# Package => (folder inside the package, source folder).
ADDED = {"mude-core": ("data/gallery", Path("prototype/gallery"))}


def production_files(source):
    files = []
    for path in sorted(source.rglob("*"), key=lambda p: p.relative_to(source).as_posix()):
        name = path.relative_to(source)
        if any(part.startswith(".") or part in SKIP_FOLDERS for part in name.parts):
            continue
        if path.is_symlink():
            sys.exit(f"ERROR: symbolic link not allowed: {path}")
        if path.is_dir() or path.suffix.lower() in SKIP_TYPES:
            continue
        if path.suffix.lower() not in SHIP_TYPES and path.name not in SHIP_NAMES:
            sys.exit(f"ERROR: unknown file type: {path}. Remove it, or add the type to bin/package.sh.")
        files.append((name.as_posix(), path))
    return files


def added_files(package):
    if package not in ADDED:
        return []
    folder, source = ADDED[package]
    files = [(f"{folder}/{name}", path) for name, path in production_files(source)]
    if not files:
        sys.exit(f"ERROR: no files in {source}")
    return files


def version(header):
    if not header.is_file():
        sys.exit(f"ERROR: file not found: {header}")
    # Same rule as get_file_data() in WordPress.
    text = header.read_bytes()[:8192].decode("utf-8", "replace").replace("\r", "\n")
    match = re.search(r"^(?:[ \t]*<\?php)?[ \t/*#@]*Version:(.*)$", text, re.M | re.I)
    value = re.sub(r"\s*(?:\*/|\?>).*", "", match[1]).strip() if match else ""
    if not value:
        sys.exit(f"ERROR: no version in {header}")
    return value


plan = [
    (name, version(Path(source) / header), sorted(production_files(Path(source)) + added_files(name)))
    for name, source, header in PACKAGES
]

Path("dist").mkdir(exist_ok=True)
for name, number, files in plan:
    target = Path("dist") / f"{name}.zip"
    # Fixed date and mode, and no compression: zlib versions compress differently,
    # so only stored files give the same bytes on every machine.
    with zipfile.ZipFile(target, "w", zipfile.ZIP_STORED) as package:
        for inner, path in files:
            entry = zipfile.ZipInfo(f"{name}/{inner}", (1980, 1, 1, 0, 0, 0))
            entry.create_system = 3
            entry.external_attr = 0o100644 << 16
            package.writestr(entry, path.read_bytes())
    print(f"{target}  version {number}  {len(files)} files  {target.stat().st_size / 1024:.0f} KB")
PYTHON
