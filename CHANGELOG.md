# Changelog

All notable changes to this plugin are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project uses [Semantic Versioning](https://semver.org/).

## [Unreleased]

## [1.0.0] - 2026-12-11

### Added

- **Tools → Export to Justflows** builds one .zip for the Justflows importer: the WordPress export file, `site.json` version 1 (site settings, reading settings, theme styles, header and footer markup, menus with their locations), the theme's font files and images, the logo and site icon, and optionally the uploads folder. It works in short steps so slow hosts do not time out, keeps the zip where web visitors cannot open it, and deletes it after the download, after a day, or when the plugin is deactivated. ([justflows-ce#392](https://github.com/JustFlows/justflows-ce/issues/392))
