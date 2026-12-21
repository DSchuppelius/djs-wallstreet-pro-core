<?php
/*
Plugin Name: DJS-Wallstreet-Pro Core
Plugin URI: https://github.com/DSchuppelius/djs-wallstreet-pro-core
Update URI: https://github.com/DSchuppelius/djs-wallstreet-pro-core/releases/latest/
Description: Core plugin for DJS-Wallstreet-Pro theme and extensions. Provides shared functionalities and the DJS_Base class.
Version: 1.1.0
Author: Daniel Jörg Schuppelius
Author URI: https://schuppelius.org
License: GNU General Public License v3 or later
License URI: http://www.gnu.org/licenses/gpl.html
Text Domain: djs-wallstreet-pro-core
Domain Path: /languages/
*/
defined('ABSPATH') or die('Hm, Are you ok?');

// Pfade ab diesem Ordner: ein Dateiname allein wird zuerst im Arbeitsverzeichnis gesucht - ein
// Aufruf von WP-CLI im Ordner des Themes lud so dessen functions.php
require_once __DIR__ . "/functions.php";
require_once __DIR__ . "/create_mu_plugin.php";

if (!class_exists('DJS_Wallstreet_Pro_Core')) {
    final class DJS_Wallstreet_Pro_Core extends DJS_Base {
        private static $instance = null;

        // @return plugin|null
        public static function instance() {
            // Store the instance locally to avoid private static replication

            // Only run these methods if they haven't been ran previously
            if (null === static::$instance) {
                static::$instance = new DJS_Wallstreet_Pro_Core();
                static::$instance->setup_globals();

                add_action('plugins_loaded', [static::$instance, 'load_plugin_textdomain']);
            }

            // Always return the instance
            return static::$instance;
        }

        protected function setup_globals() {
            parent::setup_globals();
            /** Versions **********************************************************/
            $this->version = '1.1.0';
        }
    }
}

DJS_Wallstreet_Pro_Core::instance();

// Datenbank-Aktualisierung von WordPress im Netzwerk mit der Anmeldung des Benutzers - ein versteckter
// Login liess sie sonst ins Leere laufen. Ist eine zweite, aeltere Kopie des Plugins zuerst geladen
// (Hinweis aus functions.php), fehlt die Klasse.
if (class_exists('DJS_DB_Upgrade')) {
    DJS_DB_Upgrade::register();
}

// Beim Aktivieren des Plugins das MU-Plugin erstellen
register_activation_hook(__FILE__, 'djs_create_mu_plugin');
// Beim Deaktivieren des Plugins das MU-Plugin entfernen - der Loader gilt fuer das ganze Netzwerk
register_deactivation_hook(__FILE__, 'djs_remove_mu_plugin');
// Nach einem Update einen vorhandenen, veralteten Loader erneuern
add_action('admin_init', 'djs_refresh_mu_plugin');
