<?php
namespace Civiti\BookingEngine\CPT;

class Register {
    public function register(): void {
        add_action('init', [$this, 'post_types']);
    }

    public function post_types(): void {
        // Strutture (Ora visibili anche sul frontend!)
        register_post_type('structure', [
            'labels' => [
                'name'          => 'Strutture',
                'singular_name' => 'Struttura',
                'add_new'       => 'Aggiungi nuova',
                'add_new_item'  => 'Aggiungi nuova Struttura',
                'edit_item'     => 'Modifica Struttura',
                'new_item'      => 'Nuova Struttura',
                'view_item'     => 'Vedi Struttura',
                'search_items'  => 'Cerca Strutture',
                'not_found'     => 'Nessuna Struttura trovata',
            ],
            'public'             => true,
            'show_ui'            => true,
            'show_in_menu'       => true,
            'show_in_admin_bar'  => true,
            'show_in_nav_menus'  => true, // Messo a true per poterle aggiungere ai menu
            'show_in_rest'       => true,
            'menu_icon'          => 'dashicons-building',
            'menu_position'      => 6,
            'supports'           => ['title', 'editor', 'thumbnail'],
            'capability_type'    => 'post',
            'map_meta_cap'       => true,
            
            // --- ECCO LA MAGIA: ORA HANNO UN URL! ---
            'rewrite'            => ['slug' => 'struttura', 'with_front' => false],
            'has_archive'        => true,  // Per avere la pagina "Tutte le strutture"
            'publicly_queryable' => true,  // Fondamentale: permette di vedere la singola pagina
            'exclude_from_search'=> false, // Ora appaiono nelle ricerche del sito
        ]);

        // Prodotti prenotabili
        $this->register_product_cpt('room',          'Camere',          'Camera',          'dashicons-admin-home');
        $this->register_product_cpt('tour',          'Tour',            'Tour',            'dashicons-location');
        $this->register_product_cpt('event',         'Eventi',          'Evento',          'dashicons-calendar-alt');
        $this->register_product_cpt('cooking_class', 'Corsi di cucina', 'Corso di cucina', 'dashicons-food');
        
        // NUOVI PRODOTTI AGGIUNTI
        $this->register_product_cpt('diving',        'Diving',          'Diving',          'dashicons-compass');
        $this->register_product_cpt('wellness',      'Benessere',       'Percorso',        'dashicons-heart');
        $this->register_product_cpt('trekking',      'Trekking',        'Trekking',        'dashicons-location-alt');

        // Prenotazioni (solo backend)
        register_post_type('booking', [
            'labels' => ['name' => 'Prenotazioni', 'singular_name' => 'Prenotazione'],
            'public' => false,
            'show_ui' => true,
            'menu_icon' => 'dashicons-clipboard',
            'supports' => ['title'],
        ]);
    }

    private function register_product_cpt(string $type, string $plural, string $singular, string $icon): void {
        register_post_type($type, [
            'labels' => ['name' => $plural, 'singular_name' => $singular],
            'public' => true,
            'has_archive' => true,
            'menu_icon' => $icon,
            'supports' => ['title', 'editor', 'thumbnail', 'excerpt'],
            'show_in_rest' => true,
        ]);
        // Metadati base
        register_post_meta($type, 'structure_id', ['type' => 'integer', 'single' => true, 'show_in_rest' => true]);
        register_post_meta($type, 'base_price',   ['type' => 'number',  'single' => true, 'show_in_rest' => true]);
        register_post_meta($type, 'max_guests',   ['type' => 'integer', 'single' => true, 'show_in_rest' => true]);
    }
}