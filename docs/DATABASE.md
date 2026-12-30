# Content Model

WordPress uses its own MySQL or MariaDB database. The plugin uses standard WordPress storage (content types, metadata, options) and adds no tables.

A "Text" below is a text in three languages: `['id' => ..., 'de' => ..., 'en' => ...]`.

| Data | Stored as | Fields |
|---|---|---|
| Board member | content type `mude_board_member` | title = name; featured image = photo; `mude_positions` = list of `{group, role (Text)}`, `group` is `chair`, `executive` or `adviser`; menu order |
| Department | content type `mude_department` | `mude_name` (Text), `mude_chair`, `mude_members`; menu order |
| Gallery photo | content type `mude_photo` | featured image; `mude_date`; `mude_caption` (Text) |
| Settings | option `mude_settings` | `instagram`, `youtube`, `substack` (links), `term_of_office`, `board_members`, `register_court`, `register_number`, `content_responsible`, `privacy` (Text) |
| Maintenance mode | option `mude_maintenance` | `1` on, `0` or missing off |
| Page identity | page meta `mude_page_key` (protected) | which of the nine pages it is (`home`, `about`, `foundations`, `history`, `board`, `programme`, `contact`, `legal-notice`, `privacy`); the menu and the locked layout depend on it |
| Import record | option `mude_import`, meta `mude_import` | see "Import record" |

The theme reads data only through `mude_core_board()`, `mude_core_leadership()`, `mude_core_departments()`, `mude_core_photos()`, `mude_core_settings()` and `mude_core_term()`.

## Board member

- Name, entered once for all languages
- One or more roles, each in three languages
- Group: Vorsitzender, Pimpinan harian or Penasehat. One person can be in several groups
- Photo, optional
- Order

The home page shows every Vorsitzender and Pimpinan harian once, with all their roles.

## Department (Majelis)

- Name in three languages
- Chair, optional
- Members, optional
- Order

## Gallery photo

- Image
- Date; the newest photo comes first
- Caption in three languages

## Settings

- Term of office, for example 2025–2027, used on every page that shows it
- Legal data: Vorstand names, register court and number, person responsible for the content, privacy details

## Pages

Normal WordPress pages with one version per language, linked by Polylang.

## Import record

The option `mude_import` (not autoloaded) maps a stable key to a post ID, or 0 for a step without a post. Keys: `page:<page key>:<language>`, `translation:<page key>`, `front-page`, `term-of-office`, `member:<name>`, `department:<Indonesian name>`, `photo:<file>`, `done`. Imported posts and attachments carry the key in meta `mude_import`; an imported image carries `attachment:<file>`. Do not delete the option, or deleted entries can be imported again.

The seed data is `mude-core/data/seed.json`, made by `python3 bin/seed-data.py`. The photos are in `prototype/gallery/`, and `bin/package.sh` adds them to the plugin ZIP.

## Rules

- Keep only the current board. There is no archive by term.
- The import never overwrites or duplicates existing entries.
- Removing or deactivating the plugin must not delete data without a clear choice by the administrator.
- Pages of the old site become drafts. They are not deleted.

## Backup

Make a full backup of files and database before the cutover. See `docs/DEPLOYMENT.md`.
