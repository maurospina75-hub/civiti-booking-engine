<?php
namespace Civiti\BookingEngine\Api;

use WP_REST_Request;
use WP_Error;
use WP_Query;
use Civiti\BookingEngine\Utils\DateHelper; // Usiamo la nostra nuova arma segreta!

class RestEndpoints {

    private $product_types = ['room', 'tour', 'event', 'cooking_class', 'diving', 'wellness', 'trekking'];

    public function hooks() {
        add_action('rest_api_init', [$this, 'register_routes']);
    }

    public function register_routes() {
        register_rest_route('civiti/v1', '/strutture/', [
            'methods'             => 'GET',
            'callback'            => [$this, 'get_manager_structures'],
            'permission_callback' => [$this, 'check_permissions'],
        ]);

        register_rest_route('civiti/v1', '/strutture/(?P<id>\d+)', [
            'methods'             => 'POST',
            'callback'            => [$this, 'update_item'],
            'permission_callback' => [$this, 'check_update_permissions'],
        ]);
        
        register_rest_route('civiti/v1', '/prenotazioni/', [
            'methods'             => 'GET',
            'callback'            => [$this, 'get_manager_bookings'],
            'permission_callback' => [$this, 'check_permissions'],
        ]);
    }

    public function check_permissions() {
        return is_user_logged_in();
    }

    public function get_manager_structures(WP_REST_Request $request) {
        if (!isset($_SERVER['HTTP_AUTHORIZATION']) && isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
            $_SERVER['HTTP_AUTHORIZATION'] = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
        }

        $user_id = get_current_user_id();

        if ($user_id <= 0) {
            return new WP_Error('rest_not_logged_in', 'Errore Autenticazione: ID Utente non rilevato.', ['status' => 401]);
        }

        $args = [
            'post_type'      => 'structure',
            'posts_per_page' => -1,
            'post_status'    => 'any',
        ];

        if (!current_user_can('administrator')) {
            $args['meta_query'] = [
                [
                    'key'     => 'assigned_manager',
                    'value'   => $user_id,
                    'compare' => '='
                ]
            ];
        }

        $query = new WP_Query($args);
        $response = [];

        if ($query->have_posts()) {
            foreach ($query->posts as $post) {
                $prodotti = [];
                $sub_query = new WP_Query([
                    'post_type'      => $this->product_types,
                    'posts_per_page' => -1,
                    'post_status'    => 'any',
                    'meta_query'     => [[
                        'key'     => 'structure_id',
                        'value'   => $post->ID,
                        'compare' => '='
                    ]]
                ]);

                foreach ($sub_query->posts as $p) {
                    $prodotti[] = [
                        'id'     => $p->ID,
                        'titolo' => $p->post_title,
                        'tipo'   => $p->post_type,
                        'meta'   => $this->get_clean_meta($p->ID)
                    ];
                }

                $response[] = [
                    'id'       => $post->ID,
                    'titolo'   => $post->post_title,
                    'tipo'     => $post->post_type,
                    'meta'     => $this->get_clean_meta($post->ID),
                    'prodotti' => $prodotti
                ];
            }
        }

        return rest_ensure_response($response);
    }

    private function get_clean_meta($post_id) {
        $all_meta = get_post_meta($post_id);
        $clean = [];
        foreach ($all_meta as $key => $value) {
            if (strpos($key, '_') !== 0) {
                $clean[$key] = maybe_unserialize($value[0]);
            }
        }
        return $clean;
    }

    public function check_update_permissions(WP_REST_Request $request) {
        $user_id = get_current_user_id();
        if ($user_id <= 0) return false;
        if (current_user_can('administrator')) return true;

        $post_id = (int) $request['id'];
        $post = get_post($post_id);

        if (!$post) return false;

        if ($post->post_type === 'structure') {
            $manager = get_post_meta($post_id, 'assigned_manager', true);
            return (int)$manager === $user_id;
        }

        if (in_array($post->post_type, $this->product_types)) {
            $struct_id = get_post_meta($post_id, 'structure_id', true);
            $manager = get_post_meta($struct_id, 'assigned_manager', true);
            return (int)$manager === $user_id;
        }

        return false;
    }

    public function update_item(WP_REST_Request $request) {
        $post_id = (int) $request['id'];
        $params = $request->get_json_params();

        if (!empty($params['titolo'])) {
            wp_update_post([
                'ID' => $post_id, 
                'post_title' => sanitize_text_field($params['titolo'])
            ]);
        }

        if (!empty($params['meta']) && is_array($params['meta'])) {
            foreach ($params['meta'] as $key => $val) {
                
                // --- FINE DELLA "GOD MODE" ---
                // Salvataggio sicuro ed elegantemente compatibile con WP Cache
                if ($key === 'civiti_price_rules') {
                    // Gestione di eliminazione se il valore è vuoto
                    if (empty($val) || (is_string($val) && (wp_unslash($val) === '[]' || wp_unslash($val) === ''))) {
                        delete_post_meta($post_id, 'civiti_price_rules');
                        continue;
                    }

                    // Normalizziamo l'input in un array puro PHP
                    $rules_array = is_array($val) ? $val : json_decode(wp_unslash($val), true);

                    if (empty($rules_array)) {
                        delete_post_meta($post_id, 'civiti_price_rules');
                    } else {
                        // wp_slash preserva le virgolette del JSON durante il passaggio in update_post_meta()
                        update_post_meta($post_id, 'civiti_price_rules', wp_slash(wp_json_encode($rules_array)));
                    }
                    continue; 
                }

                // Altri metadati (Proteggiamo id struttura e manager da modifiche API errate)
                if (!in_array($key, ['structure_id', 'assigned_manager'])) {
                    // Sanitizziamo eventuali input testo per sicurezza
                    $safe_val = is_string($val) ? sanitize_textarea_field($val) : $val;
                    update_post_meta($post_id, sanitize_key($key), $safe_val);
                }
            }
        }

        return rest_ensure_response(['success' => true, 'message' => 'Dati salvati in sicurezza nativa']);
    }

    public function get_manager_bookings(WP_REST_Request $request) {
        if (!isset($_SERVER['HTTP_AUTHORIZATION']) && isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
            $_SERVER['HTTP_AUTHORIZATION'] = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
        }

        $user_id = get_current_user_id();
        if ($user_id <= 0) return new WP_Error('rest_not_logged_in', 'Utente non autenticato', ['status' => 401]);

        $struct_args = [
            'post_type' => 'structure',
            'posts_per_page' => -1,
            'fields' => 'ids'
        ];
        if ($user_id !== 1) { 
            $struct_args['meta_query'] = [[ 'key' => 'assigned_manager', 'value' => $user_id, 'compare' => '=' ]];
        }
        $allowed_structures = get_posts($struct_args);

        if (empty($allowed_structures)) {
            return rest_ensure_response([]);
        }

        $book_args = [
            'post_type' => 'booking',
            'posts_per_page' => -1,
            'post_status' => 'publish'
        ];
        if ($user_id !== 1) {
            $book_args['meta_query'] = [[ 'key' => 'structure_id', 'value' => $allowed_structures, 'compare' => 'IN' ]];
        }
        
        $bookings = get_posts($book_args);
        $events = [];

        foreach ($bookings as $post) {
            $start_date   = get_post_meta($post->ID, 'start_date', true);
            $end_date     = get_post_meta($post->ID, 'end_date', true);
            $product_id   = get_post_meta($post->ID, 'product_id', true);
            $structure_id = get_post_meta($post->ID, 'structure_id', true);
            $product_type = get_post_meta($post->ID, 'product_type', true);
            $wc_order_id  = get_post_meta($post->ID, 'wc_order_id', true);
            
            $adults       = get_post_meta($post->ID, 'adults', true) ?: 1;
            $children     = get_post_meta($post->ID, 'children', true) ?: 0;
            $price        = get_post_meta($post->ID, 'price', true) ?: 0;
            
            if (empty($start_date) || empty($end_date)) continue;

            $product_name  = get_the_title($product_id) ?: 'Prodotto N/D';
            $struct_name   = get_the_title($structure_id) ?: 'Struttura N/D';
            $is_manual = empty($wc_order_id);
            
            if ($is_manual) {
                $color = '#4b5563'; 
                $booking_title = "🔒 BLOCCO - {$product_name}";
            } else {
                $color = '#0b6cff';
                if ($product_type === 'room') $color = '#6366f1';
                if ($product_type === 'tour') $color = '#10b981';
                if ($product_type === 'event') $color = '#f59e0b';
                $booking_title = "Pren. #{$post->ID} - {$product_name}";
            }

            try {
                // Per interfacciarsi con librerie JS come FullCalendar, la data finale deve spesso essere il giorno successivo (+1 day)
                $end_date_obj = new \DateTime($end_date);
                $end_date_obj->modify('+1 day');
                $formatted_end = $end_date_obj->format('Y-m-d');
            } catch (\Exception $e) { continue; }

            $events[] = [
                'id'    => $post->ID,
                'title' => $booking_title,
                'start' => $start_date,
                'end'   => $formatted_end,
                'color' => $color,
                'allDay'=> true,
                'extendedProps' => [
                    'structName' => $struct_name,
                    'adults'     => $adults,
                    'children'   => $children,
                    'price'      => $price,
                    'isManual'   => $is_manual
                ]
            ];
        }

        // AGGIUNTA DEI BLOCCHI (REGOLE DINAMICHE) AL CALENDARIO
        foreach ($allowed_structures as $struct_id) {
            $products = get_posts([
                'post_type' => $this->product_types,
                'meta_query' => [['key' => 'structure_id', 'value' => $struct_id]]
            ]);

            foreach ($products as $p) {
                $rules_raw = get_post_meta($p->ID, 'civiti_price_rules', true);
                
                // Decodifica JSON sicura
                $rules = json_decode(stripslashes((string)$rules_raw), true);
                if (!$rules && is_string($rules_raw)) $rules = json_decode($rules_raw, true);

                if (is_array($rules)) {
                    foreach ($rules as $rule) {
                        if (isset($rule['status']) && $rule['status'] === 'closed') {
                            $events[] = [
                                'id'    => 'block-' . $p->ID . '-' . $rule['start'],
                                'title' => "🚫 CHIUSO - {$p->post_title}",
                                'start' => $rule['start'],
                                'end'   => date('Y-m-d', strtotime($rule['end'] . ' +1 day')),
                                'color' => '#ef4444', 
                                'allDay'=> true,
                                'extendedProps' => [
                                    'structName' => get_the_title($struct_id),
                                    'isManual'   => true,
                                    'price'      => 0
                                ]
                            ];
                        }
                    }
                }
            }
        }

        return rest_ensure_response($events);
    }
}