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
        protected array $current_data;

        // Vorgaben dieses Ladens uebersetzt? Eigene Eigenschaft, nicht in $data (dort hinge es sonst
        // als Schluessel zwischen den Vorgaben)
        protected bool $translations_applied = false;

        public function get($key) {
            $result = null;

            if (array_diff($this->data, $this->get_initial_setup()) != []) {
                $this->load_current_setup();
            }

            if (array_key_exists($key, $this->current_data)) {
                if(is_bool($this->__get($key))) {
                    $result = sanitize_boolean_field($this->current_data[$key]);
                } else {
                    $result = $this->current_data[$key];
                }
            } else {
                $result = $this->__get($key);
            }

            return $result;
        }

        // @return initial_setup|null
        abstract protected function get_initial_setup();
        abstract protected function get_translated_setup();

        protected function load_current_setup() {
            $this->data = $this->get_initial_setup();
            $this->translations_applied = false;
            $this->current_data = $this->get_current_setup();

            if ($this->is_safe_to_translate()) {
                $this->apply_translations();
            } else {
                add_action('after_setup_theme', [$this, 'apply_translations'], 20);
            }
        }

        // Uebersetzt die Vorgaben; gespeicherte Werte gehen ihnen danach wie vorher vor. Frueher schrieb
        // eine spaete Uebersetzung die Vorgaben auch ueber die gespeicherten Werte - in einer Sprache
        // ohne Uebersetzung (Englisch) blieb das so, eigene Texte zeigten wieder die Vorgabe.
        public function apply_translations() {
            if ($this->translations_applied) return;

            foreach ($this->get_translated_setup() as $key => $value) {
                if (isset($this->data[$key])) {
                    $this->data[$key] = $value;
                }
            }

            $this->translations_applied = true;
            $this->current_data = $this->get_current_setup();
        }

        // WordPress meldet seit 6.7 jede Uebersetzung vor after_setup_theme als zu frueh - auch im
        // Adminbereich, wo Plugins ebenfalls davor laden
        protected function is_safe_to_translate(): bool {
            return did_action('after_setup_theme') > 0;
        }

        public function get_current_setup() {
            return wp_parse_args(get_option("wallstreet_pro_options", []), $this->data);
        }
    }
}
?>
