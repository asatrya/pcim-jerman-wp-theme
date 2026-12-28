#!/usr/bin/env python3
"""Writes the seed data of the first import from the prototype.

Usage: python3 bin/data-awal.py          writes wp-content/plugins/mude-core/data/awal.json
       python3 bin/data-awal.py --cek    fails when that file is out of date

The photos themselves stay in prototype/galeri/; bin/paket.sh adds them to the plugin ZIP.
"""
import json
import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
sys.dont_write_bytecode = True
sys.path.insert(0, str(ROOT / "prototype/src"))
from galeri import FOTO
from terjemahan import ROWS

TARGET = ROOT / "wp-content/plugins/mude-core/data/awal.json"
TEMPLATE = (ROOT / "prototype/src/template.html").read_text(encoding="utf-8")
TEXTS = {row[0]: {"id": row[0], "de": row[1], "en": row[2]} for row in ROWS}


def found(pattern):
    match = re.search(pattern, TEMPLATE, re.M | re.S)
    if not match:
        sys.exit(f"ERROR: not found in template.html: {pattern}")
    return match[1]


def array(name):
    """Reads a JavaScript array literal of the prototype as JSON."""
    literal = found(rf"^const {name}=(\[.*?\]);$")
    return json.loads(re.sub(r"([{,])(nama|ketua|anggota):", r'\1"\2":', literal))


def text(indonesian):
    if indonesian not in TEXTS:
        sys.exit(f"ERROR: no translation in terjemahan.py: {indonesian}")
    return TEXTS[indonesian]


def board():
    """Board members in the one order that gives both orders of the prototype.

    A person comes after everybody who precedes them in the list of the chairs or in the list
    of the executive committee.
    """
    chairs, executives, advisers = array("vorsitzender"), array("harian"), array("penasehat")
    groups = (
        ("vorsitzender", [(name, "Vorsitzender") for name in chairs]),
        ("harian", executives),
        ("penasehat", [(name, "Penasehat") for name in advisers]),
    )
    roles = {}
    for group, members in groups:
        for name, role in members:
            roles.setdefault(name, []).append({"kelompok": group, "jabatan": text(role)})

    before = {name: set() for name in roles}
    for _, members in groups:
        names = [name for name, _ in members]
        for position, name in enumerate(names):
            before[name].update(names[:position])

    order = []
    while len(order) < len(roles):
        free = [name for name in roles if name not in order and before[name] <= set(order)]
        if not free:
            sys.exit("ERROR: the board lists of the prototype contradict each other")
        # Of those who may come next, the one the lists name first.
        order.append(min(free, key=list(roles).index))

    return [{"nama": name, "jabatan": roles[name]} for name in order]


def departments():
    return [
        {"nama": text(item["nama"]), "ketua": item["ketua"], "anggota": item["anggota"]}
        for item in array("majelis")
    ]


def photos():
    result = []
    # Ascending: the site shows equal dates with the newest entry first.
    for name, indonesian, german, english in sorted(FOTO):
        if not (ROOT / "prototype/galeri" / name).is_file():
            sys.exit(f"ERROR: photo not found: prototype/galeri/{name}")
        result.append({
            "berkas": name,
            "tanggal": re.match(r"\d{4}-\d{2}-\d{2}", name)[0],
            "keterangan": {"id": indonesian, "de": german, "en": english},
        })
    listed = {item["berkas"] for item in result}
    unlisted = sorted(p.name for p in (ROOT / "prototype/galeri").glob("*.webp") if p.name not in listed)
    if unlisted:
        sys.exit(f"ERROR: photos without a caption in galeri.py: {', '.join(unlisted)}")
    return result


data = {
    "masa_khidmat": found(r"masa khidmat (\d{4}–\d{4})"),
    "pengurus": board(),
    "majelis": departments(),
    "foto": photos(),
}
content = json.dumps(data, ensure_ascii=False, indent="\t") + "\n"

if "--cek" in sys.argv[1:]:
    if not TARGET.is_file() or TARGET.read_text(encoding="utf-8") != content:
        sys.exit(f"ERROR: {TARGET} is out of date. Run: python3 bin/data-awal.py")
    print(f"{TARGET}: up to date")
else:
    TARGET.parent.mkdir(parents=True, exist_ok=True)
    TARGET.write_text(content, encoding="utf-8")
    print(f"{TARGET}: {len(data['pengurus'])} people, {len(data['majelis'])} departments, {len(data['foto'])} photos")
