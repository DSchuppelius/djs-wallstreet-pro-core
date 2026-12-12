<?php
/*
 * Created on   : Sat Dec 12 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : setup-translations.test.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 *
 * Tests fuer DJS_Setup (Vorgaben, Uebersetzung, get()), ohne WordPress:
 *   php tests/setup-translations.test.php
 * WordPress meldet seit 6.7 jede Uebersetzung vor after_setup_theme ("too early"); auch im
 * Adminbereich laden Plugins davor. Wird ein Setup frueher angelegt, uebersetzt es seine Vorgaben
 * erst dort - gespeicherte Werte (wallstreet_pro_options) gelten trotzdem, in jeder Sprache.
 * get() liest den gespeicherten Wert bei jedem Aufruf frisch (Customizer-Vorschau, Aenderung in
 * derselben Anfrage) und baut die Vorgaben dafuer nicht neu.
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
    // Wie oft wurden Vorgaben und Uebersetzungen gebaut?
    public static int $built = 0;
    public static int $translated = 0;

    public static function instance() {
        $instance = new self();
        $instance->load_current_setup();
        return $instance;
    }

    protected function get_initial_setup() {
        self::$built++;
        return ["title" => "Hello", "text" => "World", "enabled" => true, "count" => 3];
    }

    protected function get_translated_setup() {
        self::$translated++;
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
    // Ein zweiter Abruf liefert dasselbe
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

// ---------- get(): frisch aus der Option, Vorgaben nur einmal gebaut ----------
[$actions, $done, $admin, $option, $dictionary, $early] = [[], [], false, ["title" => "Gespeichert"], $german, 0];
Probe_Setup::$built = Probe_Setup::$translated = 0;
$setup = Probe_Setup::instance();
fire("after_setup_theme");
fire("init");
for ($i = 0; $i < 50; $i++) {
    $setup->get("title");
    $setup->get("text");
}
check("50 Abrufe: Vorgaben einmal gebaut", Probe_Setup::$built, 1);
check("50 Abrufe: einmal uebersetzt", Probe_Setup::$translated, 1);
// Vorschau des Customizers: ihre Filter auf die Option kommen erst nach dem Anlegen des Setups
$option = ["title" => "Vorschau", "text" => "Vorschautext"];
check("Option geaendert: neuer Titel", $setup->get("title"), "Vorschau");
check("Option geaendert: neuer Text statt Vorgabe", $setup->get("text"), "Vorschautext");
$option = [];
check("Option geleert: uebersetzte Vorgabe", $setup->get("title"), "Hallo");
$option = ["enabled" => "0", "count" => null];
check("Schalter aus gespeichertem Text", $setup->get("enabled"), false);
check("gespeichertes null gilt", $setup->get("count"), null);
check("unbekannter Schluessel", $setup->get("fehlt"), null);
$option = false;
check("Option kein Array: Vorgabe", $setup->get("text"), "Welt");
$option = ["title" => "Gespeichert"];
check("get_current_setup: gespeichert ueber Vorgaben", $setup->get_current_setup(), ["title" => "Gespeichert", "text" => "Welt", "enabled" => true, "count" => 3]);
check("nach allen Abrufen: Vorgaben weiter einmal gebaut", Probe_Setup::$built, 1);

echo ($failed ? "$failed von " . ($failed + $passed) . " Pruefungen fehlgeschlagen\n" : "$passed Pruefungen bestanden\n");
exit($failed ? 1 : 0);
