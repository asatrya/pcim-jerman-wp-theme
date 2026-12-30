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
wp-content/mu-plugins/        maintenance.php, uploaded by hand only for the cutover (daily use: Settings > Mode pemeliharaan in mude-core)
prototype/                    src/, gallery/ and build output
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

- A page with the meta `mude_page_key` has a locked layout for every user, Administrators too.
- An **item** is a block that may repeat inside its section: a list line, an event, an explanation, a card, a contact or a paragraph. The table `MUDE_ITEMS` in `inc/lock.php` names them. The editor gets the same table, so both sides agree. Everything else is layout.
- The editor (`assets/js/lock.js`) lets no block be inserted, and the template lock stops removing and moving. The menu "Butir" in the block toolbar adds, moves and removes an item, and the button below a list adds one at its end. There is no other way. A new item is a copy of the selected or the last one without its text. The last item of a run stays.
- The server compares the new content with the stored one on every save by a signed-in user (`wp_insert_post`). The block names, settings and wrapper markup must be equal. Each item must have the shape of an item at the same place. It may also match the page pattern, so that a revision can bring an item back. A text may hold only the formats of `MUDE_FORMAT`. The editor removes other markup as it appears: a browser adds some when a deletion crosses a part of a text that the site shows on its own line. Cron and WP-CLI without a user are not checked.
- The editor shows the page with `assets/css/mude.css` and `assets/css/editor.css` (`inc/editor.php`). Elements that the server renders for a class, such as `ul` or `time`, are set the same way in the editor.
- Data areas are server-rendered blocks `mude/*`. The editor shows their HTML in the language of the page, with a link to the menu that fills them. Links that must not be lost are the block `mude/page-link`.
- The note with that link is the element of the block, and a data area has the editing mode `contentOnly`. WordPress makes a `disabled` block `inert`, and a link inside it does nothing. The HTML of the area stands beside the note and is `inert`.
- The theme removes the support for block templates that `theme.json` brings. A template made in the editor of a page would replace `page.php`, and with it the header, the menu and the footer. The server check of the content does not cover that.

## Channel Links

- The links to Instagram, YouTube and Substack are settings of `mude-core`. The theme holds the same defaults (`MUDE_DEFAULT_CHANNELS`) and works without the plugin.
- The account name is not stored. It comes from the link, so the two cannot differ.
- Imported pages keep the default links in their content. The theme replaces them when a page is shown (`mude_channel_links`), so no page needs a new import. A link to any other address stays as written.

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

- Local: WordPress in Docker, `bin/start.sh`
- Staging: the hosting provider's staging, or a site copy in Docker
- Production: `muhammadiyah.de`
- Prototype: GitHub Pages, until launch
