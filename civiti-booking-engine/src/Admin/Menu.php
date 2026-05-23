<?php
namespace Civiti\BookingEngine\Admin;

class Menu {
    public function hooks(): void {
        add_action('admin_menu', [$this, 'register_menu']);
    }
    public function register_menu(): void {
        add_menu_page('Civiti Booking', 'Civiti Booking', 'manage_options', 'civiti-booking', [Pages::class, 'dashboard'], 'dashicons-tickets-alt', 26);
        add_submenu_page('civiti-booking', 'Calendario', 'Calendario', 'manage_options', 'civiti-calendar', [Pages::class, 'calendar']);
        add_submenu_page('civiti-booking', 'Impostazioni', 'Impostazioni', 'manage_options', 'civiti-settings', [Pages::class, 'settings']);
    }
}