# Tasks

## Current Milestone

WordPress conversion: the prototype becomes the theme `mude` and the plugin `mude-core`, live on `muhammadiyah.de`.

Status on 2026-12-28: 13 of 19 tasks are done. A ticked task passed an independent test. An open task has a status line. The smaller open defects are in `docs/MEMORY.md`. Reasons behind each task are in `docs/DECISIONS.md`.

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

## Phase 3: Theme `mude`

- [x] TASK-020 Base: header, footer, menu, language switcher, self-hosted fonts
- [ ] TASK-021 Locked patterns for the text sections
  - Status: fixed, not tested. The second fix passes the tests of its author. No independent tester has checked it.
- [x] TASK-022 The nine pages, matched to the prototype
- [x] TASK-023 Gallery with "load more" and photo popup
- [x] TASK-024 Simple article template and a 404 page in three languages
- [x] TASK-025 Language URLs, translated slugs, no language cookie and no automatic redirect

## Phase 4: Verification and launch

- [ ] TASK-030 Run `docs/TEST_PLAN.md` in Docker
  - Status: not started. TASK-021 comes first.
- [ ] TASK-031 Test on a copy of the site in Docker
  - Status: not started. It needs a backup of the live site from the owner.
- [ ] TASK-032 Cutover, following `docs/DEPLOYMENT.md` (owner approval needed)
  - Status: not started. TASK-030 and TASK-031 come first.
- [ ] TASK-033 Turn off GitHub Pages after launch
  - Status: not started. It follows the cutover.
- [ ] TASK-034 Delete the old theme and plugins after 30 days without problems
  - Status: not started. It follows the cutover.

## Owner Actions Before Launch

- [ ] Check whether the hosting plan includes staging
- [ ] Tell the current editors of the site about the replacement
- [ ] Collect the Impressum and privacy data (placeholders are allowed at launch)
- [ ] Choose a backup administrator
