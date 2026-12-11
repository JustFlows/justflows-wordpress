=== Justflows Export ===
Contributors: noobbase
Tags: export, migration, justflows, theme, menus
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Export your content, media, theme styles, menus, header, footer and site settings as one .zip for the Justflows WordPress importer.

== Description ==

The standard WordPress export only holds content. Justflows Export adds what makes up the look of your site, so the Justflows importer can rebuild it:

* All posts, pages and other content, in the standard WordPress export format.
* Site title, tagline, logo, site icon, front page and blog page.
* Menus, with the places they appear (classic menu locations, and the navigation blocks in a block theme's header and footer).
* The theme's resolved colour palette, fonts with their font files, font sizes, spacing scale, content and wide width, and global styles.
* For block themes: the header and footer, with patterns expanded.
* Images and fonts from the theme folder that your content or theme uses.
* Optionally, the whole uploads folder, so the old site does not need to stay online during the import.

Go to **Tools → Export to Justflows**, click **Build export**, then **Download export**. Then in Justflows, open **Settings → Tools → Import from WordPress** and choose the .zip.

= Privacy =

The plugin makes no outbound requests. The .zip is built in a folder with an unguessable name that refuses web access, and it is deleted after the download, after one day, or when the plugin is deactivated. Only administrators can build or download it.

= Limits =

* Page-builder layouts (Elementor, Divi, WPBakery) and plugin settings are not exported.
* Classic themes keep their layout in PHP templates and their styling in CSS files: only the colours and fonts they store as settings, the logo and the menus come across, and the header and footer are rebuilt in Justflows.
* The server needs PHP's zip support (ZipArchive).

== Changelog ==

= 1.0.0 =
* First release.
