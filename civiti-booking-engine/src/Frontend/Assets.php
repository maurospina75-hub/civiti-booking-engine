<?php
namespace Civiti\BookingEngine\Frontend;

class Assets {
    public function hooks(): void {
        add_action('wp_enqueue_scripts', [$this, 'register_assets']);
    }

    /**
     * Registra gli asset, ma non li carica in tutte le pagine.
     * Verranno richiamati dalla classe Shortcodes quando necessario.
     */
    public function register_assets(): void {
        // Registrazione Stile
        wp_register_style(
            'civiti-booking-style', 
            CIVITI_BE_URL . 'public/booking-widget.css', 
            [], 
            CIVITI_BE_VERSION
        );

        // Registrazione Script (dipende da wp-api-request o jquery, a seconda di cosa usi in JS)
        wp_register_script(
            'civiti-booking-script', 
            CIVITI_BE_URL . 'public/booking-widget.js', 
            [], // Sostituisci con ['jquery'] se usi jQuery, o lascialo vuoto se è Vanilla JS
            CIVITI_BE_VERSION, 
            true // Carica nel footer (Ottimo per le performance!)
        );

        // Localizzazione delle variabili per il JS
        wp_localize_script('civiti-booking-script', 'CIVITI_BE', [
            'api_url' => esc_url_raw(rest_url('civiti/v1/')),
            'nonce'   => wp_create_nonce('wp_rest'), // Necessario solo per utenti loggati su endpoint protetti
            'i18n'    => [
                'error_generic' => __('Si è verificato un errore di connessione.', 'civiti-booking'),
                'loading'       => __('Ricerca in corso...', 'civiti-booking'),
            ]
        ]);
    }
}