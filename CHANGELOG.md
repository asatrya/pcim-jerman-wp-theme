# Changelog

## [Unreleased]

## [0.2.1] - 2026-12-31

### Fixed

- Switching maintenance mode in wp-admin now empties the hosting page cache (Varnish), so visitors no longer keep getting cached pages. If the cache cannot be emptied, wp-admin says so.

## [0.2.0] - 2026-12-30

The first published release of the theme and the plugin. It replaces the draft `v0.1.0`, which was never published.

### Added

- Project context documents and the accepted decisions for the WordPress conversion.
- Theme `mude`: header, footer, nine pages in Indonesian, German and English, gallery popup, article and 404 pages.
- Plugin `mude-core`: board members, departments, gallery, settings and the initial import.
- Local WordPress in Docker (`bin/start.sh`), ZIP packages (`bin/package.sh`) and a GitHub Actions workflow.
- A copy of the live site in Docker (`bin/site-copy.sh`) and a rehearsal of the cutover and rollback.
- Settings for the links to Instagram, YouTube and Substack.
- Maintenance mode for the cutover: a must-use plugin that shows visitors a notice in three languages.
- A `v*` tag creates a draft GitHub release with both ZIP files.
- Maintenance mode that an Administrator switches in wp-admin, under Settings.
- Page editing that looks like the site, with a button and a menu to add items, and the menu to move and remove them. The layout is locked for every user.

### Changed

- File names, code and stored keys are English. Nothing released held data under the old names, so there is no migration (ADR-018).
- The prototype moved to `prototype/`.

For the prototype, see the Git history.
