<?php
namespace Civiti\BookingEngine\Utils;

/**
 * Sistema di Logging Centralizzato.
 * Scrive gli eventi di sistema nella tabella civiti_logs per debug e tracciamento.
 */
class Logger {

    /**
     * Metodo core per la scrittura nel database.
     */
    private static function log(string $level, string $message, array $context = []): void {
        global $wpdb;
        $table = $wpdb->prefix . 'civiti_logs';

        // wp_json_encode è più sicuro di json_encode in ambiente WordPress
        $context_json = !empty($context) ? wp_json_encode($context) : null;

        $wpdb->insert(
            $table,
            [
                'level'      => strtoupper($level),
                'message'    => wp_strip_all_tags($message), // Evita iniezioni XSS nei log
                'context'    => $context_json,
                'created_at' => current_time('mysql')
            ],
            ['%s', '%s', '%s', '%s']
        );
    }

    public static function info(string $message, array $context = []): void {
        self::log('INFO', $message, $context);
    }

    public static function warning(string $message, array $context = []): void {
        self::log('WARNING', $message, $context);
    }

    public static function error(string $message, array $context = []): void {
        self::log('ERROR', $message, $context);
    }

    /**
     * I log di Debug vengono scritti solo se WP_DEBUG è attivo nel wp-config.php.
     * Ottimo per non intasare il database in produzione.
     */
    public static function debug(string $message, array $context = []): void {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            self::log('DEBUG', $message, $context);
        }
    }

    //Cleanup automatico dei log più vecchi di 30 giorni (puoi personalizzare questo valore)
    public static function purge_old_logs(int $days = 30): void {
        global $wpdb;
        $table = $wpdb->prefix . 'civiti_logs';
        $wpdb->query($wpdb->prepare(
            "DELETE FROM $table WHERE created_at < DATE_SUB(NOW(), INTERVAL %d DAY)", 
            $days
        ));
    }
}