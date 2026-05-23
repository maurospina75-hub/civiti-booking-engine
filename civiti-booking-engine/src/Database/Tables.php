<?php
namespace Civiti\BookingEngine\Database;

/**
 * Gestore del Database e Versioning degli Schemi.
 */
class Tables {
    
    // Cambia questa costante ogni volta che modifichi la struttura di una tabella (es. '1.1.0' -> '1.2.0')
    public const DB_VERSION = '1.1.0'; 
    public const OPTION_NAME = 'civiti_db_version';

    public function hooks(): void {
        // Controlla gli aggiornamenti del DB in modo silenzioso quando si entra nel backend
        add_action('admin_init', [$this, 'check_updates']);
    }

    /**
     * Confronta la versione installata con quella del codice.
     */
    public function check_updates(): void {
        $installed_version = get_option(self::OPTION_NAME, '0.0.0');
        
        if (version_compare($installed_version, self::DB_VERSION, '<')) {
            $this->install();
        }
    }

    /**
     * Esegue la creazione o l'aggiornamento (ALTER) delle tabelle tramite dbDelta.
     */
    public function install(): void {
        global $wpdb;
        
        // Importa la libreria di upgrade di WP (necessaria per dbDelta)
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset_collate = $wpdb->get_charset_collate();

        // 1. Tabella Disponibilità Giornaliera (Camere/Esperienze senza orario)
        $table_avail = $wpdb->prefix . 'civiti_availability';
        $sql_avail = "CREATE TABLE $table_avail (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            product_id bigint(20) NOT NULL,
            date date NOT NULL,
            booked int(11) NOT NULL DEFAULT 0,
            PRIMARY KEY  (id),
            UNIQUE KEY unique_date_product (product_id, date)
        ) $charset_collate;";
        dbDelta($sql_avail);

        // 2. Tabella Slot Orari (Esperienze con orari specifici)
        $table_slots = $wpdb->prefix . 'civiti_slots';
        $sql_slots = "CREATE TABLE $table_slots (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            product_id bigint(20) NOT NULL,
            date date NOT NULL,
            slot_time time NOT NULL,
            total int(11) NOT NULL DEFAULT 0,
            booked int(11) NOT NULL DEFAULT 0,
            PRIMARY KEY  (id),
            UNIQUE KEY unique_slot (product_id, date, slot_time)
        ) $charset_collate;";
        dbDelta($sql_slots);

        // 3. Tabella Log Centralizzati (Preparazione per il Punto 4 della roadmap)
        $table_logs = $wpdb->prefix . 'civiti_logs';
        $sql_logs = "CREATE TABLE $table_logs (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            created_at datetime DEFAULT CURRENT_TIMESTAMP NOT NULL,
            level varchar(50) NOT NULL,
            message text NOT NULL,
            context longtext,
            PRIMARY KEY  (id)
        ) $charset_collate;";
        dbDelta($sql_logs);

        // Aggiorna la versione nel database di WordPress per non ripetere il processo al prossimo caricamento
        update_option(self::OPTION_NAME, self::DB_VERSION);
    }
}