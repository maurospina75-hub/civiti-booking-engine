<?php
namespace Civiti\BookingEngine\Frontend;

use Civiti\BookingEngine\Database\AvailabilityManager;

class BookingSync {

    public function hooks() {
        // I 3 ganci a prova di bomba: scattano SOLO quando l'ordine è ufficialmente registrato e valido
        add_action('woocommerce_order_status_processing', [$this, 'generate_bookings'], 10, 1);
        add_action('woocommerce_order_status_completed', [$this, 'generate_bookings'], 10, 1);
        add_action('woocommerce_order_status_on-hold', [$this, 'generate_bookings'], 10, 1);
        
        // Cancellazione (per liberare il posto se il cliente non paga o disdice)
        add_action('woocommerce_order_status_cancelled', [$this, 'delete_bookings'], 10, 1);
        add_action('woocommerce_order_status_failed', [$this, 'delete_bookings'], 10, 1);
        add_action('woocommerce_order_status_refunded', [$this, 'delete_bookings'], 10, 1);
    }

    public function generate_bookings($order_id) {
        $order = wc_get_order($order_id);
        if (!$order) return;

        // Timbro di sicurezza: se abbiamo già processato questo ordine, ci fermiamo per evitare doppioni nel calendario
        if ($order->get_meta('_civiti_bookings_generated') === 'yes') return;

        $has_bookings = false;

        foreach ($order->get_items() as $item_id => $item) {
            // Se manca la data, significa che ha comprato un prodotto normale (es. maglietta), ignoriamo
            $start = $item->get_meta('_civiti_start_date');
            if (empty($start)) continue;

            // 1. Recuperiamo l'ID VERO della Camera/Tour
            $real_id = $item->get_meta('product_id');
            
            // Piano B d'emergenza nel caso WooCommerce abbia mangiato il meta "product_id"
            if (!$real_id) {
                $found_post = get_posts([
                    'title' => $item->get_name(),
                    'post_type' => ['room', 'tour', 'event', 'cooking_class', 'diving', 'wellness', 'trekking'],
                    'posts_per_page' => 1
                ]);
                if (!empty($found_post)) $real_id = $found_post[0]->ID;
            }
            
            if (!$real_id) continue;

            $has_bookings = true;

            $end      = $item->get_meta('_civiti_end_date');
            $adults   = (int) $item->get_meta('_civiti_adults');
            $children = (int) $item->get_meta('_civiti_children');
            $guests   = $adults + $children;

            // MAGIA: Recuperiamo autore, struttura, tipo e prezzo (i dati che cerca la Dashboard!)
            $author_id    = get_post_field('post_author', $real_id);
            $structure_id = get_post_meta($real_id, 'structure_id', true);
            $product_type = get_post_type($real_id);
            $price        = $item->get_total(); 

            // 2. CREIAMO LA PRENOTAZIONE PRINCIPALE
            $booking_id = wp_insert_post([
                'post_type'   => 'booking',
                'post_title'  => 'Prenotazione ' . get_the_title($real_id) . ' - Ordine #' . $order_id,
                'post_status' => 'publish',
                'post_author' => $author_id 
            ]);

            if ($booking_id && !is_wp_error($booking_id)) {
                update_post_meta($booking_id, 'product_id', $real_id);
                update_post_meta($booking_id, 'structure_id', $structure_id); // LA DASHBOARD CERCA QUESTO
                update_post_meta($booking_id, 'product_type', $product_type); // LA DASHBOARD USA QUESTO PER I COLORI
                update_post_meta($booking_id, 'price', $price);               // LA DASHBOARD USA QUESTO PER IL POPUP
                update_post_meta($booking_id, 'start_date', $start);
                update_post_meta($booking_id, 'end_date', $end);
                update_post_meta($booking_id, 'adults', $adults);
                update_post_meta($booking_id, 'children', $children);
                update_post_meta($booking_id, 'wc_order_id', $order_id);

                // --- SINCRONIZZAZIONE SQL PRODOTTO PRINCIPALE ---
                AvailabilityManager::sync_dates(
                    (int) $real_id,
                    (int) $structure_id,
                    $start,
                    $end,
                    $guests,
                    ($product_type === 'room'),
                    'increase'
                );
            }

            // 3. CREIAMO LE PRENOTAZIONI SEPARATE PER GLI EXTRA
            $extras_raw = $item->get_meta('_civiti_extras_raw');
            if ($extras_raw) {
                $extras = json_decode($extras_raw, true);
                if (is_array($extras)) {
                    foreach ($extras as $ext) {
                        $ext_id = $ext['id'];
                        $ext_date = !empty($ext['date']) ? $ext['date'] : $start;
                        
                        $ext_author    = get_post_field('post_author', $ext_id);
                        $ext_struct_id = get_post_meta($ext_id, 'structure_id', true);
                        $ext_type      = get_post_type($ext_id);
                        
                        $ext_price = ((float) $ext['price']) * $guests;

                        $ext_booking_id = wp_insert_post([
                            'post_type'   => 'booking',
                            'post_title'  => 'Extra ' . get_the_title($ext_id) . ' - Ordine #' . $order_id,
                            'post_status' => 'publish',
                            'post_author' => $ext_author
                        ]);
                        
                        if ($ext_booking_id && !is_wp_error($ext_booking_id)) {
                            update_post_meta($ext_booking_id, 'product_id', $ext_id);
                            update_post_meta($ext_booking_id, 'structure_id', $ext_struct_id); 
                            update_post_meta($ext_booking_id, 'product_type', $ext_type);    
                            update_post_meta($ext_booking_id, 'price', $ext_price); 
                            update_post_meta($ext_booking_id, 'start_date', $ext_date);
                            update_post_meta($ext_booking_id, 'end_date', $ext_date);
                            update_post_meta($ext_booking_id, 'adults', $adults);
                            update_post_meta($ext_booking_id, 'children', $children);
                            update_post_meta($ext_booking_id, 'wc_order_id', $order_id);

                            // --- SINCRONIZZAZIONE SQL EXTRA ---
                            AvailabilityManager::sync_dates(
                                (int) $ext_id,
                                (int) $ext_struct_id,
                                $ext_date,
                                $ext_date, // L'extra generalmente si consuma nel singolo giorno scelto
                                $guests,
                                ($ext_type === 'room'), 
                                'increase'
                            );
                        }
                    }
                }
            }
        }

        // Mettiamo il "timbro" per confermare che le prenotazioni di questo ordine sono state create
        if ($has_bookings) {
            $order->update_meta_data('_civiti_bookings_generated', 'yes');
            $order->save();
        }
    }

    public function delete_bookings($order_id) {
        $bookings = get_posts([
            'post_type'      => 'booking',
            'posts_per_page' => -1,
            'meta_query'     => [
                [
                    'key'     => 'wc_order_id',
                    'value'   => $order_id,
                    'compare' => '='
                ]
            ]
        ]);

        foreach ($bookings as $booking) {
            // 1. Recuperiamo i dati prima di distruggere il post
            $product_id   = get_post_meta($booking->ID, 'product_id', true);
            $structure_id = get_post_meta($booking->ID, 'structure_id', true);
            $start        = get_post_meta($booking->ID, 'start_date', true);
            $end          = get_post_meta($booking->ID, 'end_date', true);
            $type         = get_post_meta($booking->ID, 'product_type', true);
            
            $adults       = (int) get_post_meta($booking->ID, 'adults', true);
            $children     = (int) get_post_meta($booking->ID, 'children', true);
            $guests       = $adults + $children;

            $is_nightly   = ($type === 'room');

            // 2. LIBERIAMO LE DATE IN SQL
            if ($product_id && $start && $end) {
                AvailabilityManager::sync_dates(
                    (int) $product_id, 
                    (int) $structure_id, 
                    $start, 
                    $end, 
                    $guests, 
                    $is_nightly, 
                    'decrease'
                );
            }

            // 3. Cestiniamo la prenotazione
            wp_trash_post($booking->ID);
        }
    }
}