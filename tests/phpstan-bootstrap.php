<?php
/*
 * Created on   : Wed Dec 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : phpstan-bootstrap.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
// Nur fuer PHPStan (phpstan.neon.dist): Konstanten, die erst zur Laufzeit feststehen, weil WordPress
// den Ordner des Plugins liefert. Ohne sie haelt die Analyse jede Verwendung fuer einen Fehler.
if (PHP_SAPI !== "cli") {
    exit;
}

define("WPINC", "wp-includes");
define("DJS_CORE_PLUGIN", "djs-wallstreet-pro-core");
define("DJS_CORE_PLUGIN_DIR", dirname(__DIR__) . "/");
define("DJS_CORE_PLUGIN_DIR_URI", "https://example.org/wp-content/plugins/djs-wallstreet-pro-core/");
define("DJS_CORE_PLUGIN_ASSETS_PATH", DJS_CORE_PLUGIN_DIR . "assets/");
define("DJS_CORE_PLUGIN_ASSETS_PATH_URI", DJS_CORE_PLUGIN_DIR_URI . "assets/");
define("DJS_CORE_PLUGIN_CLASSES_PATH", DJS_CORE_PLUGIN_DIR . "classes/");
define("DJS_CORE_PLUGIN_FUNCTIONS_PATH", DJS_CORE_PLUGIN_DIR . "functions/");
