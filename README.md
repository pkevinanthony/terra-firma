# Terra Firma

One modular toolkit for WordPress: speed (page cache, optimisation, PageSpeed tracking), security (firewall, scanner, 2FA), SEO and Google Analytics, backups with Google Drive / Dropbox / FTP sync, email delivery, dozens of admin tools, and an MCP server ("AI Site Tuneup") so AI apps like Claude can work on the site with your approval. Every feature is a module you switch on or off.

- Requires WordPress 6.2+ and PHP 7.4+
- License: GPL-2.0-or-later
- Changelog: see `readme.txt`

## Updates

Sites check this repository's **latest release** twice a day and show new versions on the Plugins page (one-click update, or WordPress's automatic updates). Each release needs a `terra-firma.zip` asset: `tools/release.sh` builds and publishes it. "Check for updates" under Terra Firma on the Plugins page checks right away.

Set `TF_UPDATE_REPO` to another `owner/repo` (or empty to turn checks off) in `terra-firma.php` or `wp-config.php`.

## Licensing

Terra Firma checks keys with **Simple License Server** on your store site. Once a store is set, licensed sites get updates from it instead of GitHub.

- Store product: slug `terra-firma`, key prefix `TF`.
- The store address is set in `terra-firma.php`:

  ```php
  define( 'TF_LICENSE_SERVER', 'https://your-store.com' );
  ```

  Left empty, licensing is off and every module works (development builds).
- Without an active license every module switches off, including the page cache, firewall and MCP server. Settings are kept.

## Releasing a new version

1. Bump the version in both places in `terra-firma.php` (the `Version:` header and `TF_VERSION`) and add a `= X.Y.Z =` changelog entry to `readme.txt`.
2. Commit.
3. Run `tools/release.sh`. It checks the version and changelog, builds `terra-firma.zip`, tags `vX.Y.Z`, pushes, and creates the GitHub release with the changelog as its notes.

Sites see it within 12 hours, or right away with **Check for updates**. If you sell through a license store, also upload the same zip to **Licenses → Products → Terra Firma** there.

## Layout

| Folder | What's in it |
| --- | --- |
| `terra-firma.php` | Plugin header, constants, start-up |
| `includes/` | Core: settings, admin screens, license, history, presets; `perf/`, `security/`, `seo/`, `mcp/`, `backup/`, `mail/`, `analytics/` subsystems |
| `modules/<category>/` | One file per module, each returning a `TF_Module` |
| `assets/` | Admin CSS and JavaScript |
| `uninstall.php` | Removes options, files and scheduled events on delete |
| `tools/release.sh` | Builds the zip and publishes a GitHub release (not shipped in the zip) |
