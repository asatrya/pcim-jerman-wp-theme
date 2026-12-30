# Tasks

## Current Milestone

WordPress conversion: the prototype becomes the theme `mude` and the plugin `mude-core`, live on `muhammadiyah.de`.

Status on 2026-12-30: 22 of 25 tasks are done. A ticked task passed an independent test (TASK-030 is itself the test run; TASK-027, TASK-031, TASK-036 and TASK-037 were closed by the owner, see their status lines). An open task has a status line. The smaller open defects are in `docs/MEMORY.md`. Reasons behind each task are in `docs/DECISIONS.md`.

## Phase 1: Setup

- [x] TASK-001 Move the prototype to `prototype/`
  - The build and the GitHub Pages workflow still work with the new paths.
  - `README.md` shows the new paths.
- [x] TASK-002 Set up local WordPress in Docker with Polylang
  - One documented command starts the site with the theme and plugin mounted.
- [x] TASK-003 Build the theme and plugin ZIP files in GitHub Actions
  - Both ZIP files install through wp-admin on a clean WordPress.
  - Note: the GitHub workflow has not run yet.
- [x] TASK-036 A `v*` tag creates a draft release with both ZIP files
  - The draft holds `mude.zip` and `mude-core.zip`. A person publishes it.
  - No release is created when a check fails or the tag differs from either version.
  - Status: done on 2026-12-30, declared by the owner. Built with local tests of the workflow steps in `tests/package`. On GitHub, the tag `v0.1.0` created a draft with both ZIP files on 2026-12-30; a failing run has not been seen there. No independent test.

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
- [x] TASK-026 Theme thumbnail: a screenshot of the home page
  - `wp-content/themes/mude/screenshot.png` shows the home page, 1200×900 pixels.
  - wp-admin, Appearance → Themes, shows it instead of an empty thumbnail.
  - `dist/mude.zip` contains it.
  - Passed an independent test on 2026-12-30, including an upload of `dist/mude.zip` to a fresh WordPress. The image was then retaken so that no line of text is cut, and the new file passed again (without a second upload).
- [x] TASK-027 User-friendly page editing: the content is visible as on the site, and only content can change (ADR-015)
  - Problem: the editor shows a page (example: Sejarah / History) as plain unstyled text. It does not look like the site, and it does not show what can be edited. The theme loads no editor styles, the title appears twice, and the theme blocks are dashed boxes. The structure lock does not apply to administrators. Nobody but an administrator can add an item.
  - First step: choose the tool. The block editor may stay if it meets every point below. Otherwise build a form per page with a live preview, with fields that come from the content of the page.
  - Opening one of the nine pages in wp-admin shows its content at once with the real theme styles, in all three languages. A change is visible while typing, before saving.
  - It is clear what can be edited. Every field or editable area has a clear Indonesian label, and the rest does not look editable.
  - Items can be added, removed and moved inside their own section. Examples: an event in Sejarah (year, heading, text), an explanation with heading and text, a line in a list, a card, a paragraph.
  - A new item starts with the same empty fields and the same design as the other items of its section. The page still looks right on phone and desktop with more or fewer items.
  - The layout cannot change, for administrators too: no new, removed or moved sections, no other kinds of blocks, no change of heading level, colour or size. The server allows a change of items and still refuses a change of layout.
  - Links and simple formatting inside a text survive editing.
  - Areas filled from other menus (board, departments, gallery, legal data) are visible, with a link to the menu that edits them.
  - Saving without a change leaves the page content identical. Existing pages need no new import, and revisions still work.
  - Editing works with the keyboard and on a phone.
  - `docs/TEST_PLAN.md` ("Editing as an Editor"), `docs/ARCHITECTURE.md` ("Locked Pages"), `docs/DESIGN.md` ("Editing") and the `tests/patterns` suites match the new rules.
  - Status: done on 2026-12-29, declared by the owner. The independent test that day failed on two points: an Administrator could create a block template from a page's editor, which let a locked page lose header, menu and footer; and the "Buka menu …" links of the data areas could not be clicked. The tester fixed both and added a test for each (merged in PR #3). No independent test of those two fixes was completed. The block editor stays (ADR-016). The owner approved the design of the editing screen, and after trying it asked for an add button below each list.

## Phase 4: Verification and launch

- [x] TASK-030 Run `docs/TEST_PLAN.md` in Docker
  - Status: passed on 2026-12-29. Every checklist item passed on a clean install from the ZIP files with the imported content. The first run found one defect and two outdated tests; all three are fixed. All suites ran again, and the ones affected by the last theme change ran once more (see `docs/MEMORY.md` for the site state each suite needs).
- [x] TASK-031 Test on a copy of the site in Docker
  - Status: done on 2026-12-30, declared by the owner. The cutover, rollback and second try passed on 2026-12-29 on a stand-in made from the public pages (`bin/site-copy.sh`, `tests/site-copy`). No run on a copy of the real site is recorded.
- [x] TASK-035 Maintenance mode for the cutover: a small file in `mu-plugins`
  - `wp-content/mu-plugins/maintenance.php` is in the repository.
  - With the file in place, visitors get HTTP status 503 and a message in Indonesian, German and English.
  - A signed-in administrator sees the site as usual and can work in wp-admin.
  - The mode stays on while the theme and plugins change. Deleting the file turns it off.
  - `docs/DEPLOYMENT.md` says when to turn it on and off at the cutover, including the cache.
  - Passed an independent test on 2026-12-30, after one fix: an address with a line break got past the sign-in exemption. Not tested on the real hosting.
- [x] TASK-037 Maintenance mode as a setting in wp-admin (ADR-017)
  - An Administrator turns it on and off under Settings > Mode pemeliharaan.
  - While it is on, visitors are redirected to a notice in three languages with status 503.
  - Administrators can still sign in, use the site and edit content.
  - Status: done on 2026-12-30, declared by the owner. `tests/maintenance/test_setting.py` passed on the local site. No independent test.
- [ ] TASK-032 Cutover, following `docs/DEPLOYMENT.md` (owner approval needed)
  - Status: not started. It needs a full backup first (`docs/DEPLOYMENT.md`) and file access to the hosting (SFTP or file manager) for `maintenance.php`.
- [ ] TASK-033 Turn off GitHub Pages after launch
  - Status: not started. It follows the cutover.
- [ ] TASK-034 Delete the old theme and plugins after 30 days without problems
  - Status: not started. It follows the cutover.

## Owner Actions Before Launch

- [ ] Back up the live site before the cutover: a database export and the folder `wp-content` (see `docs/DEPLOYMENT.md`)
- [ ] Check whether the hosting plan includes staging
- [ ] Tell the current editors of the site about the replacement
- [ ] Collect the Impressum and privacy data (placeholders are allowed at launch)
- [ ] Choose a backup administrator
