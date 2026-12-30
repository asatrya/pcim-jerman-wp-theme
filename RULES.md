# Development Rules

## General

- Follow the WordPress coding standards for PHP, CSS and JavaScript.
- Use WordPress core functions before writing your own or adding a dependency.
- Make the smallest complete change. Do not edit unrelated files.
- Record structural decisions in `docs/DECISIONS.md`.

## Names

- File names, folder names and code (identifiers, stored keys, URL parameters, comments) are in English. Text that people read follows the language rules below.
- Public addresses (page slugs, and `#beranda` and similar in the prototype) are text that people read: keep their language.

## Theme `mude`

- Holds layout, styles, fonts, templates, block patterns and small front-end scripts.
- Registers no content types and stores no data.
- Must not cause a fatal error when `mude-core` or Polylang is inactive.
- Follow `docs/DESIGN.md`. Reuse the prototype CSS instead of restyling.
- Lock the pattern structure so editors can change text but not layout.

## Plugin `mude-core`

- Holds the board, departments, gallery, term of office, legal data and the initial import.
- Contains no page layout or design.
- Admin interface text is in Indonesian.
- The import must be safe to run again: it never overwrites existing content.

## Languages

- Every visitor-facing text exists in Indonesian, German and English.
- Use the existing translations in `prototype/src/translations.py` and `prototype/src/gallery.py`.
- Never mix languages on a page. When a translation is missing, link to the home page of that language.

## Content

- Never invent legal data, names or register numbers. Show "Belum diisi" and its translations.
- After the initial import, WordPress is the source of truth for content.

## Security

- Check capability and nonce on every admin write. Sanitize input and escape output.
- See `docs/SECURITY.md`.

## Git

- Work on a branch, not on `main`: a push to `main` deploys the prototype.
- Use short messages with a prefix, as in the history: `feat:`, `fix:`, `docs:`, `chore:`, `ci:`.
- Review the diff before committing.
