# Security and Privacy

## Roles

- Board members use the **Editor** role. They edit text, board, departments and gallery.
- Only the owner and one backup person are **Administrator**.
- Editors cannot change themes, plugins or settings.

## Plugin and Theme Code

- Check capability and nonce on every admin write, including the import.
- Sanitize input on save. Escape output on display.
- Use WordPress functions for database access.
- Return no internal details in error messages.

## Uploads

- Accept images only, checked by WordPress and not only by file extension.
- Resize gallery photos and remove location data automatically.

## Photos of People

- Blurring new photos is not required, and the form has no consent checkbox.
- The uploader is responsible for having permission from the people shown.
- The existing gallery photos keep their blurred versions.
- `photos/` holds local originals. It is ignored by Git and must never be published.

## Visitor Privacy

- No requests to Google Fonts or GTranslate.
- No language cookie. Turn off the Polylang cookie and browser detection, and verify it.
- No forms, comments, visitor accounts or embedded media.
- If any of these change, review the privacy page and the need for a consent banner.

## Legal Data

- Missing data shows "Belum diisi". Never use invented values that look real.
- Placeholders are allowed at launch. An incomplete Impressum is a legal risk in Germany, so fill it as soon as possible.

## Secrets

- The repository is public. Do not commit passwords, keys, backups, database dumps or hosting details.
- GitHub needs no server access: the ZIP files are uploaded by hand.

## Release Check

- [ ] No secrets, backups or original photos in the diff
- [ ] Editor cannot reach theme, plugin or settings screens
- [ ] Admin forms reject requests without permission or nonce
- [ ] Uploaded photos contain no location data
- [ ] A visit sets no cookies and loads nothing from other domains
