<?php
namespace Civiti\BookingEngine\CPT;

class BookingMetabox {

    public function hooks() {
        // Aggiunge il box solo nella schermata delle Prenotazioni
        add_action('add_meta_boxes', [$this, 'register_metabox']);
        add_action('save_post', [$this, 'save_metabox']);
    }

    public function register_metabox() {
        add_meta_box(
            'civiti_booking_details_box',
            'Dettagli Prenotazione (Manuale)',
            [$this, 'render_metabox'],
            'booking',
            'normal', // Lo mettiamo grande al centro
            'high'
        );
    }

    public function render_metabox($post) {
        wp_nonce_field('civiti_booking_nonce', 'civiti_b_nonce');

        // Recuperiamo i dati salvati (se stiamo modificando una prenotazione esistente)
        $product_id = get_post_meta($post->ID, 'product_id', true);
        $start_date = get_post_meta($post->ID, 'start_date', true);
        $end_date   = get_post_meta($post->ID, 'end_date', true);
        $adults     = get_post_meta($post->ID, 'adults', true) ?: 2;
        $children   = get_post_meta($post->ID, 'children', true) ?: 0;
        $price      = get_post_meta($post->ID, 'price', true) ?: 0;

        // Recuperiamo i prodotti disponibili per questo specifico utente
        $is_admin = current_user_can('administrator');
        $manager_id = get_current_user_id();

        $product_args = [
            'post_type'      => ['room', 'tour', 'event', 'cooking_class', 'diving', 'wellness', 'trekking'],
            'posts_per_page' => -1,
            'post_status'    => 'publish',
        ];

        // Se è Mario (il gestore), filtriamo per mostrargli SOLO le sue camere
        if (!$is_admin) {
            $structures = get_posts([
                'post_type'      => 'structure',
                'posts_per_page' => -1,
                'fields'         => 'ids',
                'meta_query'     => [
                    ['key' => 'assigned_manager', 'value' => $manager_id, 'compare' => '=']
                ]
            ]);

            if (!empty($structures)) {
                $product_args['meta_query'] = [
                    ['key' => 'structure_id', 'value' => $structures, 'compare' => 'IN']
                ];
            } else {
                $product_args['post__in'] = [0]; // Nessuna struttura = Nessun prodotto
            }
        }

        $products = get_posts($product_args);

        // --- INIZIO INTERFACCIA HTML ---
        ?>
        <div style="display: flex; flex-wrap: wrap; gap: 20px;">
            
            <div style="flex: 1; min-width: 250px;">
                <p><strong>Camera / Tour / Servizio:</strong><br>
                    <select name="product_id" style="width:100%;" required>
                        <option value="">— Seleziona Prodotto —</option>
                        <?php foreach ($products as $p): ?>
                            <option value="<?php echo esc_attr($p->ID); ?>" <?php selected($product_id, $p->ID); ?>>
                                <?php echo esc_html($p->post_title . ' (' . $p->post_type . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </p>
            </div>

            <div style="flex: 1; min-width: 250px; display: flex; gap: 10px;">
                <div style="flex: 1;">
                    <p><strong>Check-in:</strong><br>
                        <input type="date" name="start_date" value="<?php echo esc_attr($start_date); ?>" style="width:100%;" required>
                    </p>
                </div>
                <div style="flex: 1;">
                    <p><strong>Check-out:</strong><br>
                        <input type="date" name="end_date" value="<?php echo esc_attr($end_date); ?>" style="width:100%;" required>
                    </p>
                </div>
            </div>

        </div>

        <div style="display: flex; flex-wrap: wrap; gap: 20px; margin-top: 10px; padding-top: 15px; border-top: 1px solid #ddd;">
            
            <div style="flex: 1; min-width: 150px;">
                <p><strong>Adulti:</strong><br>
                    <input type="number" name="adults" value="<?php echo esc_attr($adults); ?>" min="1" style="width:100%;">
                </p>
            </div>
            <div style="flex: 1; min-width: 150px;">
                <p><strong>Bambini:</strong><br>
                    <input type="number" name="children" value="<?php echo esc_attr($children); ?>" min="0" style="width:100%;">
                </p>
            </div>

            <div style="flex: 1; min-width: 150px;">
                <p><strong>Prezzo Totale (€):</strong><br>
                    <span style="font-size:11px; color:#666;">(Lascia 0 se è solo un blocco date)</span><br>
                    <input type="number" name="price" value="<?php echo esc_attr($price); ?>" step="0.01" min="0" style="width:100%;">
                </p>
            </div>

        </div>
        <?php
    }

    public function save_metabox($post_id) {
        if (!isset($_POST['civiti_b_nonce']) || !wp_verify_nonce($_POST['civiti_b_nonce'], 'civiti_booking_nonce')) {
            return;
        }
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) { return; }
        if (!current_user_can('edit_post', $post_id)) { return; }

        $fields = ['product_id', 'start_date', 'end_date', 'adults', 'children', 'price'];

        foreach ($fields as $field) {
            if (isset($_POST[$field]) && $_POST[$field] !== '') {
                // Recuperiamo il product_type al volo per salvarlo nel DB in base al prodotto scelto
                if ($field === 'product_id') {
                    $prod_id = intval($_POST['product_id']);
                    update_post_meta($post_id, 'product_id', $prod_id);
                    update_post_meta($post_id, 'product_type', get_post_type($prod_id));
                    
                    // Salviamo anche l'ID della struttura per comodità di filtro
                    $struct_id = get_post_meta($prod_id, 'structure_id', true);
                    update_post_meta($post_id, 'structure_id', $struct_id);
                } else {
                    update_post_meta($post_id, $field, sanitize_text_field($_POST[$field]));
                }
            } else {
                delete_post_meta($post_id, $field);
            }
        }
    }
}