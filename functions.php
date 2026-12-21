<?php
/*
 * Created on   : Fri Sep 16 2022
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : functions.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

require_once __DIR__ . "/functions/base/plugin_functions.php";

if (!defined('DJS_CORE_PLUGIN_DIR')) {
    // Ordner unter wp-content/plugins, auch hinter einem Symlink (djs_plugin_folder)
    define("DJS_CORE_PLUGIN", djs_plugin_folder(__FILE__));
    define("DJS_CORE_PLUGIN_DIR", plugin_dir_path(__FILE__));
    define("DJS_CORE_PLUGIN_DIR_URI", plugin_dir_url(__FILE__));
    define("DJS_CORE_PLUGIN_ASSETS_PATH", trailingslashit(DJS_CORE_PLUGIN_DIR . "assets"));
    define("DJS_CORE_PLUGIN_ASSETS_PATH_URI", trailingslashit(DJS_CORE_PLUGIN_DIR_URI . "assets"));
    define("DJS_CORE_PLUGIN_CLASSES_PATH", trailingslashit(DJS_CORE_PLUGIN_DIR . "classes"));
    define("DJS_CORE_PLUGIN_FUNCTIONS_PATH", trailingslashit(DJS_CORE_PLUGIN_DIR . "functions"));
} elseif (DJS_CORE_PLUGIN_DIR != plugin_dir_path(__FILE__)) {
    add_action('admin_notices', function() { echo "<div class='error'><p>" . sprintf(esc_html__("%s detected a conflict; please deactivate the plugin located in %s.", DJS_CORE_PLUGIN), DJS_CORE_PLUGIN, DJS_CORE_PLUGIN_DIR) . "</p></div>"; });
    return;
}

require_once DJS_CORE_PLUGIN_CLASSES_PATH . "djs_base.php";
require_once DJS_CORE_PLUGIN_CLASSES_PATH . "djs_setup.php";
require_once DJS_CORE_PLUGIN_CLASSES_PATH . "djs_db_upgrade.php";

require_once(DJS_CORE_PLUGIN_FUNCTIONS_PATH . "base/sanitizer_functions.php");
require_once(DJS_CORE_PLUGIN_FUNCTIONS_PATH . "base/url_functions.php");
require_once DJS_CORE_PLUGIN_FUNCTIONS_PATH . "base/web_functions.php";

require_once DJS_CORE_PLUGIN_FUNCTIONS_PATH . "coloring/checkcolor_functions.php";
require_once DJS_CORE_PLUGIN_FUNCTIONS_PATH . "coloring/colorstring_functions.php";

require_once DJS_CORE_PLUGIN_FUNCTIONS_PATH . "theme/theme_functions.php";
?>
