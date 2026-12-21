# DJS-Wallstreet-Pro Core

## Developing

-   **Contributors:** DSchuppelius
-   **Version:** 1.1.0
-   **Requires at least:** 5.3
-   **Tested up to:** 6.0
-   **Requires PHP:** 5.6
-   **Requires MySQL:** 5.0
-   **License:** GNU General Public License v3 or later
-   **License URI:** http://www.gnu.org/licenses/gpl.html

## Description

A Plugin for the theme DJS-Wallstreet-Pro.

## Database update in a network

After a WordPress update every site of a multisite network brings its database up to date by itself: `wp-admin/admin.php` requests `upgrade.php?step=1` of the site on every admin page load, "Upgrade Network" requests `upgrade.php?step=upgrade_db` of every site. The server makes these requests to itself, without a login. A security plugin that hides the login (Solid Security "Hide Backend" and similar) redirects them, and the database stays old.

The plugin gives exactly these requests the login of the user who triggers them (`DJS_DB_Upgrade`):

-   only to the update address of a site of the network, exactly as WordPress builds it;
-   only the WordPress login cookies, bound to the host of the target, and without following redirects;
-   to another host than the one the browser uses only over https with a verified certificate. If that fails, WordPress asks as before.

If a request still does not get through, super admins see a notice with the result and a link to the site's `upgrade.php` as long as the database of the site is old.

## Tests

Run from the plugin folder with the PHP CLI (no database needed):

```
php tests/sanitizer.test.php [path-to-wordpress]
php tests/mu-plugin.test.php [path-to-wordpress]
php tests/plugin-folder.test.php [path-to-wordpress]
php tests/includes.test.php
php tests/setup-translations.test.php
php tests/db-upgrade.test.php [path-to-wordpress]
```

`sanitizer.test.php` uses the real `kses` of the WordPress installation the plugin lives in (or the given path); `mu-plugin.test.php` and `plugin-folder.test.php` use its `plugin_basename()` for the symlink cases. `includes.test.php` fails on any `include`/`require` with a relative path. `setup-translations.test.php` runs without WordPress and checks when `DJS_Setup` translates its defaults and that `get()` reads saved values fresh without rebuilding the defaults. `db-upgrade.test.php` uses the real `WP_Http_Cookie` and Requests of the WordPress installation to check that the login cookies reach no other host.
