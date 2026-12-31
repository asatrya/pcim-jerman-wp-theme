# Deployment

## Prototype (now)

A push to `main` builds the prototype and deploys it to GitHub Pages: <https://asatrya.github.io/pcim-jerman-wp-theme/>. See `.github/workflows/pages.yml`.

This stays on until the WordPress site is live. Then turn it off, so that search engines do not find two versions.

## WordPress (planned)

GitHub Actions builds one ZIP for the theme and one for the plugin. The administrator uploads both in wp-admin. GitHub holds no server access.

### Publish a release

A tag that starts with `v` runs `.github/workflows/release.yml`. It runs the checks of `package.yml`, builds both ZIP files and creates a **draft** release. It deploys nothing.

1. Set `Version` in `wp-content/themes/mude/style.css` and `wp-content/plugins/mude-core/mude-core.php` to the new number, so that wp-admin shows which version is installed. In `CHANGELOG.md`, move "Unreleased" under that number. Merge to `main`.
2. Tag the merged commit and push the tag. For version 0.1.0:

   ```bash
   git switch main && git pull
   ```

   ```bash
   git tag v0.1.0 && git push origin v0.1.0
   ```

3. When the run has passed, open the draft under **Releases**. Download both ZIP files, install them on a clean WordPress or on staging, and run the checks of `docs/TEST_PLAN.md` that the change needs. The workflow does not run the tests that need a WordPress site.
4. Edit the notes: say what the administrator must do. The generated part only lists pull requests. Until the site is live, also select **Set as a pre-release**.
5. Click **Publish release**.

The run fails, and creates no release, if the tag and the two versions differ. In that case, delete the tag (`git push origin :v0.1.0` and `git tag -d v0.1.0`), correct the versions and tag again. Do not move or reuse the tag of a published release: raise the version instead.

### Install the ZIP files

1. Download `mude-core.zip` and `mude.zip` from the release. Do not take the source code archives, and do not unpack the files. Safari may unpack downloads by itself: turn off "Open safe files after downloading" or use another browser.
2. In wp-admin, upload `mude-core.zip` under **Plugins > Add Plugin > Upload Plugin** and `mude.zip` under **Appearance > Themes > Add Theme > Upload Theme**. For an update, confirm that the uploaded version replaces the current one.

`mude-core.zip` is about 5 MB because it holds the gallery photos. PHP's default upload limit is 2 MB. wp-admin shows the limit of the site under **Media > Add New Media File**. If it is below 6 MB, raise `upload_max_filesize` and `post_max_size` in the hosting settings. If that is not possible, unpack the ZIP and copy the folder `mude-core` to `wp-content/plugins/` with the file manager or SFTP of the hosting provider.

Release files do not expire. To test a change before a release, take the ZIP files from the **Build theme and plugin packages** run of its pull request (sign in to GitHub; these files expire, after 90 days by default), or build them locally with `bin/package.sh`, which writes them to `dist/`. It packs what is in the working folder, including uncommitted files. The same source always gives the same bytes.

### Release order

```text
Docker -> full backup -> staging -> owner approval -> production
```

If the hosting plan has no staging, use a copy of the site in Docker (see below). The provider describes its feature in [Using the one.com Staging feature for WordPress](https://help.one.com/hc/en-us/articles/360000020617).

### Rehearsal on a copy

`bin/site-copy.sh` builds a disposable copy at <http://localhost:8090>. `tests/site-copy/test_rehearsal.py` then runs the cutover, an Editor save, the rollback and a second try, and compares the old pages before and after.

```bash
bin/site-copy.sh restore <dump.sql.gz> <wp-content folder>
```

```bash
python3 tests/site-copy/test_rehearsal.py
```

The backup needs two parts. Export the database as SQL (phpMyAdmin of the hosting provider, or a backup plugin) and download the folder `wp-content` with SFTP or the file manager. Keep both outside this repository: it is public, and the database holds accounts and password hashes. The copy sends no requests to other hosts than wordpress.org and runs no scheduled tasks.

Without a backup, `bin/site-copy.sh stand-in` builds a stand-in from the public pages of the live site. It has the same page addresses and front page. It does not have JNews, Elementor, GTranslate, drafts, users, settings or the real media files.

The rehearsal installs plugins and changes pages through code. It presses only the import button over HTTP. Walk the wp-admin screens by hand on staging, or on the copy.

### Before the cutover

- [ ] `docs/TEST_PLAN.md` passes in Docker and on staging
- [ ] Current editors of the site have been told
- [ ] Full backup of files and database is made and can be restored
- [ ] Owner has approved
- [ ] Written down for the rollback: **Settings > Reading** (home page and posts page), the active theme, the active plugins, and the pages that are already drafts
- [ ] The upload limit allows `mude-core.zip` (see above)
- [ ] **Tools > Site Health > Info > Media Handling** shows that the site uses Imagick. Without Imagick, large photos are rejected sooner
- [ ] SFTP or the file manager of the hosting provider works, and `maintenance.php` is downloaded (see below)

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

### Maintenance mode

There are two switches. They show the same notice.

| | Settings > Mode pemeliharaan | `maintenance.php` |
|---|---|---|
| Use it for | Maintenance of the running site | The cutover and the rollback, when `mude-core` may not be active |
| Turn it on | Checkbox in wp-admin | Upload the file |
| Visitors | Sent to `/?maintenance=1`, which answers 503 | 503 at every address |
| Needs | `mude-core` active | Nothing |

In both, only Administrators use the site and wp-admin, and the sign-in screen `/wp-login.php` stays open. Editors see the notice, so they cannot edit during maintenance. Cached pages are served without asking WordPress, so the cache must be emptied after each change.

#### The setting

Under **Settings > Mode pemeliharaan**, select **Aktifkan mode pemeliharaan** and save. wp-admin then reminds Administrators that the mode is on. The REST API answers visitors with status 503. Deactivating `mude-core` also ends the mode, and activating it again restores the choice.

Each change of the checkbox also empties the Varnish page cache of one.com (since version 0.2.1). If wp-admin warns that this failed, or with version 0.2.0 or older, use **Clear Performance Cache** in the wp-admin top bar. Files such as images stay reachable by their address.

#### The file

The file `wp-content/mu-plugins/maintenance.php` keeps visitors away from a half-built site. While it is in place:

- Visitors and signed-in Editors get status 503 and a notice in Indonesian, German and English.
- A signed-in Administrator sees the site as usual and works in wp-admin.
- Changes to the theme and plugins do not turn it off. WordPress loads every file in `mu-plugins` without activation.

It is in neither ZIP. Open the file [on GitHub](../wp-content/mu-plugins/maintenance.php) and choose **Download raw file**.

- **On:** upload the file to `wp-content/mu-plugins/` with SFTP or the file manager. Create the folder if it does not exist. Then clear the cache of the hosting provider, or visitors keep getting cached pages.
- **Off:** delete the file. Then clear the cache again, so that no cached page is left.

To sign in while it is on, open `/wp-login.php`. If the whole site shows an error after the upload, the file is damaged: delete it.

### Cutover

Visitors see the maintenance notice from step 1 until step 8.

1. Turn maintenance mode on, and check in a private window that the notice shows.
2. Install and activate Polylang. It opens a setup wizard: choose **Not right now**. Add the three languages and check the settings above. In Polylang 3.9.3, a new installation already has the URL settings.
3. Upload and activate `mude-core`, then `mude`.
4. Set all published pages of the old site to draft: under **Pages > All Pages**, set **Screen Options** to 100 pages, select all, then **Bulk actions > Edit > Status: Draft**. Do not delete them.
5. Run "Impor isi awal" under **Tools**. If the screen lists problems, do what it says. On 2026-12-29 the public data had one: the old page "Contact Us" holds the address `contact`, so change its slug to `contact-lama` with **Quick Edit**. Press the button again until the screen says that the import is complete. The import sets the home page. The menus are part of the theme: there is nothing to set up.
6. Deactivate the old theme's plugins, Elementor and GTranslate.
7. While signed in, open the home page in the three languages and a few other pages.
8. Turn maintenance mode off, and check in a private window that the new site shows.

This list passed on a copy. Check it again on staging before using it in production.

Old URLs return 404. This is intended (ADR-008).

### After the cutover

- [ ] All nine pages load in three languages
- [ ] An Editor account can log in and save a change
- [ ] The privacy checks pass on the live site
- [ ] GitHub Pages is turned off
- [ ] After 30 days without problems, the old theme and plugins are deleted

### Rollback

Turn maintenance mode on first, and off after step 8. Follow this order. The new pages must go to the trash, or they stay public and keep their addresses.

1. Under **Pages > All Pages**, move the 27 new pages to the trash. They are the published pages with the date of the cutover.
2. Give each page that was renamed at the cutover its old slug, for example `contact-lama` back to `contact`.
3. Publish the old pages again, but not those that were drafts before.
4. Restore the values of **Settings > Reading**.
5. Reactivate the old theme and plugins.
6. Deactivate Mude Core and Polylang.
7. Open **Settings > Permalinks** and press **Save Changes**. Without this step, `/de/` and `/en/` keep redirecting to the home page.
8. Clear the cache of the hosting provider.

If that is not enough, restore the full backup.

Keep the old theme and plugins installed for the 30 days, because step 5 needs them.

### A second try after a rollback

The import button creates nothing a second time, so restore the new pages from the trash. WordPress empties the trash after 30 days.

1. Turn maintenance mode on. Activate Polylang (choose **Not right now** again if it asks), Mude Core and the theme Mude.
2. Do cutover steps 4 and 6, and rename the old pages again.
3. Restore the 27 new pages from the trash. They come back as drafts: publish them.
4. Under **Settings > Reading**, set the home page to "Beranda".
5. Turn maintenance mode off.
