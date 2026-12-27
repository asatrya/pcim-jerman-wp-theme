# Muhammadiyah Deutschland e.V. website

A single-page website (PCIM Jerman) in Indonesian, German and English, published to
<https://asatrya.github.io/pcim-jerman-wp-theme/>.

## Files

| File | What it is | Edit by hand? |
|---|---|---|
| `src/template.html` | Page structure, styles, script and the Indonesian text | Yes |
| `src/terjemahan.py` | German and English translations | Yes |
| `galeri/` | Gallery photos, resized for the web | Add or replace images |
| `src/galeri.py` | Gallery photo list and captions | Yes |
| `src/lambang.png` | Emblem, embedded into the page by the build | Replace if needed |
| `src/build.py` | Build script | Only to change the build |
| `index.html` | The built page | **No**, the build overwrites it |
| `terjemahan-jerman-inggris.md` | Translation table for review | **No**, the build overwrites it |

## Build

You need Python 3. There are no packages to install.

```bash
python3 src/build.py
```

Open the result in a browser (macOS):

```bash
open index.html
```

Add `?lang=de` or `?lang=en` to the address, or use the language buttons, to check the German and English versions.

## Edit

### Text

The Indonesian text is in `src/template.html`. Each line of `src/terjemahan.py`
holds one text in three languages:

```text
Indonesia | Deutsch | English
```

The page finds the German and English text by matching the Indonesian text exactly. So:

- When you change Indonesian text in the template, change the first column of its line too.
- When you add text, add a line for it. Without one, it stays Indonesian in the other versions.
- A tag inside a sentence (`<b>`, `<a>`, ...) splits it into pieces. Each piece needs its own line.
- Do not use ` | ` inside a text, because it separates the columns. The build stops if a line does not have three columns.

The build also writes the German and English texts side by side to
`terjemahan-jerman-inggris.md`, for review.

### Leadership, departments and newsletter

These are near the top of the `<script>` block in `src/template.html`:

| Name | Content |
|---|---|
| `vorsitzender` | Names of the Vorsitzender (Pengawas) |
| `harian` | Other board members, as `["Name","Role"]`. The home page shows everyone in `vorsitzender` and `harian` once, with all their roles |
| `penasehat` | Names of the advisers |
| `majelis` | Departments, with `ketua` (chair) and `anggota` (members). An empty `ketua` shows as "Belum diisi"; an empty `anggota` is left out |
| `SUBSTACK` | Newsletter address. While empty, the page shows "Segera hadir" |

### Photos

The gallery images are in `galeri/`, and `src/galeri.py` lists them with their captions.
The page shows the newest first, 14 at a time; the "Muat lebih banyak" button adds 14 more.

To add a photo:

1. Put a resized image (about 1400 px on the long side, WebP, without location data) in
   `galeri/`. Start its name with the date: `YYYY-MM-DD-NN-name.webp`.
2. Add one line to `src/galeri.py`: file name, then the caption in Indonesian, German and English.
3. Run the build.

## Publish

1. Edit the files in `src/`.
2. Run the build and check the page.
3. Commit the sources together with the rebuilt files.
4. Push to `main`.

```bash
git push origin main
```

GitHub Actions then builds the page again and deploys it
(see `.github/workflows/pages.yml`). You can also start the workflow by hand from
the repository's **Actions** tab.
