<?php
namespace Civiti\BookingEngine\WooCommerce;

use Civiti\BookingEngine\Booking\BookingService;
use Civiti\BookingEngine\Utils\Logger;
use Civiti\BookingEngine\Utils\DateHelper;

class CheckoutConnector {
    const PRODUCT_SKU = 'civiti_booking_token';

    public function hooks(): void {
        add_action('woocommerce_before_calculate_totals', [$this, 'apply_custom_booking_price'], 20, 1);
        add_action('woocommerce_checkout_create_order_line_item', [$this, 'save_booking_meta_to_order'], 10, 4);
        
        // Hook fondamentale per mantenere i dati persistenti durante il ricaricamento del carrello
        add_filter('woocommerce_get_cart_item_from_session', [$this, 'load_booking_data_from_session'], 20, 3);
        
        add_action('woocommerce_payment_complete', [$this, 'on_payment_complete']);
        add_filter('woocommerce_product_is_visible', [$this, 'hide_booking_product_from_catalog'], 10, 2);
    }

    /**
     * Inietta i dati persistenti nel carrello ogni volta che viene caricata la sessione.
     */
    public function load_booking_data_from_session($cart_item, $values, $key) {
        if (isset($values['_civiti_booking'])) {
            $cart_item['_civiti_booking'] = $values['_civiti_booking'];
            // Forza il nome del prodotto reale qui per risolvere il problema "Prenotazione CiViTu"
            $cart_item['data']->set_name($values['_civiti_booking']['title']);
        }
        return $cart_item;
    }

    public function apply_custom_booking_price($cart): void {
        if (is_admin() && !defined('DOING_AJAX')) return;

        foreach ($cart->get_cart() as $cart_item) {
            if (isset($cart_item['_civiti_booking'])) {
                $price = floatval($cart_item['_civiti_booking']['price']);
                $cart_item['data']->set_price($price);
            }
        }
    }

    public function save_booking_meta_to_order($item, $cart_item_key, $values, $order): void {
        if (!empty($values['_civiti_booking'])) {
            $booking_data = $values['_civiti_booking'];
            $item->add_meta_data('_civiti_booking_payload', $booking_data['payload'], true);
            $item->add_meta_data('_civiti_booking_price', $booking_data['price'], true);
            $item->set_name($booking_data['title']); // Forza il nome reale nell'ordine finale
        }
    }

    public function on_payment_complete(int $order_id): void {
        $order = wc_get_order($order_id);
        if (!$order || $order->get_meta('_civiti_booking_processed')) return;

        $booking_service = new BookingService();

        foreach ($order->get_items() as $item) {
            $payload = $item->get_meta('_civiti_booking_payload');
            if (empty($payload)) continue;

            $booking_id = $booking_service->create_booking_post(array_merge($payload, [
                'wc_order_id' => $order_id,
                'price'       => $item->get_meta('_civiti_booking_price')
            ]));

            if ($booking_id) {
                // LOGGING PROFESSIONALE
                Logger::info('Nuova prenotazione da WooCommerce', [
                    'order_id'   => $order_id,
                    'booking_id' => $booking_id,
                    'product'    => $item->get_name()
                ]);

                // WEBHOOK NOTIFICATION
                do_action('civiti_booking_created', $booking_id, [
                    'order_id'     => $order_id,
                    'product_name' => $item->get_name(),
                    'start_date'   => $payload['start_date'] ?? '',
                    'guests'       => ($payload['adults'] ?? 0) + ($payload['children'] ?? 0)
                ]);
            }
        }

        $order->update_meta_data('_civiti_booking_processed', '1');
        $order->save();
    }

    public function hide_booking_product_from_catalog($visible, $product_id) {
        $product = wc_get_product($product_id);
        return ($product && $product->get_sku() === self::PRODUCT_SKU) ? false : $visible;
    }
}