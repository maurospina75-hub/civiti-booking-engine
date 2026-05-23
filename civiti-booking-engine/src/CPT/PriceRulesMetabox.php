<?php
namespace Civiti\BookingEngine\CPT;

class PriceRulesMetabox {

    public function hooks() {
        add_action('add_meta_boxes', [$this, 'register_metabox']);
        add_action('save_post', [$this, 'save_metabox']);
    }

    public function register_metabox() {
        // Aggiungiamo questo box a tutti i tipi di prodotto
        $product_types = ['room', 'tour', 'event', 'cooking_class', 'diving', 'wellness', 'trekking'];
        
        foreach ($product_types as $pt) {
            add_meta_box(
                'civiti_price_rules_box',
                'Prezzi Dinamici (Stagioni, Festività, Eventi)',
                [$this, 'render_metabox'],
                $pt,
                'normal',
                'high'
            );
        }
    }

    public function render_metabox($post) {
        // Protezione di sicurezza
        wp_nonce_field('civiti_price_rules_nonce', 'civiti_pr_nonce');

        // Recuperiamo le regole esistenti
        $rules_raw = get_post_meta($post->ID, 'civiti_price_rules', true);
        $rules = !empty($rules_raw) && is_string($rules_raw) ? json_decode($rules_raw, true) : [];
        if (!is_array($rules)) $rules = [];

        ?>
        <style>
            .civiti-rule-row { display: flex; gap: 15px; align-items: flex-end; margin-bottom: 15px; padding: 15px; background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 8px; }
            .civiti-rule-col { flex: 1; }
            .civiti-rule-col label { display: block; font-weight: 600; margin-bottom: 5px; color: #374151; }
            .civiti-rule-col input { width: 100%; }
            .civiti-remove-rule { color: #dc2626; cursor: pointer; font-weight: bold; padding: 5px 10px; border: 1px solid #dc2626; border-radius: 4px; background: transparent; transition: 0.2s; }
            .civiti-remove-rule:hover { background: #dc2626; color: #fff; }
        </style>

        <p class="description">Imposta prezzi specifici per determinati periodi. Se un giorno non rientra in queste regole, verrà applicato il <strong>Prezzo Base</strong>.</p>

        <div id="civiti-price-rules-container">
            <?php 
            // Mostriamo le regole già salvate
            if (!empty($rules)): 
                foreach ($rules as $rule): 
            ?>
                <div class="civiti-rule-row">
                    <div class="civiti-rule-col">
                        <label>Data Inizio</label>
                        <input type="date" name="civiti_pr_start[]" value="<?php echo esc_attr($rule['start']); ?>" required>
                    </div>
                    <div class="civiti-rule-col">
                        <label>Data Fine</label>
                        <input type="date" name="civiti_pr_end[]" value="<?php echo esc_attr($rule['end']); ?>" required>
                    </div>
                    <div class="civiti-rule-col">
                        <label>Prezzo (€)</label>
                        <input type="number" step="0.01" name="civiti_pr_price[]" value="<?php echo esc_attr($rule['price']); ?>" required>
                    </div>
                    <div>
                        <button type="button" class="civiti-remove-rule">Rimuovi</button>
                    </div>
                </div>
            <?php 
                endforeach; 
            endif; 
            ?>
        </div>

        <button type="button" id="civiti-add-rule" class="button button-primary button-large" style="margin-top: 10px;">+ Aggiungi Nuovo Periodo</button>

        <template id="civiti-rule-template">
            <div class="civiti-rule-row">
                <div class="civiti-rule-col">
                    <label>Data Inizio</label>
                    <input type="date" name="civiti_pr_start[]" required>
                </div>
                <div class="civiti-rule-col">
                    <label>Data Fine</label>
                    <input type="date" name="civiti_pr_end[]" required>
                </div>
                <div class="civiti-rule-col">
                    <label>Prezzo (€)</label>
                    <input type="number" step="0.01" name="civiti_pr_price[]" required>
                </div>
                <div>
                    <button type="button" class="civiti-remove-rule">Rimuovi</button>
                </div>
            </div>
        </template>

        <script>
        document.addEventListener('DOMContentLoaded', function() {
            const container = document.getElementById('civiti-price-rules-container');
            const addButton = document.getElementById('civiti-add-rule');
            const template = document.getElementById('civiti-rule-template');

            // Aggiungi nuova riga
            addButton.addEventListener('click', function() {
                const clone = template.content.cloneNode(true);
                container.appendChild(clone);
            });

            // Rimuovi riga (usiamo la "event delegation" perché i bottoni vengono creati dinamicamente)
            container.addEventListener('click', function(e) {
                if (e.target && e.target.classList.contains('civiti-remove-rule')) {
                    e.target.closest('.civiti-rule-row').remove();
                }
            });
        });
        </script>
        <?php
    }

    public function save_metabox($post_id) {
        // 1. Controlli di sicurezza standard
        if (!isset($_POST['civiti_pr_nonce']) || !wp_verify_nonce($_POST['civiti_pr_nonce'], 'civiti_price_rules_nonce')) {
            return;
        }
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
        if (!current_user_can('edit_post', $post_id)) return;

        // 2. Recuperiamo gli array di dati passati da HTML
        $starts = isset($_POST['civiti_pr_start']) ? $_POST['civiti_pr_start'] : [];
        $ends   = isset($_POST['civiti_pr_end']) ? $_POST['civiti_pr_end'] : [];
        $prices = isset($_POST['civiti_pr_price']) ? $_POST['civiti_pr_price'] : [];

        $final_rules = [];

        // 3. Ricostruiamo la struttura pulita per il salvataggio
        for ($i = 0; $i < count($starts); $i++) {
            $s = sanitize_text_field($starts[$i]);
            $e = sanitize_text_field($ends[$i]);
            $p = floatval($prices[$i]);

            if (!empty($s) && !empty($e) && $p >= 0) {
                // Se la data di fine è precedente all'inizio (errore di battitura), le invertiamo automaticamente per sicurezza
                if ($e < $s) {
                    $temp = $s; $s = $e; $e = $temp;
                }

                $final_rules[] = [
                    'start' => $s,
                    'end'   => $e,
                    'price' => $p
                ];
            }
        }

        // 4. Salviamo come stringa JSON
        if (!empty($final_rules)) {
            update_post_meta($post_id, 'civiti_price_rules', wp_json_encode($final_rules));
        } else {
            delete_post_meta($post_id, 'civiti_price_rules');
        }
    }
}