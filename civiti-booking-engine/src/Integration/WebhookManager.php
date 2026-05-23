<?php
namespace Civiti\BookingEngine\Integration;

use Civiti\BookingEngine\Utils\Logger;

/**
 * Gestisce l'invio asincrono di dati verso sistemi esterni (PWA, CRM, Zapier).
 */
class WebhookManager {

    public function hooks(): void {
        // Creiamo degli "Action Hook" personalizzati a cui il plugin reagirà
        add_action('civiti_booking_created', [$this, 'trigger_booking_created'], 10, 2);
        add_action('civiti_booking_status_changed', [$this, 'trigger_status_changed'], 10, 3);
    }

    public function trigger_booking_created(int $booking_id, array $booking_data): void {
        $this->send_webhook('booking.created', $booking_data);
    }

    public function trigger_status_changed(int $booking_id, string $old_status, string $new_status): void {
        $this->send_webhook('booking.updated', [
            'booking_id' => $booking_id,
            'old_status' => $old_status,
            'new_status' => $new_status
        ]);
    }

    /**
     * Core function per spedire il JSON all'endpoint esterno.
     */
    private function send_webhook(string $event, array $payload): void {
        // Recupera l'URL da un'opzione di WP (potrai creare un campo nelle impostazioni admin in futuro)
        $webhook_url = get_option('civiti_webhook_url'); 
        
        if (empty($webhook_url)) return;

        $body = wp_json_encode([
            'event'     => $event,
            'timestamp' => current_time('mysql'),
            'data'      => $payload
        ]);

        // Esegue una richiesta HTTP asincrona non bloccante
        $response = wp_remote_post($webhook_url, [
            'headers'   => ['Content-Type' => 'application/json'],
            'body'      => $body,
            'timeout'   => 5, // Massimo 5 secondi, per non bloccare mai la navigazione dell'utente
            'blocking'  => true 
        ]);

        // Usiamo il nostro Logger per monitorare la salute dei webhooks!
        if (is_wp_error($response)) {
            Logger::error("Webhook fallito: Errore di rete", [
                'event' => $event,
                'error' => $response->get_error_message()
            ]);
        } else {
            $code = wp_remote_retrieve_response_code($response);
            if ($code >= 400) {
                Logger::warning("Webhook ha restituito un codice di errore", [
                    'event' => $event,
                    'http_code' => $code,
                    'response' => wp_remote_retrieve_body($response)
                ]);
            } else {
                Logger::info("Webhook inviato con successo", ['event' => $event, 'http_code' => $code]);
            }
        }
    }
}