# Changelog

## 1.0.1

### Security

-   `sanitize_link_field()` now runs through `wp_kses()` and only keeps `<a>` with `href`, `title`, `target` and `rel`. Before, `strip_tags()` kept every attribute of `<a>` (e.g. `onmouseover`, `style`) and unquoted `href=javascript:` passed. On multisite this let site admins without `unfiltered_html` put script into Customizer texts that use this callback (footer, external-content notices).
-   Deactivating the plugin on a single site of a multisite no longer deletes the network-wide loader `mu-plugins/djs-core-loader.php`; only a network-wide deactivation by a user with `manage_network_plugins` (or a deactivation on a single-site install) removes it.
-   The loader is written atomically (temporary file + rename), so no request can load a half-written file.
-   Every PHP file stops when called directly (`ABSPATH` guard).

### Tests

-   `tests/sanitizer.test.php` (real WordPress `kses`, no database) and `tests/mu-plugin.test.php`.
