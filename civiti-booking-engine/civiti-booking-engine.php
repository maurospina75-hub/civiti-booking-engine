<?php
/**
 * Plugin Name: CiViTu Booking
 * Description: Versione ottimizzata e centralizzata del Booking engine per civitu.it.
 * Version: 3.1.2
 * Author: Mauro Spina X CiViTu
 * Requires PHP: 8.0
 * Requires at least: 6.0
 * Text Domain: civitu-booking
 */

namespace Civiti\BookingEngine;

if (!defined('ABSPATH')) { exit; }

final class CivituBooking {
    private static ?CivituBooking $instance = null;

    public static function instance(): CivituBooking {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        $this->define_constants();
        $this->load_dependencies();
        $this->init_hooks();
    }

    private function define_constants(): void {
        define('CIVITI_BE_VERSION', '3.1.2');
        define('CIVITI_BE_PATH', plugin_dir_path(__FILE__));
        define('CIVITI_BE_URL', plugin_dir_url(__FILE__));
    }

    private function load_dependencies(): void {
        if (file_exists(CIVITI_BE_PATH . 'src/Autoloader.php')) {
            require_once CIVITI_BE_PATH . 'src/Autoloader.php';
            Autoloader::register();
        }
    }

    private function init_hooks(): void {
        // Qui mettiamo solo gli hook runtime. Gli hook di attivazione vanno fuori dalla classe.
        add_action('plugins_loaded', [$this, 'on_plugins_loaded']);
    }

    public function on_plugins_loaded(): void {
        if (!class_exists('WooCommerce')) {
            add_action('admin_notices', function() {
                echo '<div class="notice notice-error is-dismissible"><p><strong>CiViTu Booking:</strong> WooCommerce richiesto.</p></div>';
            });
            return;
        }
        
        if (did_action('woocommerce_loaded')) {
            $this->boot();
        } else {
            add_action('woocommerce_loaded', [$this, 'boot']);
        }
    }

    private function boot(): void {
        if (class_exists('Civiti\BookingEngine\Plugin')) {
            (new Plugin())->init();
        }
    }
}

// --- HOOK DI CICLO DI VITA (Fuori dalla classe) ---

register_activation_hook(__FILE__, function () {
    // Installazione tabelle DB
    if (class_exists('Civiti\BookingEngine\Database\Tables')) {
        (new \Civiti\BookingEngine\Database\Tables())->install();
    }
    // Pianificazione Cron
    \Civiti\BookingEngine\Utils\CronManager::schedule();
});

register_deactivation_hook(__FILE__, function () {
    // Rimuove la pianificazione del Cron
    \Civiti\BookingEngine\Utils\CronManager::unschedule();
});

// --- AVVIO DEL PLUGIN ---
CivituBooking::instance();