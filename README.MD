# DJS-Wallstreet-Pro Core

## Developing

-   **Contributors:** DSchuppelius
-   **Version:** 1.0.1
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
php tests/mu-plugin.test.php
```

`sanitizer.test.php` uses the real `kses` of the WordPress installation the plugin lives in (or the given path).
