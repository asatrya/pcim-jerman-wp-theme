#!/usr/bin/env python3
"""Reads the public pages and media list of the live site into one JSON file, for bin/site-copy.sh.

It only reads what every visitor can read. Drafts, users, settings and plugin data are not public,
and the media files themselves are not downloaded.
"""

import json
import os
import sys
import urllib.request

SITE = os.environ.get("MUDE_SOURCE_SITE", "https://www.muhammadiyah.de").rstrip("/")


def get(path):
    request = urllib.request.Request(f"{SITE}/wp-json{path}", headers={"User-Agent": "mude-copy"})
    with urllib.request.urlopen(request, timeout=90) as response:
        return json.load(response), response.headers


def all_of(kind):
    items, page, pages = [], 1, 1
    while page <= pages:
        batch, headers = get(f"/wp/v2/{kind}?per_page=100&page={page}")
        items += batch
        pages = int(headers["X-WP-TotalPages"])
        page += 1
    return items


root, _ = get("/")
data = {
    "front": root.get("page_on_front", 0),
    "pages": all_of("pages"),
    "media": all_of("media"),
    "posts": all_of("posts"),
}
with open(sys.argv[1], "w", encoding="utf-8") as target:
    json.dump(data, target)
print(f"{SITE}: {len(data['pages'])} pages, {len(data['media'])} media files, {len(data['posts'])} posts")
