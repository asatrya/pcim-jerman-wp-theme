# Product Requirements

## Product

WordPress website of Muhammadiyah Deutschland e.V. (PCIM Jerman).

## Problem

The approved design exists only as a static prototype. Every change to the board, departments, gallery or text needs a code edit, a build and a push. The live site at `muhammadiyah.de` still uses another theme, and many of its pages are empty.

## Users

- **Visitors**: members, sympathisers and the public, reading Indonesian, German or English
- **Editors**: board members without technical skills
- **Administrator**: the site owner, plus one backup

## Goal

Visitors see the prototype design on `muhammadiyah.de`. Editors keep the content current without code and without breaking the layout.

## In Scope

- The nine prototype pages: Beranda, Tentang, Landasan, Sejarah, Pengurus, Program & Galeri, Kontak, Impressum, Privasi
- Three languages, each with its own URLs
- wp-admin screens for board, departments, gallery, term of office and legal data
- Editing of page text inside a locked layout
- One-time import of the prototype content
- A simple article template, as a fallback only
- A 404 page in three languages

## Out of Scope

- Design or text changes compared with the prototype, except those listed below
- News on the site: "Berita" links to Substack
- Content of the old site, including Anggaran Dasar, Anggaran Rumah Tangga and Sang Surya
- Redirects from old URLs
- An archive of earlier boards
- Contact forms, comments and visitor accounts
- Automatic deployment to the server

## Agreed Differences From the Prototype

- Real URLs replace the hash navigation.
- Fonts come from our own server, not Google Fonts.
- The site does not remember the chosen language. The URL decides it.
- A board card without a photo shows the emblem, without the text "Area foto".
- The footer note "Prototype desain..." is removed.
- The privacy text no longer says that the language choice is stored in the browser.

## Acceptance Criteria

1. All nine pages match the prototype on phone and desktop, in three languages.
2. An Editor account can change text, board and photos without breaking the layout.
3. The site makes no requests to Google Fonts or GTranslate.

## Open Items

See `docs/MEMORY.md`.
