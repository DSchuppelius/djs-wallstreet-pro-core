<?php
/*
 * Created on   : Fri Dec 11 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : sanitizer.test.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 *
 * Tests fuer functions/base/sanitizer_functions.php mit dem echten kses von WordPress, ohne Datenbank:
 *   php tests/sanitizer.test.php [wordpress-verzeichnis]
 * Ohne Angabe gilt die WordPress-Installation, in der das Plugin liegt (wp-content/plugins/<plugin>).
 * Rueckgabewert 1, wenn eine Pruefung fehlschlaegt.
 */
if (PHP_SAPI !== "cli") {
    exit;
}

$wp = rtrim($argv[1] ?? dirname(__DIR__, 4), "/") . "/";
if (!is_file($wp . "wp-includes/kses.php")) {
    fwrite(STDERR, "WordPress nicht gefunden: $wp\n");
    exit(2);
}
define("ABSPATH", $wp);
define("WPINC", "wp-includes");

// Nur Hilfsdateien ohne Datenbank und ohne Bootstrap
foreach (["compat-utf8.php", "compat.php", "plugin.php", "l10n.php", "functions.php", "formatting.php", "class-wp-token-map.php", "html-api/html5-named-character-references.php",
          "html-api/class-wp-html-decoder.php", "html-api/class-wp-html-attribute-token.php", "html-api/class-wp-html-span.php",
          "html-api/class-wp-html-text-replacement.php", "html-api/class-wp-html-tag-processor.php", "kses.php", "shortcodes.php"] as $file) {
    if (is_file(ABSPATH . WPINC . "/" . $file)) {
        require_once ABSPATH . WPINC . "/" . $file;
    }
}

require dirname(__DIR__) . "/functions/base/sanitizer_functions.php";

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

// ---------- sanitize_link_field: Links bleiben ----------
check("normaler Link bleibt", sanitize_link_field('Mehr in der <a href="https://example.org/datenschutz/" title="Datenschutz" target="_blank" rel="noopener">Datenschutzerklaerung</a>.'),
    'Mehr in der <a href="https://example.org/datenschutz/" title="Datenschutz" target="_blank" rel="noopener">Datenschutzerklaerung</a>.');
check("relativer Link bleibt", sanitize_link_field('<a href="/kontakt/">Kontakt</a>'), '<a href="/kontakt/">Kontakt</a>');
check("Vorgabe der Fusszeile bleibt", sanitize_link_field('&nbsp;<a href="/contact">Contact</a>&nbsp;|&nbsp;<a href="/imprint">Imprint</a>'),
    '&nbsp;<a href="/contact">Contact</a>&nbsp;|&nbsp;<a href="/imprint">Imprint</a>');
check("Text ohne Link bleibt", sanitize_link_field("Externe Inhalte werden erst nach Zustimmung geladen."), "Externe Inhalte werden erst nach Zustimmung geladen.");

// ---------- sanitize_link_field: Angriffe ----------
check("Ereignis-Attribut und style fallen weg",
    sanitize_link_field('Info <a href="/datenschutz" onmouseover="alert(document.domain)" style="position:fixed;inset:0;z-index:99999">x</a>'),
    'Info <a href="/datenschutz">x</a>');
check("javascript: ohne Anfuehrungszeichen", str_contains(strtolower(sanitize_link_field("<a href=javascript:alert(1)>x</a>")), "javascript"), false);
check("javascript: in Anfuehrungszeichen", str_contains(strtolower(sanitize_link_field('<a href="javascript:alert(1)">x</a>')), "javascript"), false);
check("javascript: mit Entitaeten", str_contains(strtolower(sanitize_link_field('<a href="jav&#x09;ascript:alert(1)">x</a>')), "script:"), false);
check("onfocus ohne Anfuehrungszeichen", str_contains(sanitize_link_field("<a href=/x onfocus=alert(1) autofocus>x</a>"), "onfocus"), false);
check("andere Tags fallen weg", str_contains(sanitize_link_field('<img src=x onerror=alert(1)><script>alert(1)</script><b>fett</b>'), "<"), false);
check("Kommentare fallen weg", sanitize_link_field("a<!-- <a href=\"/x\" onclick=\"y\"> -->b"), "ab");

echo ($failed ? "$failed von " . ($failed + $passed) . " Pruefungen fehlgeschlagen\n" : "$passed Pruefungen bestanden\n");
exit($failed ? 1 : 0);
