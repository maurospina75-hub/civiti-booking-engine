<?php
namespace Civiti\BookingEngine\Admin;

class Pages {
    public static function dashboard(): void {
        echo '<div class="wrap"><h1>Civiti Booking — Dashboard</h1><p>Prenotazioni recenti, occupancy e KPI (prossimamente).</p></div>';
    }
    public static function calendar(): void {
        echo '<div class="wrap"><h1>Calendario</h1><p>Vista calendario per strutture e prodotti (placeholder).</p></div>';
    }
    public static function settings(): void {
        echo '<div class="wrap"><h1>Impostazioni</h1><p>Configurazioni generali (valuta, tasse, email) — prossimo step.</p></div>';
    }
}