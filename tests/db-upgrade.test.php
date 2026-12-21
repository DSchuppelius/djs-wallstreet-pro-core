<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : db-upgrade.test.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 *
 * Tests fuer DJS_DB_Upgrade ohne Datenbank, mit den echten Cookie-Klassen von WordPress und Requests:
 *   php tests/db-upgrade.test.php [wordpress-verzeichnis]
 * Ohne Angabe gilt die WordPress-Installation, in der das Plugin liegt (wp-content/plugins/<plugin>).
 * Geprueft wird, welche Anfragen die Anmeldung mitbekommen (nur die Aktualisierung einer Seite des
 * Netzwerks, nur fuer deren Host, ohne Umleitungen, an fremde Hosts nur mit geprueftem Zertifikat),
 * dass Requests die Cookies keinem anderen Host schickt, und wann der Hinweis im Backend erscheint.
 * Rueckgabewert 1, wenn eine Pruefung fehlschlaegt.
 */
if (PHP_SAPI !== "cli") {
    exit;
}

$wp = rtrim($argv[1] ?? dirname(__DIR__, 4), "/") . "/";
if (!is_file($wp . "wp-includes/class-wp-http-cookie.php")) {
    fwrite(STDERR, "WordPress nicht gefunden: $wp\n");
    exit(2);
}
define("ABSPATH", $wp);
define("WPINC", "wp-includes");
define("DJS_CORE_PLUGIN", "djs-wallstreet-pro-core");
define("AUTH_COOKIE", "wordpress_hash");
define("SECURE_AUTH_COOKIE", "wordpress_sec_hash");
define("LOGGED_IN_COOKIE", "wordpress_logged_in_hash");

require_once ABSPATH . WPINC . "/class-wp-error.php";
require_once ABSPATH . WPINC . "/class-wp-http-cookie.php";
require_once ABSPATH . WPINC . "/class-wp-http.php";

// Ein Netzwerk aus drei Seiten: zwei mit eigener Domain, eine mit Port (wie eine lokale Testinstallation)
$sites = [
    1 => ["domain" => "eins.example", "path" => "/", "url" => "https://eins.example", "db" => 1],
    2 => ["domain" => "zwei.example", "path" => "/", "url" => "https://zwei.example", "db" => 1],
    3 => ["domain" => "drei.test:8080", "path" => "/", "url" => "http://drei.test:8080", "db" => 1],
];
$wp_db_version = 2;
$current = 1;
$stack = [];
$network_admin = false;
$logged_in = true;
$caps = ["upgrade_network" => true];
$ssl = true;
$hooks = [];
$network_options = [];
$writes = 0;
$requests = [];
$next_response = null;
$inner_pre = "nicht gefragt";

function add_filter(string $hook, $callback, int $priority = 10, int $args = 1): void { global $hooks; $hooks[$hook] = $callback; }
function add_action(string $hook, $callback, int $priority = 10, int $args = 1): void { global $hooks; $hooks[$hook] = $callback; }
function do_action(string $hook, ...$args): void {}
function is_multisite(): bool { return $GLOBALS["multisite"] ?? true; }
function is_admin(): bool { return $GLOBALS["admin"] ?? true; }
function wp_parse_url(string $url, int $component = -1) { return parse_url($url, $component); }
function get_current_network_id(): int { return 1; }
function get_sites(array $args): array {
    global $sites;
    $ids = [];
    foreach ($sites as $id => $site) {
        if (in_array($site["domain"], $args["domain__in"], true)) {
            $ids[] = $id;
        }
    }
    return $ids;
}
function switch_to_blog(int $id): void { global $current, $stack; $stack[] = $current; $current = $id; }
function restore_current_blog(): void { global $current, $stack; $current = array_pop($stack); }
function admin_url(string $path = ""): string { global $sites, $current; return $sites[$current]["url"] . "/wp-admin/" . $path; }
function get_admin_url(int $id, string $path = ""): string { global $sites; return $sites[$id]["url"] . "/wp-admin/" . $path; }
function current_user_can(string $cap): bool { global $caps; return !empty($caps[$cap]); }
function get_current_blog_id(): int { global $current; return $current; }
function is_user_logged_in(): bool { global $logged_in; return $logged_in; }
function is_ssl(): bool { global $ssl; return $ssl; }
function wp_unslash($value) { return is_string($value) ? stripslashes($value) : $value; }
function is_wp_error($thing): bool { return $thing instanceof WP_Error; }
function wp_remote_request(string $url, array $args) {
    global $requests, $next_response, $inner_pre;
    $requests[] = ["url" => $url, "args" => $args];
    // Die eigene Anfrage laeuft wieder durch pre_http_request: dort darf nichts mehr geschehen
    $inner_pre = DJS_DB_Upgrade::with_login(false, $args, $url);
    return $next_response;
}
function get_site_option(string $name, $default = false) { global $network_options; return $network_options[$name] ?? $default; }
function update_site_option(string $name, $value): bool { global $network_options, $writes; $writes++; $network_options[$name] = $value; return true; }
function wp_remote_retrieve_response_code($response) { return $response["response"]["code"] ?? ""; }
function wp_remote_retrieve_header($response, string $name) { return $response["headers"][$name] ?? ""; }
function get_option(string $name) { global $sites, $current; return $name === "db_version" ? $sites[$current]["db"] : false; }
function get_blog_option(int $id, string $name) { global $sites; return $name === "db_version" ? $sites[$id]["db"] : false; }
function get_site(int $id) { global $sites; return isset($sites[$id]) ? (object) $sites[$id] : null; }
function is_network_admin(): bool { global $network_admin; return $network_admin; }
function esc_html__(string $text, string $domain = "default"): string { return htmlspecialchars($text, ENT_QUOTES); }
function esc_html(string $text): string { return htmlspecialchars($text, ENT_QUOTES); }
function esc_url(string $url): string { return htmlspecialchars($url, ENT_QUOTES); }
function untrailingslashit(string $text): string { return rtrim($text, "/\\"); }

require dirname(__DIR__) . "/classes/djs_db_upgrade.php";

$failed = 0;
$passed = 0;
function check(string $name, $actual, $expected): void {
    global $failed, $passed;
    if ($actual === $expected) {
        $passed++;
        return;
    }
    $failed++;
    echo "FEHLER $name\n  erwartet: " . var_export($expected, true) . "\n  erhalten: " . var_export($actual, true) . "\n";
}

// Die Argumente, mit denen admin.php und network/upgrade.php fragen, nach wp_parse_args()
function core_args(array $own): array {
    return array_merge(["method" => "GET", "timeout" => 120, "redirection" => 5, "_redirection" => 5, "httpversion" => "1.1", "sslverify" => true, "cookies" => [], "headers" => []], $own);
}
function reset_state(): void {
    global $current, $stack, $network_admin, $logged_in, $caps, $ssl, $requests, $next_response, $inner_pre, $network_options, $writes, $sites;
    $current = 1;
    $stack = [];
    $network_admin = false;
    $logged_in = true;
    $caps = ["upgrade_network" => true];
    $ssl = true;
    $requests = [];
    $next_response = ["headers" => [], "body" => "", "response" => ["code" => 200, "message" => "OK"], "cookies" => []];
    $inner_pre = "nicht gefragt";
    $network_options = [];
    $writes = 0;
    foreach ($sites as $id => $site) {
        $sites[$id]["db"] = 1;
    }
    $_SERVER["HTTP_HOST"] = "eins.example";
    $_COOKIE = [AUTH_COOKIE => "a|1|t|h", SECURE_AUTH_COOKIE => "s|1|t|h", LOGGED_IN_COOKIE => "l|1|t|h", "pinterest_consent" => "1"];
}
function cookie_names(array $cookies): array {
    $names = array_map(fn($cookie) => $cookie->name, $cookies);
    sort($names);
    return $names;
}
// Was Requests einem Host wirklich schickt
function cookie_header(array $cookies, string $url): string {
    $jar = WP_Http::normalize_cookies($cookies);
    $headers = [];
    $data = null;
    $type = "GET";
    $options = [];
    $jar->before_request($url, $headers, $data, $type, $options);
    return $headers["Cookie"] ?? "";
}

// --- Anmelden ---
DJS_DB_Upgrade::register();
check("Hook: pre_http_request", isset($hooks["pre_http_request"]), true);
check("Hook: http_api_debug", isset($hooks["http_api_debug"]), true);
check("Hook: admin_notices", isset($hooks["admin_notices"]), true);
check("Hook: network_admin_notices", isset($hooks["network_admin_notices"]), true);
$hooks = [];
$GLOBALS["multisite"] = false;
DJS_DB_Upgrade::register();
check("Einzelne Seite: keine Hooks", $hooks, []);
$GLOBALS["multisite"] = true;
$GLOBALS["admin"] = false;
DJS_DB_Upgrade::register();
check("Website (kein Backend): keine Hooks", $hooks, []);
$GLOBALS["admin"] = true;

// --- admin.php: die eigene Seite, derselbe Host wie im Browser ---
reset_state();
$url = "https://eins.example/wp-admin/upgrade.php?step=1";
$result = DJS_DB_Upgrade::with_login(false, core_args([]), $url);
check("admin.php: genau eine eigene Anfrage", count($requests), 1);
check("admin.php: die Antwort der eigenen Anfrage", $result, $next_response);
$args = $requests[0]["args"];
check("admin.php: folgt keiner Umleitung", $args["redirection"], 0);
check("admin.php: _redirection neu berechnet", isset($args["_redirection"]), false);
check("admin.php: Zertifikatspruefung wie von WordPress", $args["sslverify"], true);
check("admin.php: nur die Anmelde-Cookies", cookie_names($args["cookies"]), [AUTH_COOKIE, LOGGED_IN_COOKIE, SECURE_AUTH_COOKIE]);
check("admin.php: Cookies nur fuer diesen Host", array_values(array_unique(array_map(fn($cookie) => $cookie->domain . "|" . var_export($cookie->host_only, true), $args["cookies"]))), ["eins.example|true"]);
check("admin.php: Werte ungeaendert", array_values(array_map(fn($cookie) => $cookie->value, $args["cookies"])), ["a|1|t|h", "s|1|t|h", "l|1|t|h"]);
check("admin.php: Zeitlimit von WordPress", $args["timeout"], 120);
check("admin.php: eigene Anfrage laeuft ohne Eingriff durch", $inner_pre, false);
check("Requests: Cookies an den Host", cookie_header($args["cookies"], "https://eins.example/wp-admin/upgrade.php?step=1"), AUTH_COOKIE . "=a|1|t|h; " . SECURE_AUTH_COOKIE . "=s|1|t|h; " . LOGGED_IN_COOKIE . "=l|1|t|h");
check("Requests: keine Cookies an einen anderen Host", cookie_header($args["cookies"], "https://fremd.example/go_home"), "");
check("Requests: keine Cookies an eine Unterdomain", cookie_header($args["cookies"], "https://www.eins.example/"), "");

reset_state();
$_COOKIE[AUTH_COOKIE] = addslashes("a\\b");
DJS_DB_Upgrade::with_login(false, core_args([]), $url);
check("admin.php: Werte ohne Schraegstriche von WordPress", $requests[0]["args"]["cookies"][0]->value, "a\\b");

reset_state();
$_SERVER["HTTP_HOST"] = "eins.example:443";
DJS_DB_Upgrade::with_login(false, core_args([]), $url);
check("admin.php: Port 443 im Browser ist derselbe Host", $requests[0]["args"]["sslverify"] ?? null, true);

// --- Was unberuehrt bleibt ---
$untouched = [
    "nicht angemeldet" => function () { global $logged_in; $logged_in = false; },
    "keine Anmelde-Cookies" => function () { $_COOKIE = ["pinterest_consent" => "1"]; },
    "leeres Anmelde-Cookie" => function () { $_COOKIE = [AUTH_COOKIE => "", SECURE_AUTH_COOKIE => "", LOGGED_IN_COOKIE => ""]; },
];
foreach ($untouched as $name => $prepare) {
    reset_state();
    $prepare();
    $result = DJS_DB_Upgrade::with_login(false, core_args([]), $url);
    check("unberuehrt ($name): false", $result, false);
    check("unberuehrt ($name): keine Anfrage", count($requests), 0);
}
$foreign = [
    "step=1 einer anderen Seite" => "https://zwei.example/wp-admin/upgrade.php?step=1",
    "unbekannter Host" => "https://fremd.example/wp-admin/upgrade.php?step=1",
    "anderer Pfad" => "https://eins.example/zwei/wp-admin/upgrade.php?step=1",
    "anderer Schritt" => "https://eins.example/wp-admin/upgrade.php?step=2",
    "weitere Abfrage" => "https://eins.example/wp-admin/upgrade.php?step=1&x=1",
    "http statt https" => "http://eins.example/wp-admin/upgrade.php?step=1",
    "andere Datei" => "https://eins.example/wp-admin/upgrade.php.bak?step=1",
    "keine Aktualisierung" => "https://eins.example/wp-admin/admin-ajax.php",
];
foreach ($foreign as $name => $other) {
    reset_state();
    $result = DJS_DB_Upgrade::with_login(false, core_args([]), $other);
    check("unberuehrt ($name)", [$result, count($requests)], [false, 0]);
}
reset_state();
$result = DJS_DB_Upgrade::with_login(false, core_args(["method" => "POST"]), $url);
check("unberuehrt (POST)", [$result, count($requests)], [false, 0]);
reset_state();
$given = ["response" => ["code" => 204]];
$result = DJS_DB_Upgrade::with_login($given, core_args([]), $url);
check("unberuehrt (schon beantwortet)", [$result, count($requests)], [$given, 0]);

// --- http: nur an den Host, den der Browser selbst ohne https anspricht (Entwicklung) ---
reset_state();
$current = 3;
$ssl = false;
$_SERVER["HTTP_HOST"] = "drei.test:8080";
DJS_DB_Upgrade::with_login(false, core_args([]), "http://drei.test:8080/wp-admin/upgrade.php?step=1");
check("http, Browser auf demselben Host: mit Anmeldung", count($requests), 1);
check("http: Cookies nur fuer drei.test", cookie_header($requests[0]["args"]["cookies"], "http://drei.test:8080/"), AUTH_COOKIE . "=a|1|t|h; " . SECURE_AUTH_COOKIE . "=s|1|t|h; " . LOGGED_IN_COOKIE . "=l|1|t|h");
reset_state();
$current = 3;
$ssl = true;
$_SERVER["HTTP_HOST"] = "drei.test:8080";
DJS_DB_Upgrade::with_login(false, core_args([]), "http://drei.test:8080/wp-admin/upgrade.php?step=1");
check("http, Browser auf https: ohne Anmeldung", count($requests), 0);
reset_state();
$current = 3;
$ssl = false;
$_SERVER["HTTP_HOST"] = "drei.test:9090";
DJS_DB_Upgrade::with_login(false, core_args([]), "http://drei.test:8080/wp-admin/upgrade.php?step=1");
check("http, anderer Port im Browser: ohne Anmeldung", count($requests), 0);

// --- "Netzwerk aktualisieren": andere Hosts, Zertifikat wird geprueft ---
$network = core_args(["sslverify" => false]);
reset_state();
$network_admin = true;
$result = DJS_DB_Upgrade::with_login(false, $network, "https://zwei.example/wp-admin/upgrade.php?step=upgrade_db");
check("Netzwerk: eigene Anfrage an zwei.example", count($requests), 1);
check("Netzwerk: Zertifikat wird geprueft", $requests[0]["args"]["sslverify"], true);
check("Netzwerk: folgt keiner Umleitung", $requests[0]["args"]["redirection"], 0);
check("Netzwerk: Cookies nur fuer zwei.example", cookie_header($requests[0]["args"]["cookies"], "https://zwei.example/"), AUTH_COOKIE . "=a|1|t|h; " . SECURE_AUTH_COOKIE . "=s|1|t|h; " . LOGGED_IN_COOKIE . "=l|1|t|h");
check("Netzwerk: keine Cookies an eins.example", cookie_header($requests[0]["args"]["cookies"], "https://eins.example/"), "");
check("Netzwerk: Antwort der eigenen Anfrage", $result, $next_response);

reset_state();
$network_admin = true;
$next_response = new WP_Error("http_request_failed", "cURL error 60: SSL certificate problem");
$result = DJS_DB_Upgrade::with_login(false, $network, "https://zwei.example/wp-admin/upgrade.php?step=upgrade_db");
check("Netzwerk, Zertifikat ungueltig: WordPress fragt wie bisher", $result, false);

reset_state();
$network_admin = true;
$next_response = new WP_Error("http_request_failed", "cURL error 28: timeout");
$result = DJS_DB_Upgrade::with_login(false, $network, "https://eins.example/wp-admin/upgrade.php?step=upgrade_db");
check("Netzwerk, eigener Host: Fehler wird nicht wiederholt", $result instanceof WP_Error, true);
check("Netzwerk, eigener Host: Zertifikat wie von WordPress", $requests[0]["args"]["sslverify"], false);

reset_state();
$network_admin = true;
$caps = [];
$result = DJS_DB_Upgrade::with_login(false, $network, "https://zwei.example/wp-admin/upgrade.php?step=upgrade_db");
check("Netzwerk ohne Recht upgrade_network: ohne Anmeldung", [$result, count($requests)], [false, 0]);

reset_state();
$network_admin = true;
$ssl = false;
$_SERVER["HTTP_HOST"] = "eins.example";
$result = DJS_DB_Upgrade::with_login(false, $network, "http://drei.test:8080/wp-admin/upgrade.php?step=upgrade_db");
check("Netzwerk, anderer Host ohne https: ohne Anmeldung", [$result, count($requests)], [false, 0]);

// --- Ergebnis merken ---
$redirect = ["headers" => ["location" => "https://eins.example/not_found?itsec-hb-token=geheim"], "body" => "", "response" => ["code" => 302, "message" => "Found"], "cookies" => []];
$ok = ["headers" => [], "body" => "", "response" => ["code" => 200, "message" => "OK"], "cookies" => []];
reset_state();
DJS_DB_Upgrade::remember($redirect, "response", "WpOrg\\Requests\\Requests", [], $url);
check("Umleitung gemerkt, ohne Abfrage", $network_options[DJS_DB_Upgrade::FAILED_OPTION] ?? null, [1 => "HTTP 302 (/not_found)"]);
DJS_DB_Upgrade::remember($redirect, "response", "WpOrg\\Requests\\Requests", [], $url);
check("Gleicher Fehler: nicht noch einmal geschrieben", $writes, 1);
DJS_DB_Upgrade::remember(new WP_Error("http_request_failed", "cURL error 28: timeout"), "response", "WpOrg\\Requests\\Requests", [], "https://zwei.example/wp-admin/upgrade.php?step=upgrade_db");
check("Fehler einer anderen Seite dazu", $network_options[DJS_DB_Upgrade::FAILED_OPTION], [1 => "HTTP 302 (/not_found)", 2 => "cURL error 28: timeout"]);
DJS_DB_Upgrade::remember($ok, "response", "WpOrg\\Requests\\Requests", [], $url);
check("Erfolg loescht den Eintrag", $network_options[DJS_DB_Upgrade::FAILED_OPTION], [2 => "cURL error 28: timeout"]);
$writes = 0;
DJS_DB_Upgrade::remember($ok, "response", "WpOrg\\Requests\\Requests", [], $url);
check("Erfolg ohne Eintrag: nichts geschrieben", $writes, 0);
DJS_DB_Upgrade::remember($redirect, "response", "WpOrg\\Requests\\Requests", [], "https://fremd.example/wp-admin/upgrade.php?step=1");
DJS_DB_Upgrade::remember($redirect, "transport", "WpOrg\\Requests\\Requests", [], $url);
check("Fremde Adressen und andere Kontexte: nichts gemerkt", $writes, 0);
$followed = new class {
    public function get_response_object() { return (object) ["url" => "https://eins.example/not_found"]; }
};
reset_state();
DJS_DB_Upgrade::remember(["headers" => [], "body" => "", "response" => ["code" => 404], "cookies" => [], "http_response" => $followed], "response", "WpOrg\\Requests\\Requests", [], $url);
check("Gefolgte Umleitung: letzte Adresse", $network_options[DJS_DB_Upgrade::FAILED_OPTION], [1 => "HTTP 404 (/not_found)"]);
reset_state();
DJS_DB_Upgrade::remember(["headers" => [], "body" => "", "response" => ["code" => 500], "cookies" => []], "response", "WpOrg\\Requests\\Requests", [], $url);
check("Fehler in upgrade.php selbst", $network_options[DJS_DB_Upgrade::FAILED_OPTION], [1 => "HTTP 500"]);

// --- Hinweis im Backend ---
function notice_text(): string {
    ob_start();
    DJS_DB_Upgrade::notice();
    return (string) ob_get_clean();
}
reset_state();
$network_options[DJS_DB_Upgrade::FAILED_OPTION] = [1 => "HTTP 302 (/not_found)", 2 => "HTTP 302 (/not_found)"];
$text = notice_text();
check("Seite: Hinweis fuer die eigene Seite", substr_count($text, "notice-error"), 1);
check("Seite: nennt die Seite", strpos($text, "<strong>eins.example</strong>") !== false, true);
check("Seite: nennt das Ergebnis", strpos($text, "HTTP 302 (/not_found)") !== false, true);
check("Seite: verlinkt upgrade.php der Seite", strpos($text, 'href="https://eins.example/wp-admin/upgrade.php"') !== false, true);
check("Seite: nicht die andere Seite", strpos($text, "zwei.example"), false);

reset_state();
$network_options[DJS_DB_Upgrade::FAILED_OPTION] = [1 => "HTTP 302 (/not_found)"];
$caps = [];
check("Ohne Recht upgrade_network: kein Hinweis", notice_text(), "");

reset_state();
$network_options[DJS_DB_Upgrade::FAILED_OPTION] = [1 => "HTTP 302 (/not_found)"];
$sites[1]["db"] = 2;
check("Datenbank der Seite aktuell: kein Hinweis", notice_text(), "");
check("Datenbank der Seite aktuell: ohne Schreiben", $writes, 0);

reset_state();
$network_admin = true;
$network_options[DJS_DB_Upgrade::FAILED_OPTION] = [1 => "HTTP 302 (/not_found)", 2 => "<script>", 9 => "HTTP 302"];
$sites[1]["db"] = 2;
$text = notice_text();
check("Netzwerk: nur alte Datenbanken", substr_count($text, "notice-error"), 1);
check("Netzwerk: zwei.example", strpos($text, "<strong>zwei.example</strong>") !== false, true);
check("Netzwerk: Ergebnis maskiert", strpos($text, "&lt;script&gt;") !== false && strpos($text, "<script>") === false, true);
check("Netzwerk: erledigte und geloeschte Seiten fallen weg", $network_options[DJS_DB_Upgrade::FAILED_OPTION], [2 => "<script>"]);

echo "$passed bestanden, $failed fehlgeschlagen\n";
exit($failed ? 1 : 0);
