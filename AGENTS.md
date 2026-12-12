# Justflows Export (WordPress plugin): agent guide

- This repo is public. It holds only the WordPress plugin; the importer that reads its output lives in Justflows CE (`justflows-ce-development`) (`apps/server/src/lib/import/wordpress/`).
- The plugin runs on WordPress 6.2+ and PHP 7.4+. Do not use newer PHP syntax, Composer dependencies, Node.js or a build step.
- `site.json` is a contract with the Justflows importer. Adding fields is fine; changing or removing one needs a `JUSTFLOWS_EXPORT_SCHEMA` bump and a matching importer change and docs update in CE.
- Follow WordPress practice: capability checks (`manage_options` and `export`), nonces on every request, escaped output, no direct web access to export files, and clean up everything on download, discard, deactivation and uninstall.
- Never put secrets, user passwords, plugin settings or database credentials in the export.
- New or changed comments are `/** ... */` doc comments above the code, not trailing `//` comments.
- Do not bump the plugin version (header, `JUSTFLOWS_EXPORT_VERSION`, `readme.txt` Stable tag) unless Dirk asks.
- Commits belong to Dirk / NOOBBase. Never add AI co-author trailers or credits.
