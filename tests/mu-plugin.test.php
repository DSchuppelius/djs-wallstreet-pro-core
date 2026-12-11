<?php
/*
 * Created on   : Fri Dec 11 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mu-plugin.test.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 *
 * Tests fuer create_mu_plugin.php (Loader im Ordner mu-plugins), ohne WordPress: php tests/mu-plugin.test.php
 * Rueckgabewert 1, wenn eine Pruefung fehlschlaegt.
 */
if (PHP_SAPI !== "cli") {
    exit;
}

$content_dir = sys_get_temp_dir() . "/djs-core-test-" . getmypid();
define("ABSPATH", __DIR__ . "/");
define("WP_CONTENT_DIR", $content_dir);
define("DJS_CORE_PLUGIN", "djs-wallstreet-pro-core");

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
ini_set("error_log", $content_dir . "-error.log");

// ---------- Anlegen ----------
djs_create_mu_plugin();
check("Loader angelegt", is_file($loader), true);
check("Loader laedt das Plugin", str_contains((string) @file_get_contents($loader), "require_once WP_PLUGIN_DIR . '/djs-wallstreet-pro-core/core.php';"), true);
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

array_map("unlink", glob($content_dir . "/mu-plugins/*") ?: []);
@rmdir($content_dir . "/mu-plugins");
@rmdir($content_dir);
@unlink($content_dir . "-error.log");

echo ($failed ? "$failed von " . ($failed + $passed) . " Pruefungen fehlgeschlagen\n" : "$passed Pruefungen bestanden\n");
exit($failed ? 1 : 0);
