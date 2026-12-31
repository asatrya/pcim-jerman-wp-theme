# Test Plan

Everything runs in local Docker before the ZIP files are handed over, then again on staging. Automated tests are in `tests/`; each file names its command at the top. Two need no running site: `python3 tests/prototype/test_build.py` and `python3 tests/package/test_package.py`.

## Visual Match

Compare each of the nine pages with the prototype, in Indonesian, German and English, at 375px, 768px and 1440px.

- [ ] Beranda
- [ ] Tentang
- [ ] Landasan
- [ ] Sejarah
- [ ] Pengurus
- [ ] Program & Galeri
- [ ] Kontak
- [ ] Impressum
- [ ] Privasi

The agreed differences are listed in `docs/PRD.md`.

## Languages

- [ ] Language buttons lead to the same page in the other language
- [ ] A missing translation leads to the home page of that language
- [ ] Slugs, page titles, menu and `lang` value are correct
- [ ] No language cookie and no automatic redirect

## Editing as an Editor

- [ ] Open a page: it looks as on the site, and each text that can change has a dashed outline and a label
- [ ] Change text on a page; the layout cannot be changed, also as Administrator
- [ ] With the menu "Butir": add, move and remove an event, a card and a paragraph; save; check the page on phone and desktop
- [ ] The button "＋ Tambah …" below a list adds an item at its end, on desktop and on a phone
- [ ] Do the same with the keyboard only (Alt+F10 opens the toolbar)
- [ ] A link and bold text stay after a change of the words around them
- [ ] A data area names its menu, and the link opens it: by click, by tap on a phone, and by keyboard (arrow keys, then Enter)
- [ ] As Administrator, the page sidebar offers no template, neither to choose nor to make
- [ ] Add, change, reorder and remove a board member
- [ ] Change a department, with and without chair and members
- [ ] Add a gallery photo; it appears in date order
- [ ] Theme, plugin and settings screens are not available

## Data

- [ ] A new term of office appears on every page that shows it
- [ ] A new channel link appears everywhere it is shown, in all three languages, with its account name
- [ ] Empty legal data shows "Belum diisi" and the admin warning
- [ ] The import fills an empty site
- [ ] A second import changes and duplicates nothing
- [ ] Data survives a switch to another theme

## Behaviour

- [ ] Mobile menu, gallery "load more" and photo popup work with mouse, touch and keyboard
- [ ] "Berita" and the channel links open the right addresses
- [ ] Old URLs and unknown URLs return status 404 with the three-language page
- [ ] The site loads without a fatal error when the plugin or Polylang is inactive
- [ ] With `maintenance.php` in place, visitors and Editors get 503 in three languages and an Administrator works as usual (`tests/maintenance/test_maintenance.py`)
- [ ] With **Settings > Mode pemeliharaan** on, visitors and Editors are sent to the notice and an Administrator edits as usual (`tests/maintenance/test_setting.py`)
- [ ] On the hosting, switching maintenance mode takes effect for a signed-out visitor at once, on a page that was already cached, without clearing the cache by hand

## Privacy

- [ ] No requests to Google Fonts, GTranslate or other domains
- [ ] The checks in `docs/SECURITY.md` pass
