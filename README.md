# Terra Firma

One modular toolkit for WordPress: speed (page cache, optimisation, PageSpeed tracking), security (firewall, scanner, 2FA), SEO and Google Analytics, backups with Google Drive / Dropbox / FTP sync, email delivery, dozens of admin tools, and an MCP server ("AI Site Tuneup") so AI apps like Claude can work on the site with your approval. Every feature is a module you switch on or off.

- Requires WordPress 6.2+ and PHP 7.4+
- License: GPL-2.0-or-later
- Changelog: see `readme.txt`

## Licensing and updates

Terra Firma checks keys with **Simple License Server** on your store site, and licensed sites get updates from it through the normal WordPress updater (Dashboard → Updates, or automatic updates on the Plugins page). GitHub only holds the source code: sites never download from here.

- Store product: slug `terra-firma`, key prefix `TF`.
- The store address is set in `terra-firma.php`:

  ```php
  define( 'TF_LICENSE_SERVER', 'https://your-store.com' );
  ```

  Left empty, licensing is off and every module works (development builds).
- Without an active license every module switches off, including the page cache, firewall and MCP server. Settings are kept.

## Releasing a new version

1. Bump the version in two places in `terra-firma.php` (the `Version:` header and `TF_VERSION`) and add a changelog entry to `readme.txt`.
2. Make sure `TF_LICENSE_SERVER` is set to the store address.
3. Commit and tag: `git tag v0.9.3 && git push --follow-tags`.
4. Build the zip with the folder at the top level:

   ```sh
   cd .. && zip -r terra-firma.zip terra-firma -x 'terra-firma/.git/*' 'terra-firma/.gitignore' 'terra-firma/README.md'
   ```

5. On the store: **Licenses → Products → Terra Firma**, enter the new version and changelog, and upload the zip. Licensed sites see the update within 12 hours (or right away with **Check again** under Dashboard → Updates).

## Layout

| Folder | What's in it |
| --- | --- |
| `terra-firma.php` | Plugin header, constants, start-up |
| `includes/` | Core: settings, admin screens, license, history, presets; `perf/`, `security/`, `seo/`, `mcp/`, `backup/`, `mail/`, `analytics/` subsystems |
| `modules/<category>/` | One file per module, each returning a `TF_Module` |
| `assets/` | Admin CSS and JavaScript |
| `uninstall.php` | Removes options, files and scheduled events on delete |
