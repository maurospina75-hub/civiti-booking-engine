<?php
namespace Civiti\BookingEngine\Booking;

use Civiti\BookingEngine\Utils\DateHelper;

/**
 * Calcolatore Prezzi Avanzato
 * Gestisce regole dinamiche, calcolo per ospite/notte e dettagli preventivo.
 */
class PriceCalculator {

    public static function get_quote(int $product_id, string $start_date, string $end_date, int $guests, array $extras = []): array {
        $base_price = (float) get_post_meta($product_id, 'base_price', true) ?: 0.0;
        $product_type = get_post_type($product_id);
        $is_nightly = ($product_type === 'room');
        
        $rules_raw = get_post_meta($product_id, 'civiti_price_rules', true);
        $rules = self::parse_rules($rules_raw);

        $subtotal = 0.0;

        // Recuperiamo l'array dei giorni esatti da calcolare tramite DateHelper
        $dates_to_calculate = DateHelper::get_dates_in_range($start_date, $end_date, $is_nightly);

        if (empty($dates_to_calculate)) {
            return ['total' => 0.0, 'error' => 'Date non valide'];
        }

        // Calcoliamo il prezzo scorrendo semplicemente l'array
        foreach ($dates_to_calculate as $current_date) {
            $subtotal += self::get_daily_price($current_date, $rules, $base_price);
        }

        if (!$is_nightly) $subtotal *= $guests;

        $extra_total = 0.0;
        foreach ($extras as $ext) {
            if (isset($ext['price'])) {
                $extra_total += ((float) $ext['price']) * $guests;
            }
        }

        $total = $subtotal + $extra_total;

        return [
            'base'     => round($subtotal, 2),
            'extras'   => round($extra_total, 2),
            'total'    => round($total, 2),
            'currency' => function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : 'EUR'
        ];
    }

    private static function get_daily_price(string $date, array $rules, float $fallback): float {
        foreach ($rules as $rule) {
            if (!empty($rule['start']) && !empty($rule['end']) && isset($rule['price'])) {
                if ($date >= $rule['start'] && $date <= $rule['end']) {
                    return (float) $rule['price'];
                }
            }
        }
        return $fallback;
    }

    private static function parse_rules($raw): array {
        if (empty($raw)) return [];
        if (is_string($raw)) {
            $decoded = json_decode(stripslashes($raw), true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                $decoded = json_decode($raw, true);
            }
            return is_array($decoded) ? $decoded : [];
        }
        return is_array($raw) ? $raw : [];
    }
}