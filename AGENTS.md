# AGENTS.md

## Project

Website of Muhammadiyah Deutschland e.V. (PCIM Jerman) in Indonesian, German and English.

The repository holds a finished single-page HTML prototype. The current project converts it into a WordPress theme and a companion plugin that will replace the existing theme on `muhammadiyah.de`. **The conversion is in progress**: see `docs/MEMORY.md`.

## Tech Stack

| Part | Now (prototype) | Target (WordPress) |
|---|---|---|
| Frontend | HTML, CSS and JavaScript in `prototype/src/template.html` | Hybrid theme `mude`: PHP layout, block editor for page text |
| Backend | None | Plugin `mude-core` for structured data |
| Languages | Text swapped in the browser | Polylang (free) |
| Build | Python 3, no packages | ZIP files made by GitHub Actions |
| Hosting | GitHub Pages | Existing WordPress site of the association |

## Read Before Coding

Read only what the task needs:

1. `TASKS.md` - work items and acceptance criteria
2. `docs/MEMORY.md` - current state and open items
3. `docs/DECISIONS.md` - accepted decisions; do not reopen them without the owner
4. `docs/PRD.md` - scope
5. `docs/ARCHITECTURE.md` - theme and plugin boundaries
6. `docs/DATABASE.md` - content model
7. `docs/DESIGN.md` - design tokens and components
8. `docs/SECURITY.md` - security and privacy
9. `docs/TEST_PLAN.md` - checks
10. `docs/DEPLOYMENT.md` - release and cutover
11. `docs/API.md` - API position (no custom API)
12. `RULES.md` - coding rules

## Important Directories

- `prototype/src/` - prototype sources
- `prototype/gallery/` - gallery photos used by the prototype
- `prototype/index.html`, `prototype/german-english-translations.md` - build output, never edit by hand
- `docs/` - project context
- `tests/` - automated tests
- `wp-content/themes/mude/`, `wp-content/plugins/mude-core/` - the WordPress theme and plugin
- `wp-content/mu-plugins/maintenance.php` - maintenance mode for the cutover, uploaded by hand (`docs/DEPLOYMENT.md`)
- `bin/`, `compose.yaml`, `compose.copy.yaml` - local WordPress, copy of the live site and package scripts

## Development Commands

Build the prototype:

```bash
python3 prototype/src/build.py
```

Open it:

```bash
open prototype/index.html
```

Local WordPress (see `README.md`):

```bash
bin/start.sh                 # start and set up http://localhost:8088
bin/wp.sh plugin list        # WP-CLI
docker compose stop          # stop
docker compose down --volumes   # delete the local site
```

Copy of the live site, to rehearse the cutover (see `docs/DEPLOYMENT.md`):

```bash
bin/site-copy.sh stand-in      # stand-in from public pages; or: restore <dump.sql.gz> <wp-content>
python3 tests/site-copy/test_rehearsal.py
```

Checks and packages:

```bash
bin/check-php.sh               # PHP syntax; needs `php`
bin/package.sh                 # dist/mude.zip and dist/mude-core.zip
python3 tests/prototype/test_build.py
python3 tests/package/test_package.py
```

`package.sh` stops at unknown file types. Add a type to `SHIP_TYPES` only if production needs it.

## Working Rules

- The prototype is the visual and textual reference. Match it 1:1 unless a decision says otherwise.
- Presentation goes in the theme. Data goes in the plugin.
- Keep unrelated files out of the change.
- The repository is public. Never commit secrets, access details or files from `photos/`.

## Definition of Done

- The acceptance criteria of the task pass.
- The relevant checks in `docs/TEST_PLAN.md` pass.
- `TASKS.md`, `docs/MEMORY.md` and any affected document are up to date.
- The final diff has been reviewed.

## Do Not Change Without Approval

- The live site, its content, plugins or settings
- The accepted decisions in `docs/DECISIONS.md`
- The visual design and site text
- The GitHub Pages workflow, until the new site is live
