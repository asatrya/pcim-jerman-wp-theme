# Design

The prototype (`prototype/src/template.html`) is the reference. The values below are taken from it. If they differ, the prototype is right.

## Colours

Only the official palette of the Muhammadiyah brand guideline:

| Token | Value | Token | Value |
|---|---|---|---|
| `--blue` | `#2C368B` | `--yellow` | `#FAED21` |
| `--steel` | `#1D5F82` | `--gold` | `#F4CE2A` |
| `--teal` | `#10816F` | `--amber` | `#F1B12D` |
| `--green` | `#01A54D` | `--orange` | `#EC782E` |
| `--lime` | `#7CB947` | `--red` | `#E8242A` |

Brand colours of outside services are used only for their links: Instagram `#E1306C`, YouTube `#FF0000`, Substack `#FF6719`.

Text is black at 82% opacity, soft text at 64%.

## Typography

- Headings: El Messiri, 600
- Text: Alegreya Sans, 18px, line height 1.55
- Both fonts are served from our own server.
- `h1` 36–60px, `h2` 28–40px, `h3` 23px

## Layout

- Maximum width 1360px, side padding at least 20px
- Section padding 56–100px
- Corner radius 20px for cards and photos, 8px for buttons
- The menu collapses at 1320px. Other breakpoints: 1080, 760, 480, 400 and 350px

## Components

- Sticky header with emblem, menu and language buttons
- Hero with the skyline of German cities
- Coloured page header with the "sign" strip
- Text rows, numbered lists, timeline, chronicle
- Board card with photo area; the emblem alone when there is no photo
- Department block
- Programme panels
- Gallery grid: 14 photos at a time, "Muat lebih banyak" adds 14, popup on click
- Channel cards and the closing channel strip
- Footer

## Theme Thumbnail

`wp-content/themes/mude/screenshot.png` is the image of the theme in Appearance → Themes. It shows the Indonesian home page: a 1600×1200 browser window, saved at 1200×900. The wider window keeps the full menu, which a 1200px window hides behind "Menu", and cuts no line of text at the bottom. Take it again after a visible change to the top of the home page.

## Editing

Editors change text and the items of a section, not the layout. Colours, spacing and order of sections stay in the theme.

The editing screen (approved on 2026-12-29):

- The page looks as on the site. The page title is not repeated above it.
- A dashed blue outline marks each text that can change (white on dark colours). The selected one has a solid outline and an Indonesian label.
- An empty text shows its label in grey.
- The menu "Butir" in the block toolbar adds, moves and removes items.
- A button "＋ Tambah …" below each list adds an item at its end. The owner asked for it after trying the screen. Plain paragraphs have no button. The button is for the mouse and touch; the keyboard uses the menu.
- A data area has a yellow dashed outline and a yellow note with a link to its menu. The note can be selected. By keyboard, the arrow keys reach its link, and Enter opens it.

## Accessibility

Keep what the prototype has: skip link, visible focus, 44px touch targets, labels on icon buttons, alternative text, current page marked in the menu, correct `lang` value, and reduced motion for the photo zoom.
