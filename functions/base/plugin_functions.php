<?php
/*
 * Created on   : Sat Dec 12 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : plugin_functions.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

if (!function_exists('djs_plugin_folder')) {
    /**
     * Ordner eines Plugins unter wp-content/plugins, ermittelt aus einer Datei in dessen oberstem
     * Ordner - der Hauptdatei oder functions.php (__FILE__ ist immer der echte Pfad). Liegt das
     * Plugin hinter einem Symlink, kennt plugin_basename() den Namen des Verweises, sobald WordPress
     * den echten Pfad angemeldet hat - fuer aktive Plugins und fuer den Kern ueber seinen MU-Loader
     * (ab 1.0.3). Ohne Anmeldung kaeme der ganze Pfad zurueck; dann gilt der Name des echten Ordners.
     */
    function djs_plugin_folder(string $file): string {
        $folder = dirname(plugin_basename($file));
        return $folder !== "." && is_dir(WP_PLUGIN_DIR . "/" . $folder) ? $folder : basename(dirname($file));
    }
}
?>
