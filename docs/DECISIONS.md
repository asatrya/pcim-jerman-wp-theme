# Decisions

ADR-001 to ADR-014 were accepted by the owner on 2026-12-28, in a planning session for the WordPress conversion. Later decisions carry their own date. Add new ones at the end. To change one, add a new decision that replaces it.

## ADR-001: Replace the current theme on muhammadiyah.de

Status: Accepted

**Context:** The association already runs WordPress there with JNews, Elementor and GTranslate.

**Decision:** The new theme replaces JNews on the existing installation. It is built and tested locally first, then on staging.

**Alternatives:**

- New WordPress installation: a second site to maintain and a domain move

**Consequences:** The domain and hosting stay. The old setup must be retired carefully.

**Revisit when:** The hosting cannot run the theme.

## ADR-002: Editors change content, the design stays locked

Status: Accepted

**Context:** The prototype needs a code change for every edit. Editors are not technical.

**Decision:** Editors change routine data and page text in wp-admin. Layout and design stay in code.

**Alternatives:**

- Code only: little gain over GitHub Pages
- Free layout editing: the design breaks easily

**Consequences:** Layout changes need a developer.

**Revisit when:** Editors regularly need new page layouts.

## ADR-003: Match the prototype 1:1

Status: Accepted

**Context:** The design and text are already approved.

**Decision:** Convert without redesign. Only technical changes are allowed: real URLs and self-hosted fonts. The resulting small differences are listed in `docs/PRD.md`.

**Alternatives:**

- Redesign during the conversion: no fixed reference to test against

**Consequences:** Design wishes wait until after launch.

**Revisit when:** The site is live.

## ADR-004: Hybrid theme

Status: Accepted

**Context:** The layout must be locked, the text editable, and the header and footer translated.

**Decision:** PHP templates for header, footer and layout. The block editor with locked patterns for page text.

**Alternatives:**

- Full block theme: translating template parts [needs Polylang Pro](https://polylang.pro/doc/site-editor/)
- Elementor: the design is easy to change by accident, and the site depends on the plugin

**Consequences:** Header and footer changes need code.

**Revisit when:** Polylang Pro is bought, or editors need the Site Editor.

## ADR-005: Polylang free, with a URL per language

Status: Accepted

**Context:** The prototype swaps text in the browser, so search engines see one URL. Reviewed translations exist.

**Decision:** Indonesian at `/`, German at `/de/`, English at `/en/`, with translated slugs. A missing translation leads to that language's home page. The URL alone decides the language: no cookie and no automatic redirect.

**Alternatives:**

- GTranslate: machine translation instead of the reviewed text
- German as default: only better if the main audience is the German public

**Consequences:** Each page has three versions to maintain. The site does not remember the visitor's language.

**Revisit when:** The main audience changes, or a needed feature exists only in Polylang Pro.

## ADR-006: Structured data in the plugin mude-core

Status: Accepted

**Context:** Board, departments and gallery must survive a later theme change.

**Decision:** A small companion plugin holds this data and its forms, plus the term of office and legal data. No ACF Pro. Only the current board is kept; the term is one setting.

**Alternatives:**

- Data in the theme: lost from view when the theme changes
- ACF Pro: a paid dependency

**Consequences:** We maintain our own forms. There is no history of earlier boards.

**Revisit when:** The association wants an archive of boards.

## ADR-007: News stays on Substack

Status: Accepted

**Context:** The newsletter already runs on Substack.

**Decision:** "Berita" links to Substack. The theme has only a simple article template as a fallback.

**Alternatives:**

- News in WordPress: a second channel to maintain

**Consequences:** News articles do not bring visitors directly to the site.

**Revisit when:** The association wants to publish articles on its own site.

## ADR-008: Old pages become drafts and old URLs return 404

Status: Accepted

**Context:** The old site has 36 pages, many of them empty.

**Decision:** All old pages become drafts, including Anggaran Dasar, Anggaran Rumah Tangga and Sang Surya. Nothing is deleted. Old URLs are not redirected.

**Alternatives:**

- 301 redirects to matching pages: recommended at first, declined by the owner
- Keep the unique documents online: declined by the owner

**Consequences:** Old links and search results stop working. The content can be restored from the drafts.

**Revisit when:** Visitors or partners miss old pages after launch.

## ADR-009: Placeholders for missing legal data

Status: Accepted

**Context:** Impressum and privacy data are incomplete.

**Decision:** The site may launch with placeholders. They read "Belum diisi", never a value that looks real, and wp-admin shows a warning.

**Alternatives:**

- Block the launch until the data is complete: declined by the owner

**Consequences:** The launch does not wait for the data. An incomplete Impressum is a legal risk in Germany.

**Revisit when:** The data is available: fill it in at once.

## ADR-010: One-time import, then WordPress owns the content

Status: Accepted

**Context:** The text in three languages, the board data and 34 photos already exist in the prototype.

**Decision:** The button "Impor isi awal" imports them. It never overwrites existing content. Afterwards WordPress is the source of truth.

**Alternatives:**

- Manual entry: slow and prone to errors
- Keep syncing from the repository: would overwrite the editors' work

**Consequences:** Later changes in the prototype do not reach the site.

**Revisit when:** None expected.

## ADR-011: Manual ZIP deployment and staged cutover

Status: Accepted

**Context:** Updates will be rare, and the repository is public.

**Decision:** GitHub Actions builds ZIP files and the administrator uploads them. Order: Docker, backup, staging or a site copy in Docker, owner approval, live. The old theme and plugins are deleted after 30 days without problems.

**Alternatives:**

- Automatic SFTP deployment: needs server access stored in GitHub

**Consequences:** Each release needs a manual step.

**Revisit when:** Updates become frequent.

## ADR-012: Editor role for the board

Status: Accepted

**Context:** Several board members will edit the site.

**Decision:** Board members are Editors. Only the owner and one backup are Administrators.

**Alternatives:**

- Administrator for everyone: too many people could break the site

**Consequences:** Theme, plugin and settings changes go through the administrators.

**Revisit when:** The responsibilities change.

## ADR-013: No blurring or consent checkbox for new photos

Status: Accepted

**Context:** Faces in the existing gallery photos are blurred.

**Decision:** New photos do not have to be blurred and the form has no consent checkbox. Existing photos keep the blurred versions. Resizing and removing location data are automatic.

**Alternatives:**

- Required checkbox for blurring or consent: declined by the owner

**Consequences:** Uploading is simple. The uploader is responsible for permission from the people shown.

**Revisit when:** Someone objects to a photo.

## ADR-014: Keep one repository, prototype as reference

Status: Accepted

**Context:** The repository is already named `pcim-jerman-wp-theme`.

**Decision:** Theme and plugin go into `wp-content/`, the prototype moves to `prototype/`. GitHub Pages stays on until launch and is then turned off.

**Alternatives:**

- Separate repository: splits the reference from the code

**Consequences:** The build and workflow paths change with the move.

**Revisit when:** The theme or plugin is used by another site.

## ADR-015: Editors may add items, and the block editor is optional

Status: Accepted on 2026-12-29. Changes ADR-002 and ADR-004; the rest of both stays.

**Context:** The block editor shows a page as plain text, without the look of the site. The lock allows a change of text only, so a new event in Sejarah needs a developer.

**Decision:** Editors can add and remove items inside a section, such as an event or an explanation. The layout stays locked. The block editor may stay if the layout cannot be changed there and the content is directly visible as on the site. If it cannot do that, another editing screen replaces it for page text.

**Alternatives:**

- Text changes only: a developer is needed for every new item

**Consequences:** The lock must tell items from layout, in the editor and on the server. Each language is its own page, so an item added in one language must be added in the other two by hand.

**Revisit when:** Editors need new sections or page layouts.

## ADR-016: The block editor stays, with an item menu

Status: Accepted on 2026-12-29. Carries out ADR-015. The owner approved the design of the editing screen.

**Context:** ADR-015 allows the block editor only if the content looks as on the site and the layout cannot change.

**Decision:** Keep the block editor. Load the site styles into it. One table names the blocks that are items. The editor offers add, move and remove for them in a toolbar menu, and a button below each list adds one. The server checks the same table on every save.

**Alternatives:**

- A form per page with a live preview: it needs its own editing screen, saving, revisions and link editing
- Loosening the template lock for item containers: WordPress then offers every block type and design control there

**Consequences:** The editor code depends on how WordPress draws blocks and on a `__unstable` filter. Run the `tests/patterns` suites after a WordPress update. A new kind of repeating block needs a line in `MUDE_ITEMS`.

**Revisit when:** A WordPress update breaks the item menu, or Editors need new sections.

## ADR-017: Maintenance mode as a setting in mude-core

**Date:** 2026-12-30

**Context:** The file in `mu-plugins` needs file access to the hosting. The owner wants to turn maintenance mode on in wp-admin, keep visitors out, and still sign in and edit.

**Decision:** `mude-core` has a switch under Settings > Mode pemeliharaan. Visitors are redirected to a notice that answers 503. Only Administrators pass. The file stays for the cutover and rollback, when the plugin may not be active.

**Consequences:** Editors cannot work during maintenance. The mode ends when the plugin is deactivated. `admin-ajax.php`, `admin-post.php`, XML-RPC, comment submission and uploaded files are not blocked. Changing the switch sends one `PURGE` request to the site's own address, which empties the Varnish cache of one.com. It depends on the headers that the one.com plugin uses, not on its code.

## ADR-018: English names for files, code and stored keys, without migration

**Date:** 2026-12-30

**Context:** The owner wants file names and code in English (`RULES.md`, "Names"). Older code used Indonesian names, also for stored keys: content types, post meta, options, the shortcode, block names and admin page slugs. No real site held this data: release `v0.1.0` was an unpublished draft that nobody had downloaded, and `muhammadiyah.de` still ran the old theme without `mude` or `mude-core`.

**Decision:** Rename everything, stored keys included, with no migration code. Text that people read keeps its language. Public addresses stay as they are: the page slugs and the addresses inside the prototype (`#beranda`, `data-page`).

**Consequences:** A test site filled with an earlier build loses its imported content in the new build; delete it (`docker compose down --volumes`) and set it up again. A link to one department now ends in `#department-N` instead of `#majelis-N`. After the first release on a real site, renaming a stored key needs a migration.
