# Justflows Export (WordPress plugin)

A WordPress plugin that builds one `.zip` for the Justflows WordPress importer:
the standard WXR export plus `site.json` (theme styles, menus with their
locations, header, footer, reading and site settings), the theme's fonts and
images, the logo and site icon, and optionally the uploads folder.

The importer and the package format (`site.json` version 1) are documented in
Justflows CE: `docs/IMPORT-WORDPRESS.md`, section "Justflows Export plugin".
Any change to `site.json` must stay readable by that importer: add fields
freely, but bump `JUSTFLOWS_EXPORT_SCHEMA` (and the importer) for anything it
would read differently.

Licensed GPLv2 or later, like WordPress (see `LICENSE` and `readme.txt`).

## Layout

| File | What it does |
| --- | --- |
| `justflows-export.php` | Plugin header, constants, bootstrap |
| `includes/class-justflows-export-site-data.php` | Builds `site.json` and the list of files to pack |
| `includes/class-justflows-export-package.php` | Step-by-step zip builder, download, clean-up |
| `includes/class-justflows-export-admin.php` | Tools → Export to Justflows |
| `assets/admin.js` | Runs the steps and shows progress |
| `uninstall.php` | Removes any export left on the server |

## Packaging

```sh
bin/package.sh            # writes build/justflows-export.zip
bin/package.sh /tmp       # or into another folder
```

The plugin sits in a `justflows-export/` folder inside the zip, so it installs
as `justflows-export/justflows-export.php`.

## Testing

Check the PHP with `php -l` on each file (or
`docker run --rm -v "$PWD":/p -w /p php:8.3-cli sh -c 'for f in *.php includes/*.php; do php -l "$f"; done'`).

To try it, run WordPress in Docker, mount this folder as
`wp-content/plugins/justflows-export`, and build an export under
**Tools → Export to Justflows**. Justflows CE keeps `site.json` fixtures made
by this plugin (`apps/server/tests/fixtures/wordpress/site-export/`); refresh
them when the output changes, so the importer's tests follow.
