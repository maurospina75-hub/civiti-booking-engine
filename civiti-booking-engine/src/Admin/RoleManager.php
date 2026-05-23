<?php
namespace Civiti\BookingEngine\Admin;

class RoleManager {
    public function hooks() {
        // Registriamo il ruolo all'avvio di WordPress
        add_action('init', [$this, 'add_manager_role']);
    }

    public function add_manager_role() {
        // Controlliamo se il ruolo esiste già, per non sovrascriverlo ad ogni caricamento
        if (!get_role('structure_manager')) {
            add_role(
                'structure_manager', // ID tecnico del ruolo
                'Gestore Struttura', // Nome visibile nel backend
                [
                    'read' => true, // Permesso base per fare il login
                    // In futuro potremo aggiungere altri permessi qui se servirà fargli usare il pannello wp-admin
                ]
            );
        }
    }
}