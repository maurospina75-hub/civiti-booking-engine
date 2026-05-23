<?php
namespace Civiti\BookingEngine\Frontend;

class AddToCartHandler {

    public function hooks() {
        // Gestione dell'aggiunta al carrello su hook precoce e sicuro
        add_action('wp_loaded', [$this, 'handle_add_to_cart'], 20);
        add_action('woocommerce_before_calculate_totals', [$this, 'calculate_custom_price'], 20, 1);
        
        // INIEZIONE LIVE: Forza il nome e l'immagine reale nell'oggetto prodotto appena viene caricato dalla sessione
        add_filter('woocommerce_get_cart_item_from_session', [$this, 'load_custom_cart_item_data'], 20, 3);
        
        // Filtri di sicurezza per rendere acquistabili i prodotti fittizi (dummy)
        add_filter('woocommerce_is_purchasable', '__return_true', 99, 2);
        add_filter('woocommerce_product_get_price', [$this, 'force_woocommerce_price'], 99, 2);
        add_filter('woocommerce_product_get_regular_price', [$this, 'force_woocommerce_price'], 99, 2);
        
        // Visualizzazione dei metadati personalizzati (Date, Ospiti, Orari) sotto il titolo del prodotto
        add_filter('woocommerce_get_item_data', [$this, 'display_booking_data_in_cart'], 10, 2);
        add_action('woocommerce_checkout_create_order_line_item', [$this, 'save_booking_data_to_order'], 10, 4);
        
        // Mascheramento filtri vecchio stile (per compatibilità totale con temi legacy/classici)
        add_filter('woocommerce_cart_item_name', [$this, 'disguise_cart_item_name'], 10, 3);
        add_filter('woocommerce_cart_item_thumbnail', [$this, 'disguise_cart_item_thumbnail'], 10, 3);
        add_filter('woocommerce_cart_item_permalink', [$this, 'disguise_cart_item_permalink'], 10, 3);
    }

    public function handle_add_to_cart() {
        if (isset($_POST['civiti_add_to_cart']) && isset($_POST['product_id'])) {
            
            // Forza l'inizializzazione della sessione di WooCommerce per utenti anonimi
            if (function_exists('WC') && isset(WC()->session) && !WC()->session->has_session()) {
                WC()->session->set_customer_session_cookie(true);
            }

            $product_id = intval($_POST['product_id']);
            $start_date = sanitize_text_field($_POST['start_date']);
            $end_date   = !empty($_POST['end_date']) ? sanitize_text_field($_POST['end_date']) : $start_date;
            $booking_time = isset($_POST['booking_time']) ? sanitize_text_field($_POST['booking_time']) : '';
            
            $author_id = get_post_field('post_author', $product_id);
            $dummy_id  = $this->get_dummy_product_id($author_id);

            // Pacchetto dati del Prodotto Principale
            $main_data = [
                'civiti_booking' => [
                    'real_product_id' => $product_id,
                    'start_date'      => $start_date,
                    'end_date'        => $end_date,
                    'booking_time'    => $booking_time,
                    'adults'          => intval($_POST['adults']),
                    'children'        => intval($_POST['children']),
                    'is_extra'        => false
                ],
                'unique_key' => md5(microtime().rand())
            ];
            
            $added = WC()->cart->add_to_cart($dummy_id, 1, 0, [], $main_data);

            if (!$added) {
                wp_die("Impossibile aggiungere il prodotto al carrello. Verifica la configurazione di WooCommerce.");
            }

            // Pacchetto dati dei Prodotti Extra Selezionati
            if (!empty($_POST['civiti_extras']) && is_array($_POST['civiti_extras'])) {
                foreach ($_POST['civiti_extras'] as $extra_id) {
                    $extra_id = intval($extra_id);
                    $e_start  = !empty($_POST['civiti_extra_start'][$extra_id]) ? sanitize_text_field($_POST['civiti_extra_start'][$extra_id]) : $start_date;
                    $e_end    = !empty($_POST['civiti_extra_end'][$extra_id]) ? sanitize_text_field($_POST['civiti_extra_end'][$extra_id]) : $e_start;
                    $e_time   = !empty($_POST['civiti_extra_time'][$extra_id]) ? sanitize_text_field($_POST['civiti_extra_time'][$extra_id]) : '';

                    $extra_data = [
                        'civiti_booking' => [
                            'real_product_id' => $extra_id,
                            'start_date'      => $e_start,
                            'end_date'        => $e_end,
                            'booking_time'    => $e_time,
                            'adults'          => intval($_POST['adults']),
                            'children'        => intval($_POST['children']),
                            'is_extra'        => true
                        ],
                        'unique_key' => md5(microtime().rand())
                    ];
                    $ex_author = get_post_field('post_author', $extra_id);
                    $ex_dummy  = $this->get_dummy_product_id($ex_author);
                    WC()->cart->add_to_cart($ex_dummy, 1, 0, [], $extra_data);
                }
            }

            // Salva la sessione in modo esplicito prima di lanciare il redirect
            WC()->session->save_data();

            wp_safe_redirect(wc_get_cart_url());
            exit;
        }
    }

    // Eseguito ogni volta che WooCommerce calcola o aggiorna i totali nel carrello
    public function calculate_custom_price($cart_obj) {
        if (is_admin() && !defined('DOING_AJAX')) return;

        foreach ($cart_obj->get_cart() as $cart_item) {
            if (isset($cart_item['civiti_booking'])) {
                $b = $cart_item['civiti_booking'];
                $pid = $b['real_product_id'];
                
                // Sincronizzazione forzata del Titolo e dell'Immagine sul Prodotto Live del carrello
                $title = get_the_title($pid);
                if (!empty($b['is_extra'])) {
                    $title .= ' (Extra)';
                }
                $cart_item['data']->set_name($title);
                
                $thumb_id = get_post_thumbnail_id($pid);
                if ($thumb_id) {
                    $cart_item['data']->set_image_id($thumb_id);
                }

                // Logica di calcolo del prezzo (Camere a notti vs Esperienze a persona)
                $base_price = (float) get_post_meta($pid, 'base_price', true) ?: 0;
                $type = get_post_type($pid);
                $total_item_price = 0;

                if ($type === 'room') {
                    $start = new \DateTime($b['start_date']);
                    $end   = new \DateTime($b['end_date']);
                    $nights = $start->diff($end)->days;
                    if ($nights < 1) $nights = 1;
                    
                    $rules = json_decode(get_post_meta($pid, 'civiti_price_rules', true), true) ?: [];
                    for ($i = 0; $i < $nights; $i++) {
                        $current_day = (clone $start)->modify("+$i day")->format('Y-m-d');
                        $day_price = $base_price;
                        foreach ($rules as $r) {
                            if ($current_day >= $r['start'] && $current_day <= $r['end']) {
                                $day_price = (float) $r['price'];
                            }
                        }
                        $total_item_price += $day_price;
                    }
                } else {
                    $total_item_price = $base_price * ($b['adults'] + $b['children']);
                }

                $cart_item['data']->set_price($total_item_price);
            }
        }
    }

    // Eseguito all'inizializzazione del carrello (Garantisce che i dati siano iniettati subito a livello strutturale)
    public function load_custom_cart_item_data($cart_item, $values, $cart_item_key) {
        if (isset($values['civiti_booking'])) {
            $b = $values['civiti_booking'];
            $pid = $b['real_product_id'];
            
            $title = get_the_title($pid);
            if (!empty($b['is_extra'])) {
                $title .= ' (Extra)';
            }
            $cart_item['data']->set_name($title);
            
            $thumb_id = get_post_thumbnail_id($pid);
            if ($thumb_id) {
                $cart_item['data']->set_image_id($thumb_id);
            }
        }
        return $cart_item;
    }

    public function force_woocommerce_price($price, $product) {
        return empty($price) ? 1 : $price;
    }

    private function get_dummy_product_id($author_id) {
        if (!$author_id) $author_id = 1; 
        
        $option_name = 'civiti_dummy_booking_product_id_' . $author_id;
        $dummy_id = get_option($option_name);
        
        $needs_creation = false;
        if (!$dummy_id || get_post_type($dummy_id) !== 'product' || get_post_status($dummy_id) !== 'publish') {
            $needs_creation = true;
        }

        if ($needs_creation) {
            $dummy_id = wp_insert_post([
                'post_title'   => 'Prenotazione CiViTu',
                'post_status'  => 'publish',
                'post_type'    => 'product',
                'post_author'  => $author_id 
            ]);
            update_option($option_name, $dummy_id);
        }

        // Configurazione delle proprietà fisiche necessarie del Prodotto Dummy
        wp_set_object_terms($dummy_id, 'simple', 'product_type');
        update_post_meta($dummy_id, '_visibility', 'hidden'); 
        update_post_meta($dummy_id, '_virtual', 'yes'); 
        update_post_meta($dummy_id, '_price', '1');
        update_post_meta($dummy_id, '_regular_price', '1');
        update_post_meta($dummy_id, '_manage_stock', 'no'); 
        update_post_meta($dummy_id, '_stock_status', 'instock'); 
        update_post_meta($dummy_id, '_purchasable', 'yes');
        
        return $dummy_id;
    }

    // --- METODI DI MASCHERAMENTO LEGACY PER TEMI CLASSICI ---
    public function disguise_cart_item_name($name, $cart_item, $cart_item_key) {
        if (isset($cart_item['civiti_booking']['real_product_id'])) {
            $real_id = $cart_item['civiti_booking']['real_product_id'];
            $title = get_the_title($real_id);
            if (isset($cart_item['civiti_booking']['is_extra']) && $cart_item['civiti_booking']['is_extra']) {
                $title .= ' <span style="font-size: 0.85em; color: #64748b;">(Extra)</span>';
            }
            return sprintf('<a href="%s" style="font-weight:bold; color:#1a4d8f;">%s</a>', esc_url(get_permalink($real_id)), $title);
        }
        return $name;
    }

    public function disguise_cart_item_thumbnail($thumbnail, $cart_item, $cart_item_key) {
        if (isset($cart_item['civiti_booking']['real_product_id'])) {
            $real_id = $cart_item['civiti_booking']['real_product_id'];
            if (has_post_thumbnail($real_id)) return get_the_post_thumbnail($real_id, 'woocommerce_thumbnail');
        }
        return $thumbnail;
    }

    public function disguise_cart_item_permalink($permalink, $cart_item, $cart_item_key) {
        if (isset($cart_item['civiti_booking']['real_product_id'])) return get_permalink($cart_item['civiti_booking']['real_product_id']);
        return $permalink;
    }

    // Metadati visualizzati graficamente nel carrello sotto al titolo
    public function display_booking_data_in_cart($item_data, $cart_item) {
        if (isset($cart_item['civiti_booking'])) {
            $b = $cart_item['civiti_booking'];
            $date_val = date('d/m/Y', strtotime($b['start_date']));
            if ($b['end_date'] && $b['end_date'] != $b['start_date']) {
                $date_val .= ' - ' . date('d/m/Y', strtotime($b['end_date']));
            }
            $item_data[] = ['name' => 'Periodo', 'value' => $date_val];
            $item_data[] = ['name' => 'Partecipanti', 'value' => $b['adults'] . ' Adulti' . ($b['children'] > 0 ? ', ' . $b['children'] . ' Bambini' : '')];
            if (!empty($b['booking_time'])) {
                $item_data[] = ['name' => 'Orario Appuntamento', 'value' => $b['booking_time']];
            }
        }
        return $item_data;
    }

    // Travasa i dati dal carrello ai dati nativi dell'ordine finale dopo il pagamento
    public function save_booking_data_to_order($item, $cart_item_key, $values, $order) {
        if (isset($values['civiti_booking'])) {
            $b = $values['civiti_booking'];
            $real_id = $b['real_product_id'];
            $item->set_name(get_the_title($real_id));
            $item->add_meta_data('product_id', $real_id, true);
            $item->add_meta_data('Data Inizio', date('d/m/Y', strtotime($b['start_date'])), true);
            if ($b['start_date'] !== $b['end_date']) $item->add_meta_data('Data Fine', date('d/m/Y', strtotime($b['end_date'])), true);
            if (!empty($b['booking_time'])) $item->add_meta_data('Orario', $b['booking_time'], true);
            $item->add_meta_data('Adulti', $b['adults'], true);
            $item->add_meta_data('Bambini', $b['children'], true);
            
            $item->add_meta_data('_civiti_start_date', $b['start_date'], true);
            $item->add_meta_data('_civiti_end_date', $b['end_date'], true);
            $item->add_meta_data('_civiti_booking_time', $b['booking_time'], true);
        }
    }
}