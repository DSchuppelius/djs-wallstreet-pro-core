# DJS-Wallstreet-Pro Core

## Developing

-   **Contributors:** DSchuppelius
-   **Version:** 1.0.5
-   **Requires at least:** 5.3
-   **Tested up to:** 6.0
-   **Requires PHP:** 5.6
-   **Requires MySQL:** 5.0
-   **License:** GNU General Public License v3 or later
-   **License URI:** http://www.gnu.org/licenses/gpl.html

## Description

A Plugin for the theme DJS-Wallstreet-Pro.

## Tests

Run from the plugin folder with the PHP CLI (no database needed):

```
php tests/sanitizer.test.php [path-to-wordpress]
php tests/mu-plugin.test.php [path-to-wordpress]
php tests/plugin-folder.test.php [path-to-wordpress]
php tests/includes.test.php
php tests/setup-translations.test.php
```

`sanitizer.test.php` uses the real `kses` of the WordPress installation the plugin lives in (or the given path); `mu-plugin.test.php` and `plugin-folder.test.php` use its `plugin_basename()` for the symlink cases. `includes.test.php` fails on any `include`/`require` with a relative path. `setup-translations.test.php` runs without WordPress and checks when `DJS_Setup` translates its defaults and that `get()` reads saved values fresh without rebuilding the defaults.
