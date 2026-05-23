<?php
namespace Civiti\BookingEngine\Booking;

class SearchService {
    
    public function search(array $args): array {
        global $wpdb;

        // 1. PREPARAZIONE DATE
        $req_start_raw = !empty($args['start_date']) ? $args['start_date'] : '';
        $req_end_raw   = !empty($args['end_date']) ? $args['end_date'] : '';
        
        if (empty($req_start_raw) || empty($req_end_raw)) return [];

        $req_start = date('Y-m-d', strtotime(str_replace('/', '-', $req_start_raw)));
        $req_end   = date('Y-m-d', strtotime(str_replace('/', '-', $req_end_raw)));

        $adults   = !empty($args['adults']) ? (int) $args['adults'] : 1;
        $children = !empty($args['children']) ? (int) $args['children'] : 0;
        $guests   = $adults + $children;

        $pt = !empty($args['product_type']) ? $args['product_type'] : ['room', 'tour', 'event', 'cooking_class', 'diving', 'wellness', 'trekking'];
        if (is_string($pt)) $pt = array_filter(array_map('trim', explode(',', $pt)));

        // Generiamo l'array di tutte le date richieste dall'utente
        $user_date_range = [];
        $current = new \DateTime($req_start);
        $last    = new \DateTime($req_end);
        while ($current <= $last) {
            $user_date_range[] = $current->format('Y-m-d');
            $current->modify('+1 day');
        }

        $table = $wpdb->prefix . 'civiti_availability';
        $unavailable_ids = [0]; 

        // 2. SQL: Occupazione reale (Overbooking)
        $rooms_sql = $wpdb->prepare("
            SELECT DISTINCT product_id FROM {$table}
            WHERE date >= %s AND date <= %s AND (total - booked) < %d
        ", $req_start, $req_end, $guests);

        $full_rooms = $wpdb->get_col($rooms_sql);
        if (!empty($full_rooms)) $unavailable_ids = array_merge($unavailable_ids, $full_rooms);

        // 3. RECUPERO CANDIDATI
        $query_args = [
            'post_type'      => $pt,
            'post_status'    => 'publish',
            'posts_per_page' => 200,
            'fields'         => 'ids',
            'post__not_in'   => array_unique($unavailable_ids)
        ];

        if (!empty($args['structure_id'])) {
            $query_args['meta_query'][] = ['key' => 'structure_id', 'value' => (int) $args['structure_id'], 'compare' => '='];
        }

        $query = new \WP_Query($query_args);
        $results = [];

        // 4. FILTRO FINALE
        foreach ($query->posts as $post_id) {
            $p_id = is_object($post_id) ? $post_id->ID : $post_id;
            $type = get_post_type($p_id);

            // A. CONTROLLO DISPONIBILITA' CUSTOM (Whitelist/Blacklist)
            $avail_type = get_post_meta($p_id, 'availability_type', true) ?: 'fixed';
            $custom_dates_str = get_post_meta($p_id, 'custom_dates', true) ?: '';
            $custom_dates = array_filter(array_map('trim', explode(',', $custom_dates_str)));

            if ($avail_type === 'fixed') {
                // CHIUSO DI DEFAULT: Cerchiamo se c'è ALMENO una data disponibile nel range utente
                $intersection = array_intersect($user_date_range, $custom_dates);
                
                if ($type === 'room') {
                    // Per le camere servono TUTTE le notti
                    if (count($intersection) < count($user_date_range)) continue;
                } else {
                    // Per Tour/Diving basta che ci sia ALMENO un giorno
                    if (empty($intersection)) continue;
                }
            } else {
                // APERTO DI DEFAULT: Se l'utente cerca un range che è TUTTO coperto da date bloccate, lo nascondiamo
                $intersection = array_intersect($user_date_range, $custom_dates);
                if (count($intersection) === count($user_date_range)) continue;
            }

            // B. CONTROLLO CHIUSURE MANUALI DA APP
            $rules_raw = get_post_meta($p_id, 'civiti_price_rules', true);
            $rules = is_string($rules_raw) ? json_decode(stripslashes($rules_raw), true) : $rules_raw;
            if (is_array($rules)) {
                $is_blocked = false;
                foreach ($rules as $rule) {
                    if (isset($rule['status']) && $rule['status'] === 'closed') {
                        if ($req_start <= $rule['end'] && $req_end >= $rule['start']) {
                            $is_blocked = true; break;
                        }
                    }
                }
                if ($is_blocked) continue;
            }

            // C. CAPIENZA
            $max_guests = (int) get_post_meta($p_id, 'max_guests', true) ?: 999;
            if ($guests > $max_guests) continue;

            $results[] = [
                'id'           => $p_id,
                'type'         => $type,
                'title'        => get_the_title($p_id),
                'structure'    => get_the_title(get_post_meta($p_id, 'structure_id', true)),
                'price_from'   => (float) get_post_meta($p_id, 'base_price', true) ?: 0,
                'availability' => true
            ];
        }

        return $results;
    }

    private function get_upsells($post_id) {
        $linked_ids = get_post_meta($post_id, 'linked_products', true) ?: [];
        $upsells = [];
        foreach ((array)$linked_ids as $lid) {
            if (get_post_status($lid) === 'publish') {
                $upsells[] = [
                    'id'    => $lid,
                    'title' => get_the_title($lid),
                    'price' => get_post_meta($lid, 'base_price', true),
                    'type'  => get_post_type($lid)
                ];
            }
        }
        return $upsells;
    }
}