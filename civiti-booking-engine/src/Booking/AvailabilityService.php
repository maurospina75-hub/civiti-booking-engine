<?php
namespace Civiti\BookingEngine\Booking;

use Civiti\BookingEngine\Utils\DateHelper;

/**
 * Servizio per il controllo della disponibilità.
 * Interroga le tabelle custom civiti_availability e rispetta le regole di Calendario.
 */
class AvailabilityService {

    public static function is_available(int $product_id, string $start_date, string $end_date, int $requested_qty = 1): bool {
        global $wpdb;
        $table = $wpdb->prefix . 'civiti_availability';
        $product_type = get_post_type($product_id);
        $is_nightly = ($product_type === 'room');

        // Genera i giorni esatti da controllare
        $dates_to_check = DateHelper::get_dates_in_range($start_date, $end_date, $is_nightly);
        
        if (empty($dates_to_check)) return false;

        // --- 1. PREPARAZIONE REGOLE CALENDARIO ---
        $avail_type = get_post_meta($product_id, 'availability_type', true) ?: 'fixed';
        $custom_dates = array_filter(array_map('trim', explode(',', get_post_meta($product_id, 'custom_dates', true) ?: '')));
        
        $rules_raw = get_post_meta($product_id, 'civiti_price_rules', true);
        $rules = is_string($rules_raw) ? json_decode(stripslashes($rules_raw), true) : $rules_raw;
        if (!is_array($rules)) $rules = [];

        $max_capacity = (int) get_post_meta($product_id, 'max_guests', true) ?: 1;

        // --- 2. CICLO DI VERIFICA GLOBALE PER OGNI GIORNO ---
        foreach ($dates_to_check as $current_date) {
            
            // A. Check Whitelist/Blacklist
            if ($avail_type === 'fixed' && !in_array($current_date, $custom_dates)) return false; // Chiuso e non in whitelist
            if ($avail_type === 'always' && in_array($current_date, $custom_dates)) return false; // Aperto ma esplicitamente bloccato
            
            // B. Check Chiusure Manuali da App
            foreach ($rules as $rule) {
                if (isset($rule['status']) && $rule['status'] === 'closed') {
                    if ($current_date >= $rule['start'] && $current_date <= $rule['end']) {
                        return false;
                    }
                }
            }

            // C. Check Capienza Fisica nel Database
            $booked = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT booked FROM {$table} WHERE product_id = %d AND date = %s",
                $product_id, $current_date
            ));

            if (($booked + $requested_qty) > $max_capacity) {
                return false;
            }
        }
        
        return true;
    }

    public static function get_available_slots(int $product_id, string $date): array {
        $transient_key = 'civiti_slots_' . $product_id . '_' . $date;
        $cached = get_transient($transient_key);
        
        if ($cached !== false) return $cached;

        global $wpdb;
        // ... (tua query esistente) ...
        $slots = $wpdb->get_results(...); 

        $result = array_filter($slots, ...);
        
        // Salviamo in cache per 10 minuti
        set_transient($transient_key, $result, 10 * MINUTE_IN_SECONDS);
        
        return $result;
    }
}