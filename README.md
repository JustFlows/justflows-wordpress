# Justflows Export

A WordPress plugin that exports your site as one `.zip` for the
[Justflows](https://justflows.com) WordPress importer.

The standard WordPress export only holds your content. Justflows Export adds
what makes up the look of your site, so Justflows can rebuild it:

- All posts, pages and media references, in the standard WordPress export format.
- Site title, tagline, logo, site icon, front page and blog page.
- Menus, with the places they appear (classic menu locations, and the
  navigation blocks in a block theme's header and footer).
- The theme's colour palette, fonts with their font files, font sizes,
  spacing, content width and global styles.
- For block themes: the header and footer.
- Images and fonts from the theme folder that your content or theme uses.
- Optionally, the whole uploads folder, so the old site does not need to stay
  online during the import.

## Requirements

- WordPress 6.2 or later
- PHP 7.4 or later, with the zip extension (ZipArchive)
- An administrator account

## Install

1. Download `justflows-export.zip` from the latest
   [release](https://github.com/JustFlows/justflows-wordpress/releases/latest).
   Use that file, not GitHub's **Download ZIP** button: that one has a
   different folder name and includes development files.
2. In WordPress, go to **Plugins → Add New Plugin → Upload Plugin**, choose
   `justflows-export.zip`, and activate **Justflows Export**.

To build the zip from source instead, run `bin/package.sh`. It writes
`build/justflows-export.zip`, with the plugin in the `justflows-export/`
folder WordPress expects.

## Usage

1. In WordPress, go to **Tools → Export to Justflows**.
2. Choose whether to include the uploads folder, click **Build export**, and
   then **Download export**. Large sites are built in short steps, so slow
   hosts do not time out.
3. In Justflows, open **Settings → Tools → Import from WordPress** and choose
   the `.zip`. Click **Preview** to see what will be imported, and turn on
   **Import design** to apply your theme's colours, fonts, header and footer.

## What does not come across

- **Classic themes** keep their layout in PHP templates and their styling in
  CSS files. Only the colours and fonts they store as settings, the logo and
  the menus come across; the header, footer and page layouts are rebuilt in
  Justflows.
- **Page builders** such as Elementor, Divi and WPBakery: their layouts are
  kept as HTML and listed in the import report, so you can rebuild them.
- **Plugin data and settings**, such as forms, shop products and SEO settings.

## Privacy

The plugin makes no outbound requests. The export is built in a folder with an
unguessable name that refuses web access. Only administrators can build or
download it, and it is deleted after the download, after one day, or when the
plugin is deactivated. Passwords, plugin settings and database credentials are
never included.

## Development

| File | What it does |
| --- | --- |
| `justflows-export.php` | Plugin header, constants, bootstrap |
| `includes/class-justflows-export-site-data.php` | Builds `site.json` and the list of files to pack |
| `includes/class-justflows-export-package.php` | Step-by-step zip builder, download, clean-up |
| `includes/class-justflows-export-admin.php` | **Tools → Export to Justflows** |
| `assets/admin.js` | Runs the build steps and shows progress |
| `uninstall.php` | Removes any export left on the server |

There is no build step and there are no dependencies. Check the PHP files with:

```sh
docker run --rm -v "$PWD":/p -w /p php:8.3-cli sh -c 'for f in *.php includes/*.php; do php -l "$f"; done'
```

To try changes, run WordPress in Docker with this folder mounted as
`wp-content/plugins/justflows-export`.

`site.json` (format version 1) is read by the Justflows importer. New fields
can be added freely; a change the importer would read differently needs a new
`JUSTFLOWS_EXPORT_SCHEMA` version and a matching importer update.

## License

GPLv2 or later, like WordPress. See [LICENSE](LICENSE).
