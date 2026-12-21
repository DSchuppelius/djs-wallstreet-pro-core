<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : djs_db_upgrade.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

if (!class_exists('DJS_DB_Upgrade')) {
    /**
     * Datenbank-Aktualisierung von WordPress im Netzwerk, auch hinter einem versteckten Login.
     *
     * Nach einem Update von WordPress bringt im Netzwerk jede Seite ihre Datenbank selbst auf den neuen
     * Stand: wp-admin/admin.php ruft dafuer bei jedem Seitenaufruf im Backend upgrade.php?step=1 der
     * Seite auf, "Netzwerk aktualisieren" upgrade.php?step=upgrade_db jeder Seite. Beide Anfragen stellt
     * der Server an sich selbst, ohne Anmeldung. Versteckt ein Sicherheits-Plugin das Backend (Solid
     * Security "Hide Backend" und aehnliche), leitet es sie um: Die Datenbank bleibt alt, jede Seite im
     * Backend wartet auf die Umleitung, und "Netzwerk aktualisieren" meldet trotzdem Erfolg.
     *
     * Die Klasse gibt genau diesen Anfragen die Anmeldung des Benutzers mit, der sie ausloest:
     * - nur an die Aktualisierungs-Adresse einer Seite dieses Netzwerks, so wie WordPress sie baut;
     * - nur die Anmelde-Cookies von WordPress, nur fuer den Host des Ziels, und ohne einer Umleitung
     *   zu folgen - sie gelangen so nirgends anders hin;
     * - an einen anderen Host als den, den der Browser anspricht, nur ueber https mit geprueftem
     *   Zertifikat. Scheitert das, fragt WordPress wie bisher ohne Anmeldung.
     * Kommt eine Anfrage trotzdem nicht durch, merkt die Klasse sich das und zeigt es Super-Admins im
     * Backend, solange die Datenbank der Seite alt ist.
     */
    final class DJS_DB_Upgrade {
        const FAILED_OPTION = "djs_core_db_upgrade_failed";
        const STEPS = ["1", "upgrade_db"];

        // Die eigene Anfrage laeuft durch dieselben Filter
        private static $busy = false;

        public static function register(): void {
            // Einzelne Seiten leitet admin.php selbst im Browser weiter, mit Anmeldung
            if (!is_multisite() || !is_admin()) {
                return;
            }
            add_filter("pre_http_request", [self::class, "with_login"], 10, 3);
            add_action("http_api_debug", [self::class, "remember"], 10, 5);
            add_action("admin_notices", [self::class, "notice"]);
            add_action("network_admin_notices", [self::class, "notice"]);
        }

        /**
         * pre_http_request: stellt die Aktualisierungs-Anfrage selbst, mit Anmeldung. Sonst bleibt $pre,
         * wie es ist, und WordPress fragt wie bisher.
         */
        public static function with_login($pre, $args, $url) {
            if (false !== $pre || self::$busy || !is_string($url) || !is_array($args) || false === strpos($url, "upgrade.php?step=")) {
                return $pre;
            }
            if ("GET" !== strtoupper((string) ($args["method"] ?? "GET"))) {
                return $pre;
            }
            $target = self::target($url);
            if (null === $target || !self::may_send_login($target)) {
                return $pre;
            }
            $browser_host = self::is_browser_host($target);
            // Anmeldung nur verschluesselt - ausser an den Host, den der Browser selbst ohne https anspricht
            if ("https" !== $target["scheme"] && !($browser_host && !is_ssl())) {
                return $pre;
            }
            $cookies = self::login_cookies($target["host"]);
            if (empty($cookies)) {
                return $pre;
            }

            $login = $args;
            unset($login["_redirection"]);
            $login["redirection"] = 0;
            $login["cookies"] = array_merge((array) ($args["cookies"] ?? []), $cookies);
            // "Netzwerk aktualisieren" prueft das Zertifikat nicht; mit Anmeldung an einen anderen Host schon
            $verify_raised = !$browser_host && empty($args["sslverify"]);
            if ($verify_raised) {
                $login["sslverify"] = true;
            }

            self::$busy = true;
            try {
                $response = wp_remote_request($url, $login);
            } finally {
                self::$busy = false;
            }

            if ($verify_raised && is_wp_error($response)) {
                return $pre;
            }
            return $response;
        }

        /**
         * Ist $url die Aktualisierungs-Adresse einer Seite dieses Netzwerks, genau so, wie WordPress sie
         * baut? Dann Seite, Schritt, Schema, Host und Port, sonst null.
         */
        public static function target(string $url): ?array {
            $parts = wp_parse_url($url);
            if (!is_array($parts) || empty($parts["scheme"]) || empty($parts["host"]) || empty($parts["query"])) {
                return null;
            }
            parse_str($parts["query"], $query);
            $step = $query["step"] ?? null;
            if (1 !== count($query) || !in_array($step, self::STEPS, true)) {
                return null;
            }
            $host = strtolower($parts["host"]);
            $port = isset($parts["port"]) ? (int) $parts["port"] : null;
            $domains = null === $port ? [$host] : [$host, $host . ":" . $port];
            $sites = get_sites([
                "network_id" => get_current_network_id(),
                "domain__in" => $domains,
                "fields" => "ids",
                "number" => 100,
                "update_site_meta_cache" => false,
            ]);
            foreach ($sites as $site) {
                // Wie admin.php und network/upgrade.php: admin_url() im Kontext der Seite
                switch_to_blog((int) $site);
                $expected = admin_url("upgrade.php?step=" . $step);
                restore_current_blog();
                if ($expected === $url) {
                    return ["site" => (int) $site, "step" => $step, "scheme" => strtolower($parts["scheme"]), "host" => $host, "port" => $port];
                }
            }
            return null;
        }

        private static function may_send_login(array $target): bool {
            if ("upgrade_db" === $target["step"]) {
                // "Netzwerk aktualisieren" darf nur, wer das Netzwerk aktualisieren darf
                return current_user_can("upgrade_network");
            }
            // admin.php fragt fuer die eigene Seite, bei jedem angemeldeten Benutzer
            return get_current_blog_id() === $target["site"] && is_user_logged_in();
        }

        // Spricht der Browser gerade genau diesen Host an (Name und Port)?
        private static function is_browser_host(array $target): bool {
            $browser = wp_parse_url("//" . strtolower((string) ($_SERVER["HTTP_HOST"] ?? "")));
            if (!is_array($browser) || empty($browser["host"])) {
                return false;
            }
            $browser_port = isset($browser["port"]) ? (int) $browser["port"] : (is_ssl() ? 443 : 80);
            $target_port = $target["port"] ?? ("https" === $target["scheme"] ? 443 : 80);
            return $browser["host"] === $target["host"] && $browser_port === $target_port;
        }

        /**
         * Die Anmelde-Cookies von WordPress aus dieser Anfrage, gebunden an den Host des Ziels (host_only):
         * Requests schickt sie an keinen anderen Host, auch nicht nach einer Umleitung.
         */
        private static function login_cookies(string $host): array {
            $cookies = [];
            foreach (["AUTH_COOKIE", "SECURE_AUTH_COOKIE", "LOGGED_IN_COOKIE"] as $constant) {
                if (!defined($constant)) {
                    continue;
                }
                $name = constant($constant);
                if (isset($_COOKIE[$name]) && is_string($_COOKIE[$name]) && "" !== $_COOKIE[$name]) {
                    $cookies[] = new WP_Http_Cookie(["name" => $name, "value" => wp_unslash($_COOKIE[$name]), "domain" => $host, "host_only" => true]);
                }
            }
            return $cookies;
        }

        /**
         * http_api_debug: Ergebnis jeder Aktualisierungs-Anfrage merken, mit Anmeldung oder ohne. Ein
         * Fehlschlag wird nur geschrieben, wenn er neu ist - admin.php fragt bei jedem Seitenaufruf.
         */
        public static function remember($response, $context, $class, $args, $url): void {
            if ("response" !== $context || !is_string($url) || false === strpos($url, "upgrade.php?step=")) {
                return;
            }
            $target = self::target($url);
            if (null === $target) {
                return;
            }
            $site = $target["site"];
            $failed = self::failed();
            $status = self::failure($response);
            if (null === $status) {
                if (isset($failed[$site])) {
                    unset($failed[$site]);
                    update_site_option(self::FAILED_OPTION, $failed);
                }
                return;
            }
            if (($failed[$site] ?? null) === $status) {
                return;
            }
            $failed[$site] = $status;
            update_site_option(self::FAILED_OPTION, $failed);
        }

        // null, wenn die Anfrage durchkam; sonst, woran sie scheiterte - bei Umleitungen mit dem Pfad des Ziels
        private static function failure($response): ?string {
            if (is_wp_error($response)) {
                return $response->get_error_message();
            }
            $code = (int) wp_remote_retrieve_response_code($response);
            if (200 === $code) {
                return null;
            }
            $where = wp_remote_retrieve_header($response, "location");
            if (is_array($where)) {
                $where = end($where);
            }
            // Ist WordPress den Umleitungen gefolgt, steht die letzte Adresse in der Antwort von Requests
            if (!$where && isset($response["http_response"]) && is_object($response["http_response"]) && method_exists($response["http_response"], "get_response_object")) {
                $where = $response["http_response"]->get_response_object()->url ?? "";
            }
            // Nur der Pfad: Abfragen koennen Zugangsschluessel enthalten
            $path = $where ? (string) wp_parse_url((string) $where, PHP_URL_PATH) : "";
            if ("" === $path || false !== strpos($path, "/upgrade.php")) {
                return "HTTP " . $code;
            }
            return "HTTP " . $code . " (" . $path . ")";
        }

        private static function failed(): array {
            $failed = get_site_option(self::FAILED_OPTION, []);
            return is_array($failed) ? $failed : [];
        }

        /**
         * admin_notices, network_admin_notices: Seiten, deren Aktualisierung scheiterte und deren Datenbank
         * noch alt ist - im Netzwerk alle, im Backend einer Seite nur diese. Erledigte Eintraege fallen weg.
         */
        public static function notice(): void {
            global $wp_db_version;
            if (!current_user_can("upgrade_network")) {
                return;
            }
            $network = is_network_admin();
            // Im Backend einer Seite nur bei alter Datenbank: db_version liegt schon im Speicher
            if (!$network && (int) get_option("db_version") === (int) $wp_db_version) {
                return;
            }
            $failed = self::failed();
            $kept = $failed;
            foreach ($failed as $site => $status) {
                $site = (int) $site;
                if (!$network && get_current_blog_id() !== $site) {
                    continue;
                }
                $details = get_site($site);
                if (!$details || (int) get_blog_option($site, "db_version") === (int) $wp_db_version) {
                    unset($kept[$site]);
                    continue;
                }
                printf(
                    '<div class="notice notice-error"><p>%s</p></div>',
                    sprintf(
                        /* translators: 1: site address, 2: result of the request, e.g. "HTTP 302 (/not_found)", 3: link to upgrade.php */
                        esc_html__('WordPress could not update the database of %1$s: its request to upgrade.php ended with %2$s. To catch up, open %3$s while logged in and start the update.', DJS_CORE_PLUGIN),
                        "<strong>" . esc_html($details->domain . untrailingslashit($details->path)) . "</strong>",
                        esc_html((string) $status),
                        '<a href="' . esc_url(get_admin_url($site, "upgrade.php")) . '">upgrade.php</a>'
                    )
                );
            }
            if ($kept !== $failed) {
                update_site_option(self::FAILED_OPTION, $kept);
            }
        }
    }
}
