# Tasks

## Current Milestone

WordPress conversion: the prototype becomes the theme `mude` and the plugin `mude-core`, live on `muhammadiyah.de`.

Status on 2026-12-29: 16 of 22 tasks are done. A ticked task passed an independent test (TASK-030 is itself the test run). An open task has a status line. The smaller open defects are in `docs/MEMORY.md`. Reasons behind each task are in `docs/DECISIONS.md`.

## Phase 1: Setup

- [x] TASK-001 Move the prototype to `prototype/`
  - The build and the GitHub Pages workflow still work with the new paths.
  - `README.md` shows the new paths.
- [x] TASK-002 Set up local WordPress in Docker with Polylang
  - One documented command starts the site with the theme and plugin mounted.
- [x] TASK-003 Build the theme and plugin ZIP files in GitHub Actions
  - Both ZIP files install through wp-admin on a clean WordPress.
  - Note: the GitHub workflow has not run yet.

## Phase 2: Plugin `mude-core`

- [x] TASK-010 Board members: name once, roles in three languages, optional photo
- [x] TASK-011 Departments: name in three languages, chair, members
- [x] TASK-012 Gallery: photo, date, caption in three languages
  - Uploads are resized and their location data is removed.
- [x] TASK-013 Settings: term of office and legal data
  - The term changes everywhere from one field.
  - wp-admin shows a warning while legal data is missing.
- [x] TASK-014 "Impor isi awal" button
  - Imports the text in three languages, board, departments and the gallery photos.
  - A second run changes and duplicates nothing.
- [x] TASK-015 Settings: the links to Instagram, YouTube and Substack
  - The three links are set in wp-admin, in the settings of `mude-core`, instead of being written in the theme.
  - The current links are the default values, so the site looks the same after the update.
  - One change applies everywhere in all three languages: the "Berita" menu item, the channel buttons and cards, the footer and the contact page. This includes pages that are already imported.
  - The account name shown next to a link (such as `@pcim_jermanraya`) matches the link.
  - The theme still works without the plugin.
  - Status: built on 2026-12-29 and checked separately. Imported pages keep the default links in their content; the theme replaces them when a page is shown. The editor of the home and contact pages can still show the defaults.

## Phase 3: Theme `mude`

- [x] TASK-020 Base: header, footer, menu, language switcher, self-hosted fonts
- [x] TASK-021 Locked patterns for the text sections
- [x] TASK-022 The nine pages, matched to the prototype
- [x] TASK-023 Gallery with "load more" and photo popup
- [x] TASK-024 Simple article template and a 404 page in three languages
- [x] TASK-025 Language URLs, translated slugs, no language cookie and no automatic redirect
- [ ] TASK-026 Theme thumbnail: a screenshot of the home page
  - `wp-content/themes/mude/screenshot.png` shows the home page, 1200×900 pixels.
  - wp-admin, Appearance → Themes, shows it instead of an empty thumbnail.
  - `dist/mude.zip` contains it.
  - Status: not started.

## Phase 4: Verification and launch

- [x] TASK-030 Run `docs/TEST_PLAN.md` in Docker
  - Status: passed on 2026-12-29. Every checklist item passed on a clean install from the ZIP files with the imported content. The first run found one defect and two outdated tests; all three are fixed. All suites ran again, and the ones affected by the last theme change ran once more (see `docs/MEMORY.md` for the site state each suite needs).
- [ ] TASK-031 Test on a copy of the site in Docker
  - Status: open. The cutover, rollback and second try passed on 2026-12-29 on a stand-in made from the public pages (`bin/salinan.sh`, `tests/salinan`). The task itself needs a copy of the real site: it needs a backup from the owner.
- [ ] TASK-035 Maintenance mode for the cutover: a small file in `mu-plugins`
  - `wp-content/mu-plugins/maintenance.php` is in the repository.
  - With the file in place, visitors get HTTP status 503 and a message in Indonesian, German and English.
  - A signed-in administrator sees the site as usual and can work in wp-admin.
  - The mode stays on while the theme and plugins change. Deleting the file turns it off.
  - `docs/DEPLOYMENT.md` says when to turn it on and off at the cutover, including the cache.
  - Status: not started. TASK-032 needs it, and file access to the hosting (FTP or file manager).
- [ ] TASK-032 Cutover, following `docs/DEPLOYMENT.md` (owner approval needed)
  - Status: not started. TASK-030, TASK-031 and TASK-035 come first.
- [ ] TASK-033 Turn off GitHub Pages after launch
  - Status: not started. It follows the cutover.
- [ ] TASK-034 Delete the old theme and plugins after 30 days without problems
  - Status: not started. It follows the cutover.

## Owner Actions Before Launch

- [ ] Back up the live site for TASK-031: a database export and the folder `wp-content` (see `docs/DEPLOYMENT.md`)
- [ ] Check whether the hosting plan includes staging
- [ ] Tell the current editors of the site about the replacement
- [ ] Collect the Impressum and privacy data (placeholders are allowed at launch)
- [ ] Choose a backup administrator
