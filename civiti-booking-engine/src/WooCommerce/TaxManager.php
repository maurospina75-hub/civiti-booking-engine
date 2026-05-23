<?php
namespace Civiti\BookingEngine\WooCommerce;

class TaxManager {

    public function hooks(): void {
        // Si aggancia al calcolo dei totali di WooCommerce
        add_action('woocommerce_cart_calculate_fees', [$this, 'add_city_tax_fee'], 20, 1);
    }

    public function add_city_tax_fee($cart): void {
        if (is_admin() && !defined('DOING_AJAX')) return;

        $total_tax = 0.0;
        $daily_tax_rate = 2.00; // Imposta qui il costo della tassa per persona/notte

        foreach ($cart->get_cart() as $item) {
            if (isset($item['_civiti_booking'])) {
                $b = $item['_civiti_booking'];
                
                // Calcolo: (Adulti) * (Notti) * (Tassa)
                $nights = \Civiti\BookingEngine\Utils\DateHelper::get_nights($b['start_date'], $b['end_date']);
                $guests = (int) $b['adults'];
                
                // Aggiungiamo la tassa solo se è una prenotazione di tipo "room"
                if ($b['product_type'] === 'room') {
                    $total_tax += ($guests * $nights * $daily_tax_rate);
                }
            }
        }

        if ($total_tax > 0) {
            $cart->add_fee('Tassa di soggiorno', $total_tax, true);
        }
    }
}