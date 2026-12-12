<?php
/*
 * Created on   : Sat Dec 12 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : setup-translations.test.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 *
 * Tests fuer die Uebersetzung der Vorgaben in DJS_Setup, ohne WordPress:
 *   php tests/setup-translations.test.php
 * WordPress meldet seit 6.7 jede Uebersetzung vor after_setup_theme ("too early"); auch im
 * Adminbereich laden Plugins davor. Wird ein Setup frueher angelegt, uebersetzt es seine Vorgaben
 * erst dort - gespeicherte Werte (wallstreet_pro_options) gelten trotzdem, in jeder Sprache.
 * Rueckgabewert 1, wenn eine Pruefung fehlschlaegt.
 */
if (PHP_SAPI !== "cli") {
    exit;
}

define("ABSPATH", __DIR__ . "/");

// Nur, was DJS_Setup braucht: Aktionen, die der Test selbst ausloest, und eine Option im Speicher
$actions = [];
$done = [];
$admin = false;
$option = [];
$dictionary = [];
$early = 0;
function add_action(string $hook, $callback, int $priority = 10): void { global $actions; $actions[$hook][$priority][] = $callback; }
function did_action(string $hook): int { global $done; return $done[$hook] ?? 0; }
function is_admin(): bool { global $admin; return $admin; }
function get_option(string $name, $default = false) { global $option; return $name === "wallstreet_pro_options" ? $option : $default; }
function wp_parse_args($args, $defaults = []): array { return array_merge($defaults, (array) $args); }
function sanitize_boolean_field($value): bool { return filter_var($value, FILTER_VALIDATE_BOOLEAN); }
function esc_html__(string $text, string $domain = "default"): string {
    global $dictionary, $early;
    if (!did_action("after_setup_theme")) {
        $early++;
    }
    return $dictionary[$text] ?? $text;
}
function fire(string $hook): void {
    global $actions, $done;
    $done[$hook] = ($done[$hook] ?? 0) + 1;
    $callbacks_by_priority = $actions[$hook] ?? [];
    ksort($callbacks_by_priority);
    foreach ($callbacks_by_priority as $callbacks) {
        foreach ($callbacks as $callback) {
            $callback();
        }
    }
}

require dirname(__DIR__) . "/classes/djs_setup.php";

final class Probe_Setup extends DJS_Setup {
    public static function instance() {
        $instance = new self();
        $instance->load_current_setup();
        return $instance;
    }

    protected function get_initial_setup() {
        return ["title" => "Hello", "text" => "World", "enabled" => true, "count" => 3];
    }

    protected function get_translated_setup() {
        return ["title" => esc_html__("Hello", "probe"), "text" => esc_html__("World", "probe")];
    }
}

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

// Eine Anfrage: Setup anlegen (frueh oder spaet), dann die Aktionen bis init
function request(string $name, array $words, array $saved, bool $in_admin, bool $late, callable $checks): void {
    global $actions, $done, $admin, $option, $dictionary, $early;
    [$actions, $done, $admin, $option, $dictionary, $early] = [[], [], $in_admin, $saved, $words, 0];
    if ($late) {
        fire("after_setup_theme");
    }
    $setup = Probe_Setup::instance();
    check("$name: vor after_setup_theme nichts uebersetzt", $early, 0);
    if (!$late) {
        fire("after_setup_theme");
    }
    fire("init");
    $checks($setup, $name);
    // Ein zweiter Abruf liefert dasselbe (get() laedt bei Bedarf neu)
    $checks($setup, "$name (erneut)");
}

$german = ["Hello" => "Hallo", "World" => "Welt"];
$saved = ["title" => "Eigener Titel", "enabled" => false];
foreach ([[false, false, "Website"], [true, false, "Admin"], [false, true, "nach after_setup_theme"]] as [$in_admin, $late, $where]) {
    request("$where, englisch, gespeichert", [], $saved, $in_admin, $late, function ($setup, $name) {
        check("$name: gespeicherter Titel", $setup->get("title"), "Eigener Titel");
        check("$name: Vorgabe ohne gespeicherten Wert", $setup->get("text"), "World");
        check("$name: gespeicherter Schalter", $setup->get("enabled"), false);
        check("$name: Zahl aus der Vorgabe", $setup->get("count"), 3);
    });
    request("$where, deutsch, gespeichert", $german, $saved, $in_admin, $late, function ($setup, $name) {
        check("$name: gespeicherter Titel", $setup->get("title"), "Eigener Titel");
        check("$name: uebersetzte Vorgabe", $setup->get("text"), "Welt");
        check("$name: uebersetzte Vorgabe ueber __get", $setup->title, "Hallo");
        check("$name: gespeicherter Schalter", $setup->get("enabled"), false);
    });
    request("$where, deutsch, nichts gespeichert", $german, [], $in_admin, $late, function ($setup, $name) {
        check("$name: uebersetzter Titel", $setup->get("title"), "Hallo");
        check("$name: Schalter aus der Vorgabe", $setup->get("enabled"), true);
    });
}

echo ($failed ? "$failed von " . ($failed + $passed) . " Pruefungen fehlgeschlagen\n" : "$passed Pruefungen bestanden\n");
exit($failed ? 1 : 0);
