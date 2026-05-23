<?php
namespace Civiti\BookingEngine\Utils;

class CronManager {

    private const HOOK_NAME = 'civiti_daily_maintenance';

    public function __construct() {
        // Aggancia la funzione di cleanup all'hook personalizzato
        add_action(self::HOOK_NAME, [$this, 'execute_maintenance']);
    }

    /**
     * Registra l'evento pianificato (da chiamare nell'activation hook)
     */
    public static function schedule(): void {
        if (!wp_next_scheduled(self::HOOK_NAME)) {
            wp_schedule_event(time(), 'daily', self::HOOK_NAME);
        }
    }

    /**
     * Rimuove l'evento (da chiamare nel deactivation hook)
     */
    public static function unschedule(): void {
        $timestamp = wp_next_scheduled(self::HOOK_NAME);
        if ($timestamp) {
            wp_unschedule_event($timestamp, self::HOOK_NAME);
        }
    }

    /**
     * Callback eseguita dal cron
     */
    public function execute_maintenance(): void {
        Logger::purge_old_logs(30);
    }
}