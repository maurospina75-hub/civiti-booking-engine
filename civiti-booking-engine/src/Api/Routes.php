<?php
namespace Civiti\BookingEngine\Api;

use WP_REST_Server;
use WP_REST_Request;
use WP_Error;
use Civiti\BookingEngine\Booking\SearchService;
use Civiti\BookingEngine\WooCommerce\CheckoutConnector;

class Routes {
    public function hooks(): void {
        add_action('rest_api_init', [$this, 'register_routes']);
    }

    public function register_routes(): void {
        $namespace = 'civiti/v1';

        // Endpoint di Ricerca
        register_rest_route($namespace, '/search', [
            'methods'  => WP_REST_Server::READABLE, // GET
            'callback' => [$this, 'search'],
            'permission_callback' => '__return_true', // Pubblico
        ]);

        // Endpoint di Creazione Ordine (Aggiunta al Carrello / Checkout)
        register_rest_route($namespace, '/create-order', [
            'methods'  => WP_REST_Server::CREATABLE, // POST
            'callback' => [$this, 'create_order'],
            // Se accetti prenotazioni da utenti NON registrati, lascia __return_true.
            // Se vuoi limitarlo ai loggati, cambia in: function() { return is_user_logged_in(); }
            'permission_callback' => '__return_true', 
        ]);
    }

    public function search(WP_REST_Request $req) {
        $args = [
            'structure_id' => $req->get_param('structure_id') ? (int) $req->get_param('structure_id') : 0,
            'product_type' => sanitize_text_field((string) $req->get_param('product_type')),
            'start_date'   => sanitize_text_field((string) $req->get_param('start_date')),
            'end_date'     => sanitize_text_field((string) $req->get_param('end_date')),
            'adults'       => $req->get_param('adults') ? (int) $req->get_param('adults') : 1,
            'children'     => $req->get_param('children') ? (int) $req->get_param('children') : 0,
        ];

        $service = new SearchService();
        $results = $service->search($args);

        return rest_ensure_response([
            'success' => true,
            'results' => $results
        ]);
    }

   public function create_order(WP_REST_Request $req) {
        $data = [
            'product_id'   => $req->get_param('product_id') ? (int) $req->get_param('product_id') : 0,
            'product_type' => sanitize_text_field((string) $req->get_param('product_type')),
            'structure_id' => $req->get_param('structure_id') ? (int) $req->get_param('structure_id') : 0,
            'start_date'   => sanitize_text_field((string) $req->get_param('start_date')),
            'end_date'     => sanitize_text_field((string) $req->get_param('end_date')),
            'adults'       => $req->get_param('adults') ? (int) $req->get_param('adults') : 1,
            'children'     => $req->get_param('children') ? (int) $req->get_param('children') : 0,
            'qty'          => $req->get_param('qty') ? (int) $req->get_param('qty') : 1,
            // NUOVO: Raccogliamo gli upsell scelti dall'utente
            'upsells'      => $req->get_param('upsells') ? (array) $req->get_param('upsells') : [], 
        ];

        // ... (il resto rimane uguale) ...

        // Validazione base prima di passare al Connector
        if (empty($data['product_id']) || empty($data['start_date'])) {
            return new WP_Error('missing_params', 'Parametri obbligatori mancanti (product_id o start_date).', ['status' => 400]);
        }

        $connector = new CheckoutConnector();
        $out = $connector->prepare_checkout($data);

        if ($out['success']) {
            return rest_ensure_response([
                'success'      => true, 
                'checkout_url' => $out['checkout_url']
            ]);
        }

        return new WP_Error('civiti_order_error', $out['message'] ?? 'Errore durante la creazione dell\'ordine.', ['status' => 400]);
    }
}