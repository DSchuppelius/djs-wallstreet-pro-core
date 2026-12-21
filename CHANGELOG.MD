# Changelog

## 1.1.0

### Fixed

-   Multisite: WordPress' own database update gets through a hidden login (Solid Security "Hide Backend" and similar). After a WordPress update every site brings its database up to date by itself: `wp-admin/admin.php` requests `upgrade.php?step=1` of the site on every admin page load, "Upgrade Network" requests `upgrade.php?step=upgrade_db` of every site. The server makes both requests to itself without a login; a hidden login redirected them. The database stayed old, every admin page waited for the redirect, and "Upgrade Network" still reported success. These requests now carry the login of the user who triggers them:
    -   only to the update address of a site of this network, exactly as WordPress builds it; `step=1` only for the current site, `upgrade_db` only for users who may upgrade the network;
    -   only the WordPress login cookies, bound to the host of the target, and without following redirects;
    -   to another host than the one the browser uses only over https with a verified certificate ("Upgrade Network" itself does not verify it). If that fails, WordPress asks as before, without a login.

### Added

-   Notice for super admins when the database update of a site did not get through, with the result (e.g. `HTTP 302 (/not_found)`) and a link to the site's `upgrade.php`. It stays as long as the database of the site is old: in the network admin for every site, in the admin of a site for that site. The result is stored only when it changes, not on every admin page load.

### Tests

-   `tests/db-upgrade.test.php`: which requests carry the login and which do not, that Requests sends the cookies to no other host (real `WP_Http_Cookie` and Requests), the fallback after a failed certificate check, when a result is stored and when the notice appears.

## 1.0.6

### Security

-   `.htaccess`: Git data and tests are no longer delivered by Apache (404). Before, `.git/config` could be read where the plugin is a Git working copy, and the tests could be run by visitors.

## 1.0.5

### Changed

-   `DJS_Setup::get()` reads the saved value from `wallstreet_pro_options` on every call and otherwise returns the (translated) default; the defaults are built once per setup. Before, `get()` reloaded the whole setup (defaults, translations, option) whenever a translated default differed from its original text - in German on nearly every call, in English still on more than half. With a full option (358 keys) the time spent in `get()` per page drops from 17-42 ms to 5-8 ms in the test install; the output of the pages is unchanged.
-   The Customizer preview, changes within the same request and `switch_to_blog()` now reach `get()` by design: the preview filters on the option only arrive with `wp_loaded`, after the setups are created. Before, only the reloading kept the preview current.
-   `get_current_setup()` merges the saved values over the defaults freshly as well; the internal copy `current_data` is gone.

### Tests

-   `tests/setup-translations.test.php`: 50 calls of `get()` build and translate the defaults once, a changed option shows at once, an empty or broken option gives the defaults.

## 1.0.4

### Fixed

-   `DJS_Setup` translates its defaults only from `after_setup_theme` on, in the admin area too. Plugins load before that there as well; a setup created while loading (the extensions plugin does) translated at once, and WordPress logged "Translation loading for the `djs-wallstreet-pro-extensions` domain was triggered too early" on every admin request.
-   Saved values win over the translated defaults again when the translation comes late (setup created before `after_setup_theme`, e.g. on the website). The late translation wrote the defaults over the saved values too; in a language without a translation of the defaults (English) it stayed that way, and own texts showed the default again.
-   The marker "defaults translated" is a property of its own and no longer one of the keys of the setup.

### Tests

-   `tests/setup-translations.test.php`: no translation before `after_setup_theme` (website, admin), saved values and translated defaults in English and German, created early and late.

## 1.0.3

### Fixed

-   Files are included with their full path (`__DIR__`). A bare file name is looked up in the current working directory first: running WP-CLI from the theme folder loaded the theme's `functions.php` instead of the plugin's and stopped with `Class "DJS_Base" not found`.
-   Plugin folder behind a symlink: the loader `mu-plugins/djs-core-loader.php` registers the real path of `core.php` (`wp_register_plugin_realpath()`, as WordPress does for active plugins) before loading it. Before, `plugin_basename()` returned the whole resolved path, so `DJS_CORE_PLUGIN` and the plugin URLs were wrong, and the next loader refresh wrote that wrong path into the loader. Existing loaders are brought up to date on the next admin request.
-   No loader is written when `core.php` is not found under `wp-content/plugins`; the reason goes to the error log.
-   Translations of every plugin built on `DJS_Base` (post-types, extensions, AngularJS, multilingual) were not found when the plugin folder is a symlink to a folder with another name (a working copy, a checkout of a branch): the language path used the name of the target folder. Language path and plugin name now come from the new `djs_plugin_folder()`, which uses the folder name below `wp-content/plugins`.

### Tests

-   `tests/includes.test.php` fails on any `include`/`require` with a relative path.
-   `tests/plugin-folder.test.php` checks `djs_plugin_folder()` and the text domain path and plugin name of `DJS_Base` for a plugin behind a symlink (real WordPress `plugin_basename()`).
-   `tests/mu-plugin.test.php` checks in a real WordPress `plugin.php` that `core.php` behind a symlink knows its path below `wp-content/plugins`, and that no loader is written without `core.php`.

## 1.0.2

### Fixed

-   The loader `mu-plugins/djs-core-loader.php` only loads `core.php` if it exists. Before, deleting the plugin folder without deactivating the plugin first broke every request in the network with a fatal error.
-   An existing loader is brought up to date in the admin area (users with `manage_network_plugins`, on a single site `activate_plugins`) when its content differs; before, it was only written on activation. A missing loader is not created again.
-   `Update URI` pointed to the releases of the post-types plugin instead of this plugin.

### Tests

-   `tests/mu-plugin.test.php` runs the generated loader in its own PHP process with and without the plugin folder and checks the refresh rules.

## 1.0.1

### Security

-   `sanitize_link_field()` now runs through `wp_kses()` and only keeps `<a>` with `href`, `title`, `target` and `rel`. Before, `strip_tags()` kept every attribute of `<a>` (e.g. `onmouseover`, `style`) and unquoted `href=javascript:` passed. On multisite this let site admins without `unfiltered_html` put script into Customizer texts that use this callback (footer, external-content notices).
-   Deactivating the plugin on a single site of a multisite no longer deletes the network-wide loader `mu-plugins/djs-core-loader.php`; only a network-wide deactivation by a user with `manage_network_plugins` (or a deactivation on a single-site install) removes it.
-   The loader is written atomically (temporary file + rename), so no request can load a half-written file.
-   Every PHP file stops when called directly (`ABSPATH` guard).

### Tests

-   `tests/sanitizer.test.php` (real WordPress `kses`, no database) and `tests/mu-plugin.test.php`.
