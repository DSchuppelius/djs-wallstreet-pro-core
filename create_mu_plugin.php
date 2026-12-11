<?php
/*
 * Created on   : Fri Oct 15 2024
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : create_mu_plugin.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

function djs_create_mu_plugin() {
    $my_plugin = DJS_CORE_PLUGIN . '/core.php';
    $mu_plugin_dir = WP_CONTENT_DIR . '/mu-plugins/';
    $mu_plugin_file = $mu_plugin_dir . 'djs-core-loader.php';

    if (!is_dir($mu_plugin_dir)) {
        mkdir($mu_plugin_dir, 0755, true);
    }

    $mu_plugin_code = <<<PHP
<?php
/**
 * Loader for DJS-Wallstreet-Pro-Core
 */

if (defined('ABSPATH')) {
    require_once WP_PLUGIN_DIR . '/{$my_plugin}';
}
PHP;

    if (!file_exists($mu_plugin_file) || file_get_contents($mu_plugin_file) !== $mu_plugin_code) {
        // Atomar schreiben: Jede Anfrage im Netzwerk laedt diese Datei - eine halb geschriebene
        // Fassung waere ein Fatal Error auf allen Seiten. WordPress laedt aus mu-plugins nur *.php.
        $tmp_file = $mu_plugin_file . '.' . uniqid('', true) . '.tmp';
        if (file_put_contents($tmp_file, $mu_plugin_code) === strlen($mu_plugin_code) && rename($tmp_file, $mu_plugin_file)) {
            error_log('DJS-Wallstreet-Pro-Core MU-Plugin created');
        } else {
            if (file_exists($tmp_file)) {
                unlink($tmp_file);
            }
            error_log('DJS-Wallstreet-Pro-Core MU-Plugin could not be written: ' . $mu_plugin_file);
        }
    }
}

/**
 * Entfernt den Loader beim Deaktivieren. Im Multisite laedt er das Plugin fuer alle Seiten des
 * Netzwerks; ein Site-Admin, der es nur auf seiner Seite deaktiviert, darf ihn deshalb nicht loeschen.
 *
 * @param bool $network_wide true, wenn das Plugin in der Netzwerkverwaltung deaktiviert wird
 */
function djs_remove_mu_plugin($network_wide = false) {
    if (is_multisite() && (!$network_wide || !current_user_can('manage_network_plugins'))) {
        return;
    }

    $mu_plugin_file = WP_CONTENT_DIR . '/mu-plugins/djs-core-loader.php';
    if (file_exists($mu_plugin_file)) {
        unlink($mu_plugin_file);
    }
}
