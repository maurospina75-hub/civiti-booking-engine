<?php
namespace Civiti\BookingEngine\Booking;

class BookingService {
    
    public function create_booking_post(array $data): int {
        // 1. Evitiamo Notice PHP se per qualche motivo mancano i dati nel titolo
        $product_type = $data['product_type'] ?? 'Sconosciuto';
        $order_id     = $data['wc_order_id'] ?? 0;

        $title = sprintf('Prenotazione %s #%s', strtoupper((string) $product_type), (string) $order_id);
        
        // 2. Creazione del post
        // (Nota: potresti voler mappare il 'post_status' in base allo stato dell'ordine WooCommerce, 
        // per ora lo lascio 'publish' come da tua logica).
        $booking_id = wp_insert_post([
            'post_type'   => 'booking',
            'post_status' => 'publish', 
            'post_title'  => $title,
        ]);

        // 3. Gestione corretta dell'errore (Prevenzione Fatal Error in PHP 8)
        if (!$booking_id || is_wp_error($booking_id)) {
            return 0; 
        }

        // 4. Mappatura e salvataggio metadati (Last Line of Defense)
        $allowed_keys = [
            'wc_order_id', 'product_id', 'structure_id', 'product_type',
            'start_date', 'end_date', 'slot_date', 'slot_time', 
            'adults', 'children', 'qty', 'price'
        ];

        foreach ($allowed_keys as $key) {
            if (isset($data[$key])) {
                // SUGGERIMENTO: Se decidi di usare i prefissi, scommenta la riga sotto
                // e ricordati di aggiornare Metabox.php e SearchService.php!
                // $meta_key = '_civiti_' . $key; 
                $meta_key = $key;

                // Sanitizzazione al volo prima del salvataggio nel DB
                $value = is_numeric($data[$key]) ? (float) $data[$key] : sanitize_text_field((string) $data[$key]);
                
                update_post_meta($booking_id, $meta_key, $value);
            }
        }

        return (int) $booking_id;
    }
}