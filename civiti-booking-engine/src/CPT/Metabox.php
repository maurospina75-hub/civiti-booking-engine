<?php
namespace Civiti\BookingEngine\CPT;

class Metabox {

    public function hooks() {
        add_action('add_meta_boxes', [$this, 'register_metabox']);
        add_action('save_post', [$this, 'save_metabox']);
    }

    public function register_metabox() {
        foreach (['room', 'tour', 'event', 'cooking_class', 'diving', 'wellness', 'trekking'] as $post_type) {
            add_meta_box(
                'civiti_product_box',
                'Dati Prodotto Civiti',
                [$this, 'render_metabox'],
                $post_type,
                'side',
                'high'
            );
        }
    }

    public function render_metabox($post) {
        wp_nonce_field('civiti_metabox_nonce', 'civiti_nonce');

        $structure_id = get_post_meta($post->ID, 'structure_id', true);
        $base_price   = get_post_meta($post->ID, 'base_price', true);
        $max_guests   = get_post_meta($post->ID, 'max_guests', true);
        
        // --- PRODOTTI CORRELATI ---
        $linked_products = get_post_meta($post->ID, 'linked_products', true) ?: [];
        $all_products = new \WP_Query([
            'post_type'      => ['room', 'tour', 'event', 'cooking_class', 'diving', 'wellness', 'trekking'],
            'posts_per_page' => 200, 
            'post_status'    => 'publish',
            'post__not_in'   => [$post->ID],
            'fields'         => 'ids'
        ]);

        // --- QUERY STRUTTURE ---
        $structures_query_args = [
            'post_type'      => 'structure',
            'posts_per_page' => 500,
            'post_status'    => 'publish',
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
        ];

        if (!current_user_can('administrator')) {
            $structures_query_args['meta_query'] = [
                [
                    'key'     => 'assigned_manager',
                    'value'   => get_current_user_id(),
                    'compare' => '='
                ]
            ];
        }
        $structures_query = new \WP_Query($structures_query_args);
        ?>

        <p><strong>Struttura:</strong><br>
            <select name="structure_id" style="width:100%;">
                <option value="">— Seleziona struttura —</option>
                <?php foreach ($structures_query->posts as $s): ?>
                    <option value="<?php echo esc_attr($s->ID); ?>" <?php selected($structure_id, $s->ID); ?>>
                        <?php echo esc_html($s->post_title); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </p>

        <p><strong>Prezzo base (€):</strong><br>
            <input type="number" name="base_price" value="<?php echo esc_attr($base_price); ?>" step="0.01" min="0" style="width:100%;">
        </p>

        <?php
        $hs_start = get_post_meta($post->ID, 'high_season_start', true);
        $hs_end   = get_post_meta($post->ID, 'high_season_end', true);
        $hs_price = get_post_meta($post->ID, 'high_season_price', true);
        ?>
        <div style="background: #fffbeb; padding: 15px; border: 1px solid #fde68a; border-radius: 8px; margin: 15px 0;">
            <p style="margin-top:0;"><strong>☀️ Alta Stagione (Opzionale):</strong><br>
                <span style="font-size:11px; color:#92400e;">Imposta un periodo in cui il prezzo aumenta.</span>
            </p>
            <div style="display: flex; gap: 10px;">
                <div style="flex:1;">
                    <label style="font-size:12px;">Inizio (AAAA-MM-GG)</label>
                    <input type="text" name="high_season_start" value="<?php echo esc_attr($hs_start); ?>" placeholder="Es. 2026-08-01" style="width:100%;">
                </div>
                <div style="flex:1;">
                    <label style="font-size:12px;">Fine (AAAA-MM-GG)</label>
                    <input type="text" name="high_season_end" value="<?php echo esc_attr($hs_end); ?>" placeholder="Es. 2026-08-31" style="width:100%;">
                </div>
                <div style="flex:1;">
                    <label style="font-size:12px;">Prezzo (€)</label>
                    <input type="number" name="high_season_price" value="<?php echo esc_attr($hs_price); ?>" step="0.01" min="0" style="width:100%;">
                </div>
            </div>
        </div>

        <p><strong>Max ospiti:</strong><br>
            <input type="number" name="max_guests" value="<?php echo esc_attr($max_guests); ?>" min="1" style="width:100%;">
        </p>

        <?php
        // Recuperiamo i campi
        $avail_type = get_post_meta($post->ID, 'availability_type', true) ?: 'fixed'; // Ora il default è 'fixed' (whitelist)
        $custom_dates = get_post_meta($post->ID, 'custom_dates', true) ?: '';
        
        // --- NUOVO CAMPO FASCE ORARIE ---
        $available_times = get_post_meta($post->ID, 'available_times', true) ?: '';
        ?>

        <hr style="border: 0; border-top: 1px solid #ddd; margin: 20px 0;">
        <p><strong>🗓️ Regole Calendario:</strong><br>
            <select name="availability_type" style="width:100%; margin-bottom: 5px;">
                <option value="fixed" <?php selected($avail_type, 'fixed'); ?>>Chiuso di default (Inserisci sotto le date DISPONIBILI)</option>
                <option value="always" <?php selected($avail_type, 'always'); ?>>Aperto di default (Inserisci sotto le date BLOCCATE)</option>
            </select>
        </p>
        <p><strong>Date (Formato AAAA-MM-GG, separate da virgola):</strong><br>
            <textarea name="custom_dates" style="width:100%; height:60px;" placeholder="Es: 2026-08-15, 2026-08-16"><?php echo esc_textarea($custom_dates); ?></textarea>
        </p>

        <?php 
        // Mostriamo gli orari SOLO se NON è una camera o una struttura generica
        if ($post->post_type !== 'room' && $post->post_type !== 'structure'): 
        ?>
            <div style="background: #e0f2fe; padding: 15px; border: 1px solid #bae6fd; border-radius: 8px; margin: 15px 0;">
                <p style="margin-top:0; color:#0369a1;"><strong>⏱️ Fasce Orarie (Es. Tour/Corsi):</strong><br>
                    <span style="font-size:11px;">Inserisci gli orari disponibili separati da virgola (Es: 09:00, 11:30, 15:00). Lascia vuoto se non ci sono orari specifici.</span>
                </p>
                <input type="text" name="available_times" value="<?php echo esc_attr($available_times); ?>" placeholder="09:00, 11:30, 15:00" style="width:100%;">
            </div>
        <?php endif; ?>

        <hr style="border: 0; border-top: 1px solid #ddd; margin: 20px 0;">
        <p><strong>Prodotti Correlati (Pacchetto):</strong><br>
            <span style="font-size:12px; color:#666;">Tieni premuto CTRL (o CMD) per selezionarne più di uno.</span><br>
            <select name="linked_products[]" multiple style="width:100%; height: 120px; margin-top: 5px;">
                <?php foreach ($all_products->posts as $p_id): ?>
                    <option value="<?php echo esc_attr($p_id); ?>" <?php echo in_array($p_id, $linked_products) ? 'selected' : ''; ?>>
                        <?php echo esc_html(get_the_title($p_id) . ' (' . get_post_type($p_id) . ')'); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </p>
        <?php
    }

    public function save_metabox($post_id) {
        if (!isset($_POST['civiti_nonce']) || !wp_verify_nonce($_POST['civiti_nonce'], 'civiti_metabox_nonce')) return;
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
        if (!current_user_can('edit_post', $post_id)) return;

        // Salvataggi standard...
        if (isset($_POST['structure_id'])) update_post_meta($post_id, 'structure_id', intval($_POST['structure_id']));
        if (isset($_POST['base_price'])) update_post_meta($post_id, 'base_price', floatval($_POST['base_price']));
        if (isset($_POST['max_guests'])) update_post_meta($post_id, 'max_guests', intval($_POST['max_guests']));
        
        // Alta stagione
        if (isset($_POST['high_season_start'])) update_post_meta($post_id, 'high_season_start', sanitize_text_field($_POST['high_season_start']));
        if (isset($_POST['high_season_end'])) update_post_meta($post_id, 'high_season_end', sanitize_text_field($_POST['high_season_end']));
        if (isset($_POST['high_season_price'])) update_post_meta($post_id, 'high_season_price', floatval($_POST['high_season_price']));

        // Prodotti correlati
        if (isset($_POST['linked_products']) && is_array($_POST['linked_products'])) {
            update_post_meta($post_id, 'linked_products', array_map('intval', $_POST['linked_products']));
        } else {
            delete_post_meta($post_id, 'linked_products');
        }
        
        // Regole Calendario 
        if (isset($_POST['availability_type'])) update_post_meta($post_id, 'availability_type', sanitize_text_field($_POST['availability_type']));
        if (isset($_POST['custom_dates'])) update_post_meta($post_id, 'custom_dates', sanitize_textarea_field($_POST['custom_dates']));

        // Salvataggio Nuovi Campi Orario (Fasce Orarie multiple)
        if (isset($_POST['available_times'])) {
            update_post_meta($post_id, 'available_times', sanitize_text_field($_POST['available_times']));
        }
    }
}