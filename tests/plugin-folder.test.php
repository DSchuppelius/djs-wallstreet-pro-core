<?php
/*
 * Created on   : Sat Dec 12 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : plugin-folder.test.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 *
 * Tests fuer djs_plugin_folder() und die Wege in DJS_Base (Textdomain, Plugin-Name), ohne Datenbank:
 *   php tests/plugin-folder.test.php [wordpress-verzeichnis]
 * Nutzt plugin_basename() aus der WordPress-Installation, in der das Plugin liegt (oder der
 * angegebenen). Geprueft wird ein Plugin hinter einem Symlink, dessen Ziel anders heisst als der
 * Verweis (Arbeitskopie, Checkout eines Zweigs): vor 1.0.3 suchte DJS_Base die Uebersetzungen unter
 * dem Namen des Ziels und fand keine.
 * Rueckgabewert 1, wenn eine Pruefung fehlschlaegt.
 */
if (PHP_SAPI !== "cli") {
    exit;
}

$wordpress = rtrim($argv[1] ?? dirname(__DIR__, 4), "/") . "/";
if (!is_file($wordpress . "wp-includes/plugin.php") || !function_exists("symlink")) {
    echo "WordPress nicht gefunden ($wordpress) - Test uebersprungen\n";
    exit(0);
}

$content_dir = sys_get_temp_dir() . "/djs-core-folder-test-" . getmypid();
define("ABSPATH", $wordpress);
define("WPINC", "wp-includes");
define("WP_CONTENT_DIR", $content_dir);
define("WP_PLUGIN_DIR", $content_dir . "/plugins");
define("WPMU_PLUGIN_DIR", $content_dir . "/mu-plugins");
$GLOBALS["wp_plugin_paths"] = [];
require ABSPATH . WPINC . "/plugin.php";
require ABSPATH . WPINC . "/functions.php";
require ABSPATH . WPINC . "/formatting.php";

// Nur, was DJS_Base dazu braucht: die Adresse ist hier gleich, die Textdomain wird mitgeschrieben
function plugins_url($path = "", $plugin = ""): string { return "http://test/wp-content/plugins/" . ltrim($path, "/"); }
$textdomains = [];
function load_plugin_textdomain($domain, $deprecated = false, $path = false): bool {
    global $textdomains;
    $textdomains[] = [$domain, $path];
    return true;
}

require dirname(__DIR__) . "/functions/base/plugin_functions.php";
require dirname(__DIR__) . "/classes/djs_base.php";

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

// Hauptdatei eines Plugins: ruft setup_globals() selbst auf, denn DJS_Base nimmt die Datei des Aufrufs
function plugin_main(string $class): string {
    return "<?php\nfinal class $class extends DJS_Base {\n    public static function instance() { return new self(); }\n"
        . "    public function start(): array { \$this->setup_globals(); \$this->load_plugin_textdomain(); return [\$this->plugin_name, \$this->basename]; }\n}\n";
}

// Ein Plugin in seinem Ordner, eines hinter einem Symlink auf einen anders benannten Ordner
$plain = WP_PLUGIN_DIR . "/djs-plain";
$target = $content_dir . "/checkout/djs-linked-main";
$link = WP_PLUGIN_DIR . "/djs-linked";
mkdir($plain, 0755, true);
mkdir($target, 0755, true);
symlink($target, $link);
file_put_contents($plain . "/plain.php", plugin_main("Plain_Plugin"));
file_put_contents($target . "/linked.php", plugin_main("Linked_Plugin"));

// ---------- djs_plugin_folder ----------
check("Ordner ohne Symlink", djs_plugin_folder($plain . "/plain.php"), "djs-plain");
check("Symlink ohne Anmeldung: Name des echten Ordners", djs_plugin_folder($target . "/linked.php"), "djs-linked-main");
check("Symlink ohne Anmeldung: plugin_basename() liefert den ganzen Pfad", plugin_basename($target . "/linked.php"), ltrim($target, "/") . "/linked.php");
wp_register_plugin_realpath($link . "/linked.php");
check("Symlink angemeldet: Name des Verweises", djs_plugin_folder($target . "/linked.php"), "djs-linked");

// ---------- DJS_Base ----------
require $plain . "/plain.php";
require $link . "/linked.php";
check("DJS_Base ohne Symlink: Name und Basisname", Plain_Plugin::instance()->start(), ["djs-plain", "djs-plain/plain.php"]);
check("DJS_Base ohne Symlink: Textdomain aus dem Ordner", array_pop($textdomains), ["djs-plain", "djs-plain/languages"]);
check("DJS_Base hinter Symlink: Name und Basisname des Verweises", Linked_Plugin::instance()->start(), ["djs-linked", "djs-linked/linked.php"]);
check("DJS_Base hinter Symlink: Textdomain unter dem Verweis, nicht dem Ziel", array_pop($textdomains), ["djs-linked", "djs-linked/languages"]);

unlink($link);
array_map("unlink", [$plain . "/plain.php", $target . "/linked.php"]);
array_map("rmdir", [$plain, $target, dirname($target), WP_PLUGIN_DIR, $content_dir]);

echo ($failed ? "$failed von " . ($failed + $passed) . " Pruefungen fehlgeschlagen\n" : "$passed Pruefungen bestanden\n");
exit($failed ? 1 : 0);
