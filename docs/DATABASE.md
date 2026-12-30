# Content Model

WordPress uses its own MySQL or MariaDB database. The plugin uses standard WordPress storage (content types, metadata, options) and adds no tables.

A "Teks" below is a text in three languages: `['id' => ..., 'de' => ..., 'en' => ...]`.

| Data | Stored as | Fields |
|---|---|---|
| Board member | content type `mude_pengurus` | title = name; featured image = photo; `mude_jabatan` = list of `{kelompok, jabatan (Teks)}`, `kelompok` is `vorsitzender`, `harian` or `penasehat`; menu order |
| Department | content type `mude_majelis` | `mude_nama` (Teks), `mude_ketua`, `mude_anggota`; menu order |
| Gallery photo | content type `mude_foto` | featured image; `mude_tanggal`; `mude_keterangan` (Teks) |
| Settings | option `mude_pengaturan` | `instagram`, `youtube`, `substack` (links), `masa_khidmat`, `vorstand`, `register_pengadilan`, `register_nomor`, `penanggung_jawab`, `privasi` (Teks) |
| Maintenance mode | option `mude_maintenance` | `1` on, `0` or missing off |
| Page identity | page meta `mude_kunci` (protected) | which of the nine pages it is; the menu and the locked layout depend on it |
| Import record | option `mude_impor`, meta `mude_impor` | see "Import record" |

The theme reads data only through `mude_core_pengurus()`, `mude_core_pimpinan()`, `mude_core_majelis()`, `mude_core_foto()`, `mude_core_pengaturan()` and `mude_core_masa_khidmat()`.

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

The option `mude_impor` (not autoloaded) maps a stable key to a post ID, or 0 for a step without a post. Keys: `halaman:<kunci>:<bahasa>`, `terjemahan:<kunci>`, `beranda-depan`, `masa-khidmat`, `pengurus:<nama>`, `majelis:<nama id>`, `foto:<berkas>`, `selesai`. Imported posts and attachments carry the key in meta `mude_impor`. Do not delete the option, or deleted entries can be imported again.

The seed data is `mude-core/data/awal.json`, made by `python3 bin/data-awal.py`. The photos are in `prototype/galeri/`, and `bin/paket.sh` adds them to the plugin ZIP.

## Rules

- Keep only the current board. There is no archive by term.
- The import never overwrites or duplicates existing entries.
- Removing or deactivating the plugin must not delete data without a clear choice by the administrator.
- Pages of the old site become drafts. They are not deleted.

## Backup

Make a full backup of files and database before the cutover. See `docs/DEPLOYMENT.md`.
