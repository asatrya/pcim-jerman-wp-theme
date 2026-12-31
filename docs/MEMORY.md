# Project Memory

Last updated: 2026-12-31

## Status

- The prototype is complete and published on GitHub Pages.
- The theme `mude` and the plugin `mude-core` are built. The work is committed on the branch `feature/wordpress-conversion`.
- TASK-001 to 003, 010 to 014 and 020 to 025 passed an independent test.
- TASK-030 passed on 2026-12-29 on a clean ZIP install.
- TASK-027 is done, declared by the owner on 2026-12-29. Its independent test that day failed on two defects: block templates could take header and footer away, and the menu links of the data areas were dead. The tester fixed both (PR #3, merged); no independent test of the fixes was completed. The rest passed: the editor looks like the site, the menu "Butir" adds, moves and removes items by mouse, keyboard and touch, a button below each list adds one (mouse and touch only), the server refuses layout changes in page content for Administrators too (ADR-016), and saving without a change keeps the content identical.
- TASK-015 is done: the links to Instagram, YouTube and Substack are settings of `mude-core`. It passed a separate check on 2026-12-29.
- TASK-026 is done: `wp-content/themes/mude/screenshot.png` is the theme thumbnail, made as `docs/DESIGN.md` ("Theme Thumbnail") says. It passed an independent test on 2026-12-30.
- TASK-035 is done: `wp-content/mu-plugins/maintenance.php`, uploaded by hand for the cutover. It passed an independent test and the rehearsal on 2026-12-30. By design, signed-out `admin-ajax.php` and `admin-post.php` requests still run, XML-RPC answers 200 with an empty body, scheduled tasks pause, and static files are served.
- TASK-031 is done, declared by the owner on 2026-12-30. Its cutover, rollback and second try passed on 2026-12-29 on a stand-in, and on a copy restored from a backup of that stand-in. No run on a copy of the real site is recorded, and no backup of the real site is recorded. The live site has only been read.
- The rehearsal corrected `docs/DEPLOYMENT.md`: the written rollback left the new pages public, and Polylang left address rules behind.
- The GitHub workflow `package.yml` runs on pull requests and passed on PR #1.
- TASK-036 is done, declared by the owner on 2026-12-30: `release.yml` creates a draft release for a `v*` tag. On 2026-12-30 the tag `v0.1.0` passed and created a draft with both ZIP files. A failing run has not been seen on GitHub; no independent test.
- TASK-037 is done, declared by the owner on 2026-12-30: `mude-core` has a maintenance switch (ADR-017). Its tests passed on the local site that day; no independent test.
- File names, code and stored keys are English since 2026-12-30 (ADR-018). The tag `v0.1.0` has the old names: data made with a build of it would be lost on an update, so use `v0.2.0` or newer for the real site. Its draft release was deleted on 2026-12-30; the tag stays.
- Version 0.2.0 is released from the tag `v0.2.0`, as a pre-release until the site is live. Before the release, on 2026-12-30, its ZIP files passed the cutover rehearsal on a stand-in; the maintenance setting test passed on the local site with the same source. No run on staging.
- On 2026-12-31 a full backup of the real site (database export and `wp-content`) was made, kept outside git in `.backup/` on the owner's machine with rollback notes. It has not been restored or rehearsed. **Those two files were later overwritten** by the backup made before installing 0.2.1, which shows the state after the cutover. For the state before the cutover, only the one.com backups remain (database of 2026-12-31 03:31); they expire after 14 days and the hosting plan cannot download, keep or restore them to a new database. The old theme, plugins, media and the 36 old pages (as drafts) are in the newer backup, so a rollback by the recorded steps is still possible.
- **The new site is live on `www.muhammadiyah.de` since 2026-12-31** (version 0.2.1 now). Cutover steps 1 to 8 of `docs/DEPLOYMENT.md` passed. The rehearsal on a restored copy was skipped by the owner. A signed-out check found all 27 pages loading. Not done yet: the "After the cutover" list. Keep the old theme and plugins until at least 2027-01-30. On 2026-12-31 the owner had the 37 draft pages (36 old pages and "Muktamar") moved to the Bin, which WordPress empties after 30 days; restore them there before publishing in a rollback.
- Version 0.2.1 (2026-12-31) makes the maintenance switch empty the hosting page cache. It is installed on the live site since 2026-12-31. Checked there: seven pages that were in the one.com cache showed the maintenance notice right after the switch, without clearing the cache by hand. Maintenance mode is on.

## Next Step

1. TASK-032, after the cutover: check that an Editor account can save, run the privacy checks on the live site, turn off GitHub Pages.
2. Fill in the legal data: the public Impressum and privacy pages still show open items.
3. The site icon points to a missing file: set it again under Settings > General.

## Running the Test Suites

- The suites need different site states, which not every file says: `tests/base-theme` needs a site without imported content (on an imported site, 3 tests fail and 1 class is skipped), `tests/languages` and `tests/gallery` need the import, `tests/import` needs a fresh site.
- Use Python 3.10 or newer. With the Python 3.9 of macOS, `tests/article-404` leaves its test posts and must-use plugin behind. `import`, `settings` and `patterns` clean up the same way (not checked).
- `tests/site-copy` needs a copy that `bin/site-copy.sh` has just built. It uses up the copy.
- A front page that lists latest posts (before the import) has no "/page/N/". Polylang adds `post_type=post` to the query of `/de/` and `/en/`, so `inc/fallback.php` reads the post type that the URL asks for, not the query.

## Open Defects

- Editor, TASK-027, minor: screen readers hear the WordPress block names ("Blok: Paragraf"), not the field labels. The list button "Indent" and the "+" inserter are offered but do nothing. On a phone, "＋ Tambah …" is 36px high (the site rule is 44px), and at 320px "Butir" is partly outside the scrolling toolbar. Ctrl/Cmd+X on a selected data area says it was moved to the clipboard, although it stays.
- Photos: an animated PNG keeps only its first frame. A truncated JPEG is accepted, with the missing part blank.
- Photos without Imagick: a PNG about 200000 pixels wide still crashes. A locked `memory_limit` makes answers near the limit vary. The first upload after a restart, and a second large photo in one WP-CLI run, can be rejected.
- Departments: bulk publish gives no reason for a draft. `<` or `>` in the member list merges lines. A very long name is lost without a message. A password-protected entry is still shown.
- Settings: text such as `<mail@example.org>` or `%20` is removed from the fields.
- Channel links: after a link changes, the editor of the home and contact pages can still show the default account name or link. Visitors see the new one.
- Board: a role typed only in Indonesian gets no hint to add German and English. Editors see the legal-data warning, which they cannot fix.
- Languages: the import screen uses English Polylang names, which differ in an Indonesian wp-admin. A drafted front page gives 404 for its language.
- Pages: retyping a link inside running text (Kontak, Sejarah) can remove the link.
- Editor: `[mude_term_of_office]` shows as code inside a text, with no explanation (the owner had the note removed). Only the year box of the home page shows the year. An item added in one language must be added in the other two by hand.
- Without `mude-core`, some texts read "masa khidmat ." and data headings are empty.

## For the Owner to Decide

- Editors can draft, trash or password-protect pages, which gives 404 for visitors.
- Editors can store scripts in page content (WordPress default for Editors).

## Not Tested

- iOS Safari (Xcode is not installed), Safari, Firefox and real devices. The editor was checked in Google Chrome only, the phone as an emulated touch screen (390px, overflow also at 360px and 320px).
- ImageMagick 6, real phone photos and upload time on real hosting.
- The real hosting, its cache, and the old site with JNews, Elementor and GTranslate.
- Maintenance mode on the real hosting. It knows the sign-in page by `SCRIPT_FILENAME`, which the server sets. After the upload, open `/wp-login.php` in a private window, and clear the cache.
- The rehearsal compares the visible text of the old pages, not their look, menus or widgets.
- The wp-admin screens of the rollback and the second try. They ran through code.

## Facts About the Live Site (checked 2026-12-28 from public pages)

- WordPress with the JNews theme, Elementor and GTranslate
- 36 published pages, 103 media files, no published posts
- About 15 pages are empty or hold only leftover text
- Some pages were edited in November 2026, so other people still work on it
- Read on 2026-12-29: WordPress 7.2, PHP 8.5.14, front page ID 104, the address is `www.muhammadiyah.de`, a Varnish cache is in front
- Only 42 of the 103 media files are public
- Read on 2026-12-31 in wp-admin: 36 published pages and 1 draft, upload limit 256 MB, WordPress uses GD although Imagick is installed
- On 2026-12-31 images on the live site answered 404: the media files are in a folder other than `wp-content/uploads`

## Open Items

- Does the hosting plan include staging?
- Current editors still need to be told about the replacement.
- Impressum data: Vorstand names in the register, register court and number, person responsible for the content
- Privacy page: the hosting provider and other missing details
- Backup administrator
- Confirm the translated slugs. Only the slugs of Tentang were agreed. The others are built and can still change

## Do Not Forget

- The repository is public.
- `photos/` holds original photos and stays local.
- A push to `main` deploys the prototype.
- The editor lock uses a WordPress internal filter (`__unstable`), and the item menu replaces the block list of the parent, which the template lock does not check. After a WordPress update, run `tests/patterns/browser_test.js` and `tests/patterns/random_test.js` again. Both passed on WordPress 7.2.
