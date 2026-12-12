<?php
/*
 * Created on   : Fri Dec 11 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mu-plugin.test.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 *
 * Tests fuer create_mu_plugin.php (Loader im Ordner mu-plugins), ohne Datenbank:
 *   php tests/mu-plugin.test.php [wordpress-verzeichnis]
 * Der Fall "Plugin hinter einem Symlink" nutzt plugin_basename() aus der WordPress-Installation, in
 * der das Plugin liegt (oder der angegebenen); ohne sie entfaellt nur dieser Teil.
 * Rueckgabewert 1, wenn eine Pruefung fehlschlaegt.
 */
if (PHP_SAPI !== "cli") {
    exit;
}

$content_dir = sys_get_temp_dir() . "/djs-core-test-" . getmypid();
define("ABSPATH", __DIR__ . "/");
define("WP_CONTENT_DIR", $content_dir);
define("WP_PLUGIN_DIR", $content_dir . "/plugins");
define("DJS_CORE_PLUGIN", "djs-wallstreet-pro-core");
$wordpress = rtrim($argv[1] ?? dirname(__DIR__, 4), "/") . "/";

// Nur, was die geprueften Funktionen brauchen
$multisite = false;
$caps = [];
function is_multisite(): bool { global $multisite; return $multisite; }
function current_user_can(string $cap): bool { global $caps; return in_array($cap, $caps, true); }

require dirname(__DIR__) . "/create_mu_plugin.php";

$failed = 0;
$passed = 0;
function check(string $name, $actual, $expected): void {
    global $failed, $passed;
    if ($actual === $expected) {
        $passed++;
        return;
    }
    $failed++;
    echo "FEHLER: $name\n  erwartet: " . var_export($expected, true) . "\n  erhalten: " . var_export($actual, true) . "\n";
}

$loader = $content_dir . "/mu-plugins/djs-core-loader.php";
$core = WP_PLUGIN_DIR . "/djs-wallstreet-pro-core/core.php";
ini_set("error_log", $content_dir . "-error.log");

// ---------- Anlegen ----------
djs_create_mu_plugin();
check("ohne core.php unter WP_PLUGIN_DIR kein Loader", is_file($loader), false);
mkdir(dirname($core), 0755, true);
file_put_contents($core, "<?php echo 'core-';");
djs_create_mu_plugin();
check("Loader angelegt", is_file($loader), true);
check("Loader laedt das Plugin", str_contains((string) @file_get_contents($loader), "require_once WP_PLUGIN_DIR . '/djs-wallstreet-pro-core/core.php';"), true);
check("Loader meldet vorher den echten Pfad an", str_contains((string) @file_get_contents($loader), "wp_register_plugin_realpath(WP_PLUGIN_DIR . '/djs-wallstreet-pro-core/core.php');\n    require_once"), true);
check("keine Zwischendatei bleibt liegen", glob($content_dir . "/mu-plugins/*.tmp"), []);
file_put_contents($loader, "<?php // alt");
djs_create_mu_plugin();
check("veralteter Loader wird ersetzt", str_contains((string) file_get_contents($loader), "djs-wallstreet-pro-core/core.php"), true);

// ---------- Entfernen ----------
$multisite = true;
$caps = ["activate_plugins"];
djs_remove_mu_plugin(false);
check("Multisite: Deaktivieren auf einer Seite laesst den Loader stehen", is_file($loader), true);
djs_remove_mu_plugin(true);
check("Multisite: netzwerkweit ohne manage_network_plugins laesst ihn stehen", is_file($loader), true);
$caps = ["activate_plugins", "manage_network_plugins"];
djs_remove_mu_plugin(true);
check("Multisite: netzwerkweit deaktiviert entfernt ihn", is_file($loader), false);

djs_create_mu_plugin();
$multisite = false;
$caps = ["activate_plugins"];
djs_remove_mu_plugin(false);
check("Einzelseite: Deaktivieren entfernt ihn", is_file($loader), false);

// ---------- Loader selbst ----------
// Laeuft in einem eigenen PHP-Prozess wie in WordPress: ABSPATH und WP_PLUGIN_DIR gesetzt,
// wp_register_plugin_realpath() aus wp-includes/plugin.php vorhanden (hier: meldet sich).
$run_loader = static function (string $plugin_dir) use ($loader): array {
    $code = "define('ABSPATH', '/'); define('WP_PLUGIN_DIR', " . var_export($plugin_dir, true) . "); function wp_register_plugin_realpath(\$f) { echo 'realpath-'; return true; } require " . var_export($loader, true) . "; echo 'ende';";
    exec(escapeshellarg(PHP_BINARY) . " -d display_errors=1 -r " . escapeshellarg($code) . " 2>&1", $out, $status);
    return [$status, implode("\n", $out)];
};
$multisite = false;
$caps = [];
djs_create_mu_plugin();
[$status, $out] = $run_loader(WP_PLUGIN_DIR);
check("Loader mit Plugin: meldet den Pfad an, laedt core.php", [$status, $out], [0, "realpath-core-ende"]);
rename(dirname($core), dirname($core) . "-weg");
[$status, $out] = $run_loader(WP_PLUGIN_DIR);
check("Loader ohne Plugin-Ordner: kein Fatal Error", [$status, $out], [0, "ende"]);
rename(dirname($core) . "-weg", dirname($core));

// Plugin hinter einem Symlink: core.php fragt plugin_basename() nach seinem Weg (davon haengen der
// Loader und die Textdomain ab). Ohne Anmeldung des echten Pfads kaeme der ganze Pfad zurueck.
if (is_file($wordpress . "wp-includes/plugin.php") && function_exists("symlink")) {
    $echt = $content_dir . "/echt/djs-wallstreet-pro-core";
    $verweis = $content_dir . "/plugins-link";
    mkdir($echt, 0755, true);
    mkdir($verweis, 0755, true);
    symlink($echt, $verweis . "/djs-wallstreet-pro-core");
    file_put_contents($echt . "/core.php", "<?php echo plugin_basename(__FILE__), '|';");
    $basename = static function (string $loader_code) use ($wordpress, $verweis, $content_dir): string {
        file_put_contents($content_dir . "/loader-test.php", $loader_code);
        $code = "define('ABSPATH', " . var_export($wordpress, true) . "); define('WPINC', 'wp-includes'); define('WP_PLUGIN_DIR', " . var_export($verweis, true) . "); define('WPMU_PLUGIN_DIR', " . var_export($content_dir . "/mu-plugins", true) . ");"
            . " \$GLOBALS['wp_plugin_paths'] = []; require ABSPATH . WPINC . '/plugin.php'; require ABSPATH . WPINC . '/functions.php'; require " . var_export($content_dir . "/loader-test.php", true) . ";";
        exec(escapeshellarg(PHP_BINARY) . " -d display_errors=1 -r " . escapeshellarg($code) . " 2>&1", $out);
        return implode("\n", $out);
    };
    check("Symlink: core.php kennt seinen Weg unter WP_PLUGIN_DIR", $basename(djs_mu_plugin_code()), "djs-wallstreet-pro-core/core.php|");
    $ohne = str_replace("    wp_register_plugin_realpath(WP_PLUGIN_DIR . '/djs-wallstreet-pro-core/core.php');\n", "", djs_mu_plugin_code());
    check("Symlink: Loader ohne Anmeldung (vor 1.0.3) lieferte den ganzen Pfad", $basename($ohne), ltrim($echt, "/") . "/core.php|");
    unlink($verweis . "/djs-wallstreet-pro-core");
    unlink($echt . "/core.php");
    rmdir($echt);
    rmdir(dirname($echt));
    rmdir($verweis);
    unlink($content_dir . "/loader-test.php");
} else {
    echo "Hinweis: WordPress nicht gefunden ($wordpress) - Symlink-Fall uebersprungen\n";
}

// ---------- Erneuern nach einem Update ----------
file_put_contents($loader, "<?php // alt");
djs_refresh_mu_plugin();
check("Erneuern ohne Recht laesst den alten Loader", file_get_contents($loader), "<?php // alt");
$caps = ["activate_plugins"];
djs_refresh_mu_plugin();
check("Erneuern ersetzt den veralteten Loader", file_get_contents($loader), djs_mu_plugin_code());
$multisite = true;
file_put_contents($loader, "<?php // alt");
djs_refresh_mu_plugin();
check("Multisite: Erneuern nur mit manage_network_plugins", file_get_contents($loader), "<?php // alt");
$caps = ["activate_plugins", "manage_network_plugins"];
djs_refresh_mu_plugin();
check("Multisite: Erneuern mit manage_network_plugins", file_get_contents($loader), djs_mu_plugin_code());
unlink($loader);
djs_refresh_mu_plugin();
check("Fehlender Loader wird nicht neu angelegt", is_file($loader), false);

array_map("unlink", glob($content_dir . "/mu-plugins/*") ?: []);
@rmdir($content_dir . "/mu-plugins");
@unlink($core);
@rmdir(dirname($core));
@rmdir(WP_PLUGIN_DIR);
@rmdir($content_dir);
@unlink($content_dir . "-error.log");

echo ($failed ? "$failed von " . ($failed + $passed) . " Pruefungen fehlgeschlagen\n" : "$passed Pruefungen bestanden\n");
exit($failed ? 1 : 0);
