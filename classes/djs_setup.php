<?php
/*
 * Created on   : Wed Jun 22 2022
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : djs_setup.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

require_once __DIR__ . "/djs_base.php";

if(!class_exists('DJS_Setup')) {
    abstract class DJS_Setup extends DJS_Base {
        // Vorgaben dieses Ladens uebersetzt? Eigene Eigenschaft, nicht in $data (dort hinge es sonst
        // als Schluessel zwischen den Vorgaben)
        protected bool $translations_applied = false;

        /**
         * Gespeicherter Wert aus wallstreet_pro_options, sonst die (uebersetzte) Vorgabe des Setups.
         * Der gespeicherte Wert kommt bei jedem Aufruf frisch aus get_option(): So gelten die Vorschau
         * des Customizers (deren Filter kommen erst mit wp_loaded, nach dem Anlegen der Setups),
         * Aenderungen in derselben Anfrage und switch_to_blog(). get_option() haelt die Option im
         * Speicher. Die Vorgaben baut das Setup nur einmal - frueher lud get() das ganze Setup neu,
         * sobald eine uebersetzte Vorgabe vom Ursprungstext abwich, also fast bei jedem Aufruf.
         */
        public function get($key) {
            $saved = get_option("wallstreet_pro_options", []);
            if (!is_array($saved) || !array_key_exists($key, $saved)) {
                return $this->__get($key);
            }
            return is_bool($this->__get($key)) ? sanitize_boolean_field($saved[$key]) : $saved[$key];
        }

        // @return initial_setup|null
        abstract protected function get_initial_setup();
        abstract protected function get_translated_setup();

        protected function load_current_setup() {
            $this->data = $this->get_initial_setup();
            $this->translations_applied = false;

            if ($this->is_safe_to_translate()) {
                $this->apply_translations();
            } else {
                add_action('after_setup_theme', [$this, 'apply_translations'], 20);
            }
        }

        // Uebersetzt die Vorgaben; gespeicherte Werte gehen ihnen in get() immer vor
        public function apply_translations() {
            if ($this->translations_applied) return;

            foreach ($this->get_translated_setup() as $key => $value) {
                if (isset($this->data[$key])) {
                    $this->data[$key] = $value;
                }
            }

            $this->translations_applied = true;
        }

        // WordPress meldet seit 6.7 jede Uebersetzung vor after_setup_theme als zu frueh - auch im
        // Adminbereich, wo Plugins ebenfalls davor laden
        protected function is_safe_to_translate(): bool {
            return did_action('after_setup_theme') > 0;
        }

        // Alle Werte: gespeicherte ueber den Vorgaben, frisch wie get()
        public function get_current_setup() {
            return wp_parse_args(get_option("wallstreet_pro_options", []), $this->data);
        }
    }
}
?>
