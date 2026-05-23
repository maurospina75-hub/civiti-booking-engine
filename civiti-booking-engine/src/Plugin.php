<?php
namespace Civiti\BookingEngine;

// Importazioni delle classi Admin
use Civiti\BookingEngine\Admin\Menu;
use Civiti\BookingEngine\Admin\RoleManager;
use Civiti\BookingEngine\Admin\ManagerBackendAccess;

// Importazioni delle classi API
use Civiti\BookingEngine\Api\Routes;
use Civiti\BookingEngine\Api\RestEndpoints;

// Database
use Civiti\BookingEngine\Database\Tables;

// Importazioni delle classi CPT e Metabox
use Civiti\BookingEngine\CPT\Register as CPTRegister;
use Civiti\BookingEngine\CPT\Metabox;
use Civiti\BookingEngine\CPT\MetaboxAvailability;
use Civiti\BookingEngine\CPT\MetaboxSlots;
use Civiti\BookingEngine\CPT\MetaboxSeasons;
use Civiti\BookingEngine\CPT\StructureMetabox;
use Civiti\BookingEngine\CPT\BookingMetabox;
use Civiti\BookingEngine\CPT\PriceRulesMetabox;

// Importazioni delle classi Frontend
use Civiti\BookingEngine\Frontend\Assets;
use Civiti\BookingEngine\Frontend\Shortcodes;
use Civiti\BookingEngine\Frontend\SingleBookingWidget;
use Civiti\BookingEngine\Frontend\AddToCartHandler;
use Civiti\BookingEngine\Frontend\RoomSearchWidget;
use Civiti\BookingEngine\Frontend\ManagerDashboard;
use Civiti\BookingEngine\Frontend\BookingResults;
use Civiti\BookingEngine\Frontend\BookingWidget;
use Civiti\BookingEngine\Frontend\AutoFillDates;
use Civiti\BookingEngine\Frontend\StructureProfile;
use Civiti\BookingEngine\Frontend\StructuresList;
use Civiti\BookingEngine\Frontend\StructureProductsGrid;
use Civiti\BookingEngine\Frontend\EmailVoucher;
use Civiti\BookingEngine\Frontend\VoucherPDF;
use Civiti\BookingEngine\Frontend\BookingSync;

// Importazioni Integrazioni
use Civiti\BookingEngine\WooCommerce\CheckoutConnector;
use Civiti\BookingEngine\Integration\WCFMIntegration;

// Inizializzare il WebhookManager per gestire le integrazioni esterne
use Civiti\BookingEngine\Integration\WebhookManager;

// Utils crononologia
use Civiti\BookingEngine\Utils\CronManager;

/**
 * Classe Orchestratore del Plugin.
 * Gestisce l'istanziazione e l'aggancio di tutti i moduli del sistema.
 */
class Plugin {
    
    /**
     * Inizializza tutti i componenti del plugin.
     * I gruppi sono divisi logicamente per facilitare la manutenzione.
     */
    public function init(): void {
        $this->init_core();
        $this->init_admin();
        $this->init_frontend();
        $this->init_api_and_integrations();
    }

    /**
     * Componenti Core e CPT.
     */
    private function init_core(): void {
        // --- Avvio controllo Database ---
        (new Tables())->hooks(); 
        (new CronManager()); // <--- Istanziamo il manager per attivare gli add_action
    
        (new CPTRegister())->register();
        (new Assets())->hooks();
        (new Shortcodes())->hooks();
        (new CheckoutConnector())->hooks();
        
        // Metabox Core
        (new Metabox())->hooks();
        (new MetaboxAvailability())->hooks();
        (new MetaboxSlots())->hooks();
        (new MetaboxSeasons())->hooks();
    }

    /**
     * Area Amministrativa e Gestione Metabox CPT.
     */
    private function init_admin(): void {
        (new Menu())->hooks();
        (new RoleManager())->hooks();
        (new ManagerBackendAccess())->hooks();
        
        // Metabox Specifici
        (new StructureMetabox())->hooks();
        (new BookingMetabox())->hooks();
        (new PriceRulesMetabox())->hooks();
    }

    /**
     * Componenti Frontend e Widget.
     */
    private function init_frontend(): void {
        (new SingleBookingWidget())->hooks();
        (new AddToCartHandler())->hooks();
        (new RoomSearchWidget())->hooks();
        (new BookingResults())->hooks();
        (new BookingWidget())->hooks();
        (new AutoFillDates())->hooks();
        (new StructureProfile())->hooks();
        (new StructuresList())->hooks();
        (new StructureProductsGrid())->hooks();
        (new ManagerDashboard())->hooks();
    }

    /**
     * API REST e Integrazioni esterne (WCFM).
     */
    private function init_api_and_integrations(): void {
        (new Routes())->hooks();
        (new RestEndpoints())->hooks();
        (new EmailVoucher())->hooks();
        (new VoucherPDF())->hooks();
        (new BookingSync())->hooks();
        (new WCFMIntegration())->hooks();
        (new WebhookManager())->hooks();
    }
}