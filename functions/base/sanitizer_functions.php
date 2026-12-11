<?php
/*
 * Created on   : Thu Sep 29 2022
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : sanitizer_functions.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

if (!function_exists("remove_umlaut")) {
    function remove_umlaut($str) {
        return str_replace(["Ä", "Ö", "Ü", "ä", "ö", "ü", "ß"], ["Ae", "Oe", "Ue", "ae", "oe", "ue", "ss"], $str);
    }
}

if (!function_exists("strip_comments")) {
    function strip_comments($str) {
        return preg_replace('/<!--(.|\s)*?-->/', '', $str);
    }
}

if (!function_exists("strip_all")) {
    function strip_all($str) {
        $result = preg_replace(' (\[.*?\])', '', $str);

        $result = strip_tags($result);
        $result = strip_comments($result);
        $result = strip_shortcodes($result);

        return $result;
    }
}

if (!function_exists("sanitize_link_field")) {
    /**
     * Text mit Links (Customizer: Fusszeile, Hinweise zu externen Inhalten).
     * Erlaubt sind nur <a> mit href, title, target und rel - alles andere (on*-Attribute, style,
     * weitere Tags) entfernt kses, href durchlaeuft die Protokollpruefung (kein javascript:).
     * Site-Admins im Multisite haben kein unfiltered_html; dieses Feld darf ihnen keinen Weg
     * zu Skripten oeffnen.
     */
    function sanitize_link_field($str) {
        $result = strip_comments((string) $str);

        return wp_kses($result, [
            "a" => [
                "href" => true,
                "title" => true,
                "target" => true,
                "rel" => true,
            ],
        ]);
    }
}

if (!function_exists("sanitize_boolean_field")) {
    function sanitize_boolean_field($str) {
        return filter_var(trim($str), FILTER_VALIDATE_BOOLEAN);
    }
}
?>