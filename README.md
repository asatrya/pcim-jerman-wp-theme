# Muhammadiyah Deutschland e.V. website

A single-page website (PCIM Jerman) in Indonesian, German and English, published to
<https://asatrya.github.io/pcim-jerman-wp-theme/>.

## WordPress conversion

This prototype will become a WordPress theme (`mude`) and a companion plugin (`mude-core`).
The work is in progress. The prototype is in `prototype/`, and the sections from [Files](#files) to [Publish](#publish) describe it.
For WordPress, see [Local WordPress](#local-wordpress) and [Theme and plugin packages](#theme-and-plugin-packages).

- Start here, also for coding agents: [AGENTS.md](AGENTS.md)
- Decisions: [docs/DECISIONS.md](docs/DECISIONS.md)
- Scope: [docs/PRD.md](docs/PRD.md)
- Tasks: [TASKS.md](TASKS.md)
- Current state: [docs/MEMORY.md](docs/MEMORY.md)

## Files

| File | What it is | Edit by hand? |
|---|---|---|
| `prototype/src/template.html` | Page structure, styles, script and the Indonesian text | Yes |
| `prototype/src/terjemahan.py` | German and English translations | Yes |
| `prototype/galeri/` | Gallery photos, resized for the web | Add or replace images |
| `prototype/src/galeri.py` | Gallery photo list and captions | Yes |
| `prototype/src/lambang.png` | Emblem, embedded into the page by the build | Replace if needed |
| `prototype/src/build.py` | Build script | Only to change the build |
| `prototype/index.html` | The built page | **No**, the build overwrites it |
| `prototype/terjemahan-jerman-inggris.md` | Translation table for review | **No**, the build overwrites it |

## Build

You need Python 3. There are no packages to install.

```bash
python3 prototype/src/build.py
```

Open the result in a browser (macOS):

```bash
open prototype/index.html
```

Add `?lang=de` or `?lang=en` to the address, or use the language buttons, to check the German and English versions.

## Edit

### Text

The Indonesian text is in `prototype/src/template.html`. Each line of `prototype/src/terjemahan.py`
holds one text in three languages:

```text
Indonesia | Deutsch | English
```

The page finds the German and English text by matching the Indonesian text exactly. So:

- When you change Indonesian text in the template, change the first column of its line too.
- When you add text, add a line for it. Without one, it stays Indonesian in the other versions.
- A tag inside a sentence (`<b>`, `<a>`, ...) splits it into pieces. Each piece needs its own line.
- Do not use ` | ` inside a text, because it separates the columns. The build stops if a line does not have three columns.

The build also writes the German and English texts side by side to
`prototype/terjemahan-jerman-inggris.md`, for review.

### Leadership, departments and newsletter

These are near the top of the `<script>` block in `prototype/src/template.html`:

| Name | Content |
|---|---|
| `vorsitzender` | Names of the Vorsitzender (Pengawas) |
| `harian` | Other board members, as `["Name","Role"]`. The home page shows everyone in `vorsitzender` and `harian` once, with all their roles |
| `penasehat` | Names of the advisers |
| `majelis` | Departments, with `ketua` (chair) and `anggota` (members). An empty `ketua` shows as "Belum diisi"; an empty `anggota` is left out |
| `SUBSTACK` | Newsletter address. While empty, the page shows "Segera hadir" |

### Photos

The gallery images are in `prototype/galeri/`, and `prototype/src/galeri.py` lists them with their captions.
The page shows the newest first, 14 at a time; the "Muat lebih banyak" button adds 14 more.

To add a photo:

1. Put a resized image (about 1400 px on the long side, WebP, without location data) in
   `prototype/galeri/`. Start its name with the date: `YYYY-MM-DD-NN-name.webp`.
2. Add one line to `prototype/src/galeri.py`: file name, then the caption in Indonesian, German and English.
3. Run the build.

## Publish

1. Edit the files in `prototype/src/`.
2. Run the build and check the page.
3. Commit the sources together with the rebuilt files.
4. Push to `main`.

```bash
git push origin main
```

GitHub Actions then builds the page again and deploys it
(see `.github/workflows/pages.yml`). You can also start the workflow by hand from
the repository's **Actions** tab.

## Local WordPress

A WordPress site on your own computer, with the theme and the plugin of this repository.
You need Docker with Compose 2.23.1 or newer, Bash and `openssl`. The first start downloads
images, Polylang and translations, so it needs the internet and takes a few minutes.

### Start

```bash
bin/mulai.sh
```

The site is at <http://localhost:8088> (German: `/de/`, English: `/en/`). The command is safe to run again.
Changes in `wp-content/` show at once, because the folders are mounted (read-only).

On a slow or busy computer the first setup of the database takes several minutes. If it stops half way,
run the command again: it starts that setup over. A database that was set up completely is never deleted.

### Log in

Open <http://localhost:8088/wp-admin/> and use `admin` (Administrator) or `editor` (Editor).
The passwords are in `.env` (`MUDE_ADMIN_PASSWORD`, `MUDE_EDITOR_PASSWORD`). The first start creates
this file with random passwords. Git ignores it. Every start sets both accounts to the passwords in it.

### Stop

```bash
docker compose stop
```

`bin/mulai.sh` starts it again, with the same content.

### Reset

This deletes the local site with all its content. `bin/mulai.sh` then creates a new one.

```bash
docker compose down --volumes
```

### Commands and log

```bash
bin/wp.sh plugin list                                # WP-CLI
docker compose exec web cat wp-content/debug.log     # PHP log; the file appears with the first message
```

Scheduled WordPress tasks (WP-Cron) do not run here.

### A second site

Give each site its own name and port:

```bash
COMPOSE_PROJECT_NAME=mude-dua MUDE_PORT=8089 bin/mulai.sh
```

To start the second site again, give both variables again: without `MUDE_PORT` it asks for port 8088.
Use the same `COMPOSE_PROJECT_NAME` with `bin/wp.sh` and `docker compose`. Both sites read the passwords
in `.env` and mount the same theme and plugin. [.env.example](.env.example) lists the variables.

## Theme and plugin packages

```bash
bin/paket.sh
```

This writes `dist/mude.zip` and `dist/mude-core.zip` for the upload form in wp-admin. It needs Python 3.
GitHub Actions builds the same files for every pull request. A `v*` tag also creates a draft release with them (see `docs/DEPLOYMENT.md`).
See [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md).
