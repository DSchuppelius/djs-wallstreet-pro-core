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

function djs_mu_plugin_file(): string {
    return WP_CONTENT_DIR . '/mu-plugins/djs-core-loader.php';
}

/**
 * Inhalt des Loaders. Er prueft, ob das Plugin noch da ist: Wird der Plugin-Ordner geloescht, ohne
 * das Plugin vorher zu deaktivieren, liefe sonst jede Anfrage im Netzwerk in einen Fatal Error.
 * Vor dem Laden meldet er den echten Pfad an, wie WordPress bei aktiven Plugins - liegt der Ordner
 * hinter einem Symlink, kennt plugin_basename() sonst nur den aufgeloesten Pfad.
 */
function djs_mu_plugin_code(): string {
    $my_plugin = DJS_CORE_PLUGIN . '/core.php';

    return <<<PHP
<?php
/**
 * Loader for DJS-Wallstreet-Pro-Core
 */

if (defined('ABSPATH') && is_file(WP_PLUGIN_DIR . '/{$my_plugin}')) {
    wp_register_plugin_realpath(WP_PLUGIN_DIR . '/{$my_plugin}');
    require_once WP_PLUGIN_DIR . '/{$my_plugin}';
}
PHP;
}

/**
 * Schreibt den Loader, wenn er fehlt oder veraltet ist.
 */
function djs_create_mu_plugin() {
    $mu_plugin_file = djs_mu_plugin_file();
    $mu_plugin_dir = dirname($mu_plugin_file);
    $mu_plugin_code = djs_mu_plugin_code();

    // Nie ein Loader, der ins Leere zeigt: das Plugin kaeme dann erst nach Plugins, die es brauchen
    if (!is_file(WP_PLUGIN_DIR . '/' . DJS_CORE_PLUGIN . '/core.php')) {
        error_log('DJS-Wallstreet-Pro-Core MU-Plugin not written, core.php not found in ' . WP_PLUGIN_DIR . '/' . DJS_CORE_PLUGIN);
        return;
    }

    if (!is_dir($mu_plugin_dir)) {
        mkdir($mu_plugin_dir, 0755, true);
    }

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
 * Bringt einen vorhandenen Loader nach einem Update auf den neuen Stand - geschrieben wird er sonst
 * nur beim Aktivieren. Fehlt er, bleibt er weg (das Plugin wurde dann bewusst deaktiviert). Nur fuer
 * Nutzer, die Plugins im ganzen Netzwerk bzw. auf der Einzelseite verwalten duerfen.
 */
function djs_refresh_mu_plugin() {
    if (!current_user_can(is_multisite() ? 'manage_network_plugins' : 'activate_plugins')) {
        return;
    }
    $mu_plugin_file = djs_mu_plugin_file();
    if (is_file($mu_plugin_file) && file_get_contents($mu_plugin_file) !== djs_mu_plugin_code()) {
        djs_create_mu_plugin();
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

    $mu_plugin_file = djs_mu_plugin_file();
    if (file_exists($mu_plugin_file)) {
        unlink($mu_plugin_file);
    }
}
