# Architecture

The theme and the plugin exist in this repository. The live site still runs the old theme.

## Overview

```text
Visitor
  |
  v
WordPress
  |- Theme mude         layout, styles, fonts, templates, locked patterns
  |- Plugin mude-core   board, departments, gallery, settings, import
  `- Polylang (free)    languages, URLs, linked translations
```

## Folders

```text
wp-content/themes/mude/       patterns/, inc/, assets/
wp-content/plugins/mude-core/ includes/, admin/, data/
prototype/                    src/, galeri/ and build output
bin/                          local site, packages, checks
docs/
tests/
```

## Responsibilities

| Part | Owns | Does not own |
|---|---|---|
| Theme `mude` | Header, footer, page templates, CSS, fonts, patterns, menu and gallery scripts | Data |
| Plugin `mude-core` | Structured data, its admin forms, settings, import, hiding user accounts from visitors | Page design |
| Block editor | Text of the pages | Layout, which is locked |
| Polylang | Language of a page and its translations, language URLs | Translations of the structured data |

The content stays available when the theme is replaced, because the plugin owns it.

## Languages and URLs

- Indonesian is the default at `/`. German is at `/de/`, English at `/en/`.
- Slugs are translated: `/tentang/`, `/de/ueber-uns/`, `/en/about-us/`.
- Each page has one version per language, linked through Polylang.
- A missing translation leads to the home page of that language.
- The URL alone decides the language: no cookie, no browser detection.

## Content Flow

1. The import reads the prototype content once and creates pages and data.
2. From then on, WordPress is the source of truth. The prototype is only a visual reference.
3. Theme templates read the structured data through functions of the plugin.

## Locked Pages

- A page with the meta `mude_kunci` has a locked layout for every user who is not an Administrator.
- The editor script `assets/js/blok.js` prevents a change first: on a locked page no block can be inserted. The template lock stops removing and moving.
- The server refuses a change of the block structure on every save by a signed-in non-Administrator (`wp_insert_post`). Cron and WP-CLI without a user are not checked.
- Data areas are server-rendered blocks `mude/*`. Links that must not be lost are the block `mude/tautan`.

## Channel Links

- The links to Instagram, YouTube and Substack are settings of `mude-core`. The theme holds the same defaults (`MUDE_KANAL_AWAL`) and works without the plugin.
- The account name is not stored. It comes from the link, so the two cannot differ.
- Imported pages keep the default links in their content. The theme replaces them when a page is shown (`mude_tautan_kanal`), so no page needs a new import. A link to any other address stays as written.

## Old and Unknown URLs

`inc/fallback.php` answers 404 for archives, author pages, search, feeds, attachment pages and wrong language prefixes. It also stops every redirect on a 404.

## Missing Data

| Case | Result |
|---|---|
| Legal data empty | "Belum diisi" on the page, warning in wp-admin |
| Department without chair | "Belum diisi" |
| Department without members | Members are left out |
| Board member without photo | Emblem on the card |
| Plugin or Polylang inactive | The page still loads, without the missing part |

## Environments

- Local: WordPress in Docker, `bin/mulai.sh`
- Staging: the hosting provider's staging, or a site copy in Docker
- Production: `muhammadiyah.de`
- Prototype: GitHub Pages, until launch
