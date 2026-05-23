<?php
namespace Civiti\BookingEngine\Integration;

class WCFMIntegration {

    public function hooks() {
        // --- 1. SINCRONIZZAZIONE RUOLI UTENTE ---
        add_action('set_user_role', [$this, 'sync_manager_to_wcfm_vendor'], 10, 3);
        add_action('user_register', [$this, 'assign_wcfm_vendor_on_registration'], 10, 1);

        // --- 2. SINCRONIZZAZIONE AUTORE PRODOTTO ---
        add_action('save_post', [$this, 'sync_manager_to_author'], 20, 2);

        // --- 3. INTEGRAZIONE FRONTEND NEGOZIO WCFM ---
        add_filter('wcfmmp_store_tabs', [$this, 'add_civiti_store_tab'], 10, 2);
        add_action('wcfmmp_store_tab_content_civiti_products', [$this, 'render_civiti_store_tab_content'], 10, 2);

        // --- 4. GESTIONE CARRELLO E SPLIT PAYMENT ---
        add_filter('wcfmmp_cart_vendor', [$this, 'force_civiti_cart_vendor'], 10, 3);
        add_filter('wcfm_vendor_id_from_product', [$this, 'force_civiti_product_vendor'], 10, 2);
        add_action('woocommerce_checkout_create_order_line_item', [$this, 'force_vendor_on_order_item'], 20, 4);
        add_filter('wcfmmp_order_item_vendor_id', [$this, 'force_wcfm_commission_vendor'], 99, 4);

        // --- 5. SINCRONIZZAZIONE DATI VETRINA ---
        add_action('save_post', [$this, 'sync_structure_to_wcfm_store'], 30, 2);

        // --- 6. SCRIPT RETROATTIVO (Avviabile via URL) ---
        add_action('admin_init', [$this, 'retroactive_vendor_sync']);
    }

    /**
     * IL MOTORE DI RICERCA DEL GESTORE
     * Risolve il problema risalendo dalla Camera -> Struttura -> Manager.
     */
    public function get_civiti_vendor_id($post_id) {
        $post_type = get_post_type($post_id);
        
        // Se stiamo controllando una struttura, il manager è qui
        if ($post_type === 'structure') {
            return get_post_meta($post_id, 'assigned_manager', true);
        }
        
        // Se stiamo controllando una Camera, Tour, ecc...
        $civiti_types = ['room', 'tour', 'event', 'cooking_class', 'diving', 'wellness', 'trekking'];
        if (in_array($post_type, $civiti_types)) {
            // Troviamo a quale struttura appartiene
            $structure_id = get_post_meta($post_id, 'structure_id', true);
            if ($structure_id) {
                // Troviamo chi gestisce quella struttura
                return get_post_meta($structure_id, 'assigned_manager', true);
            }
        }
        
        return false;
    }

    // ==========================================
    // 1. GESTIONE RUOLI
    // ==========================================
    public function sync_manager_to_wcfm_vendor($user_id, $role, $old_roles) {
        if ($role === 'civiti_manager') {
            $user = new \WP_User($user_id);
            $user->add_role('wcfm_vendor'); 
        }
    }

    public function assign_wcfm_vendor_on_registration($user_id) {
        $user = new \WP_User($user_id);
        if (in_array('civiti_manager', (array) $user->roles)) {
            $user->add_role('wcfm_vendor');
        }
    }

    // ==========================================
    // 2. GESTIONE AUTORE PRODOTTI CIVITI
    // ==========================================
    public function sync_manager_to_author($post_id, $post) {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;

        // Troviamo il VERO manager usando la nostra nuova funzione
        $manager_id = $this->get_civiti_vendor_id($post_id);

        if (!empty($manager_id) && $post->post_author != $manager_id) {
            remove_action('save_post', [$this, 'sync_manager_to_author'], 20);
            
            wp_update_post([
                'ID'          => $post_id,
                'post_author' => intval($manager_id)
            ]);

            add_action('save_post', [$this, 'sync_manager_to_author'], 20, 2);
        }
    }

    // ==========================================
    // 3. VETRINA NEGOZIO PUBBLICO
    // ==========================================
    public function add_civiti_store_tab($store_tabs, $vendor_id) {
        $store_tabs['civiti_products'] = 'Esperienze e Camere';
        return $store_tabs;
    }

    public function render_civiti_store_tab_content($vendor_id, $store_info) {
        $civiti_query = new \WP_Query([
            'post_type'      => ['room', 'tour', 'event', 'cooking_class', 'diving', 'wellness', 'trekking'],
            'author'         => intval($vendor_id),
            'post_status'    => 'publish',
            'posts_per_page' => -1
        ]);

        echo '<div class="civiti-wcfm-store-products" style="margin-top: 20px;">';
        if ($civiti_query->have_posts()) {
            echo '<ul style="list-style: none; padding: 0; display: flex; flex-wrap: wrap; gap: 20px; margin: 0;">';
            while ($civiti_query->have_posts()) {
                $civiti_query->the_post();
                $price = get_post_meta(get_the_ID(), 'base_price', true);
                echo '<li style="border: 1px solid #e5e7eb; padding: 15px; border-radius: 8px; width: calc(50% - 10px); background: #fff;">';
                echo '<h4 style="margin: 0 0 10px 0;">' . get_the_title() . '</h4>';
                echo '<a href="' . get_permalink() . '">Scopri di più</a></li>';
            }
            echo '</ul>';
            wp_reset_postdata();
        } else {
            echo '<p>Nessuna proposta disponibile.</p>';
        }
        echo '</div>';
    }

    // ==========================================
    // 4. MOTORE DEI PAGAMENTI E COMMISSIONI
    // ==========================================
    public function force_civiti_cart_vendor($vendor_id, $cart_item_key, $cart_item) {
        if (isset($cart_item['civiti_booking']['real_product_id'])) {
            $vendor = $this->get_civiti_vendor_id($cart_item['civiti_booking']['real_product_id']);
            return $vendor ? intval($vendor) : $vendor_id;
        }
        return $vendor_id;
    }

    public function force_civiti_product_vendor($vendor_id, $product_id) {
        if (!$product_id) return $vendor_id;
        $vendor = $this->get_civiti_vendor_id($product_id);
        return $vendor ? intval($vendor) : $vendor_id;
    }

    public function force_vendor_on_order_item($item, $cart_item_key, $values, $order) {
        if (isset($values['civiti_booking']['real_product_id'])) {
            $vendor = $this->get_civiti_vendor_id($values['civiti_booking']['real_product_id']);
            if ($vendor) {
                $item->add_meta_data('_vendor_id', $vendor, true);
                $item->add_meta_data('_wcfm_vendor_id', $vendor, true);
            }
        }
    }

    public function force_wcfm_commission_vendor($vendor_id, $item_id, $item, $order_id) {
        $civiti_vendor_id = $item->get_meta('_wcfm_vendor_id');
        if (!empty($civiti_vendor_id)) return intval($civiti_vendor_id);

        $product_id = $item->get_product_id();
        if ($product_id) {
            $author_id = get_post_field('post_author', $product_id);
            if ($author_id) return intval($author_id);
        }
        return $vendor_id;
    }

    // ==========================================
    // 5. SINCRONIZZAZIONE DATI VETRINA WCFM
    // ==========================================
    public function sync_structure_to_wcfm_store($post_id, $post) {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
        if ($post->post_type !== 'structure') return;

        $manager_id = get_post_meta($post_id, 'assigned_manager', true);
        if (!$manager_id) return;

        $wcfm_settings = get_user_meta($manager_id, 'wcfmmp_profile_settings', true) ?: [];
        $wcfm_settings['store_name'] = sanitize_text_field($post->post_title);
        $wcfm_settings['shop_description'] = wp_kses_post($post->post_content);
        if (has_post_thumbnail($post_id)) {
            $wcfm_settings['gravatar'] = esc_url(get_the_post_thumbnail_url($post_id, 'full')); 
        }

        update_user_meta($manager_id, 'wcfmmp_profile_settings', $wcfm_settings);
        update_user_meta($manager_id, 'store_name', sanitize_text_field($post->post_title));
        update_user_meta($manager_id, 'wcfmmp_store_name', sanitize_text_field($post->post_title));
    }

    // ==========================================
    // 6. SCRIPT RETROATTIVO AGGIORNATO (Cura tutti i prodotti)
    // ==========================================
    public function retroactive_vendor_sync() {
        if (isset($_GET['sync_civiti_vendors']) && $_GET['sync_civiti_vendors'] === 'yes' && current_user_can('manage_options')) {
            $count_users = 0;
            $count_posts = 0;

            // Recupera TUTTI i prodotti e strutture
            $all_posts = get_posts([
                'post_type'      => ['structure', 'room', 'tour', 'event', 'cooking_class', 'diving', 'wellness', 'trekking'],
                'posts_per_page' => -1,
                'post_status'    => 'any'
            ]);

            foreach ($all_posts as $p) {
                $vendor_id = $this->get_civiti_vendor_id($p->ID);
                
                if ($vendor_id) {
                    // 1. Promuove l'utente se non è venditore
                    $user = new \WP_User($vendor_id);
                    if ($user->exists() && !in_array('wcfm_vendor', (array) $user->roles)) {
                        $user->add_role('wcfm_vendor');
                        $count_users++;
                    }

                    // 2. Forza l'autore corretto nel Database!
                    if ($p->post_author != $vendor_id) {
                        wp_update_post([
                            'ID'          => $p->ID,
                            'post_author' => intval($vendor_id)
                        ]);
                        $count_posts++;
                    }
                }
            }

            add_action('admin_notices', function() use ($count_users, $count_posts) {
                echo '<div class="notice notice-success is-dismissible"><p><strong>Sincronizzazione Massiva Completata!</strong> ' . $count_users . ' gestori promossi e <strong>' . $count_posts . ' Prodotti/Strutture</strong> riassegnati al venditore corretto.</p></div>';
            });
        }
    }
}