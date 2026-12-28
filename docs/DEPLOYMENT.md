# Deployment

## Prototype (now)

A push to `main` builds the prototype and deploys it to GitHub Pages: <https://asatrya.github.io/pcim-jerman-wp-theme/>. See `.github/workflows/pages.yml`.

This stays on until the WordPress site is live. Then turn it off, so that search engines do not find two versions.

## WordPress (planned)

GitHub Actions builds one ZIP for the theme and one for the plugin. The administrator uploads both in wp-admin. GitHub holds no server access.

### Get the ZIP files

`.github/workflows/package.yml` builds them for every pull request, for every tag that starts with `v`, and on demand. It deploys nothing.

1. Raise `Version` in `wp-content/themes/mude/style.css` and `wp-content/plugins/mude-core/mude-core.php`, so that wp-admin shows which version is installed.
2. On GitHub, open **Actions > Build theme and plugin packages** and select the run. Sign in first: GitHub offers artifacts only to signed-in users.
3. Under **Artifacts**, download `mude-core.zip` and `mude.zip`. Do not unpack them. Safari may unpack downloads by itself: turn off "Open safe files after downloading" or use another browser.
4. In wp-admin, upload `mude-core.zip` under **Plugins > Add Plugin > Upload Plugin** and `mude.zip` under **Appearance > Themes > Add Theme > Upload Theme**. For an update, confirm that the uploaded version replaces the current one.

`mude-core.zip` is about 5 MB because it holds the gallery photos. PHP's default upload limit is 2 MB. wp-admin shows the limit of the site under **Media > Add New Media File**. If it is below 6 MB, raise `upload_max_filesize` and `post_max_size` in the hosting settings. If that is not possible, unpack the ZIP and copy the folder `mude-core` to `wp-content/plugins/` with the file manager or SFTP of the hosting provider.

Artifacts expire, after 90 days by default. The same files can be built locally with `bin/paket.sh`, which writes them to `dist/`. The same source always gives the same bytes.

### Release order

```text
Docker -> full backup -> staging -> owner approval -> production
```

If the hosting plan has no staging, use a copy of the site in Docker. The provider describes its feature in [Using the one.com Staging feature for WordPress](https://help.one.com/hc/en-us/articles/360000020617).

### Before the cutover

- [ ] `docs/TEST_PLAN.md` passes in Docker and on staging
- [ ] Current editors of the site have been told
- [ ] Full backup of files and database is made and can be restored
- [ ] Owner has approved
- [ ] The current values of **Settings > Reading** (home page and posts page) are written down, for the rollback: the import replaces the home page
- [ ] The upload limit allows `mude-core.zip` (see above)
- [ ] **Tools > Site Health > Info > Media Handling** shows that the site uses Imagick. Without Imagick, large photos are rejected sooner

### Polylang settings

The URLs `/`, `/de/` and `/en/` need these settings. The import screen checks them and names each wrong one. It does not run until they are right. After the import, administrators see a notice in wp-admin while one of them is wrong.

| Where in wp-admin | Setting |
|---|---|
| Settings > Permalinks | "Post name" |
| Languages > Languages | Three languages with the codes `id` (`id_ID`), `de` (`de_DE`) and `en` (`en_GB`). `id` is the default |
| Languages > Settings > URL modifications | "The language is set from the directory name in pretty permalinks" |
| Same | "Hide URL language information for default language": on |
| Same | "Remove /language/ in pretty permalinks" |
| Languages > Settings > Detect browser language | Deactivated |
| Languages > Settings > URL modifications | "The front page URL contains the language code instead of the page name or page id": on |

Polylang shows the last setting only when the site has a static home page. The import turns it on itself. Without it, `/de/` redirects to `/de/startseite/`.

There is no setting for the language cookie: the plugin and the theme turn it off.

### Cutover

1. Install and activate Polylang and apply the settings above.
2. Upload and activate `mude-core`, then `mude`.
3. Set all pages of the old site to draft. Do not delete them.
4. Run "Impor isi awal" under **Tools**. If the screen lists problems, such as an address that an old page or file still uses, do what it says. Press the button again until the screen says that the import is complete. The import sets the home page. The menus are part of the theme: there is nothing to set up.
5. Deactivate the old theme's plugins, Elementor and GTranslate.
6. Clear the cache of the hosting provider.

Check the exact order on staging and correct this list before using it in production.

Old URLs return 404. This is intended (ADR-008).

### After the cutover

- [ ] All nine pages load in three languages
- [ ] An Editor account can log in and save a change
- [ ] The privacy checks pass on the live site
- [ ] GitHub Pages is turned off
- [ ] After 30 days without problems, the old theme and plugins are deleted

### Rollback

1. Reactivate the old theme and plugins.
2. Publish the old pages again and restore the values of **Settings > Reading** written down before the cutover.
3. If that is not enough, restore the full backup.

Keep the old theme and plugins installed for the 30 days, because step 1 needs them.
