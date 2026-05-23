<?php
namespace Civiti\BookingEngine\Database;

class AvailabilityManager {

    /**
     * Sincronizza i dati nella tabella SQL custom.
     * * @param int $product_id ID della Camera o Tour
     * @param int $structure_id ID della Struttura
     * @param string $start_date Data check-in (Y-m-d)
     * @param string $end_date Data check-out (Y-m-d)
     * @param int $guests Numero totale di ospiti
     * @param bool $is_nightly True se è una camera (per notte), False se tour (per giorno)
     * @param string $action 'increase' (nuova prenotazione) o 'decrease' (cancellazione)
     */
    public static function sync_dates(int $product_id, int $structure_id, string $start_date, string $end_date, int $guests, bool $is_nightly, string $action = 'increase'): void {
        global $wpdb;
        $table = $wpdb->prefix . 'civiti_availability';

        if (empty($start_date) || empty($end_date)) return;

        try {
            $start = new \DateTime($start_date);
            $end   = new \DateTime($end_date);
        } catch (\Exception $e) {
            return; // Date non valide, interrompiamo
        }
        
        // Regola base: i tour occupano anche l'ultimo giorno, le camere no (il giorno di checkout è libero)
        if (!$is_nightly) {
            $end->modify('+1 day');
        }

        // Se un gestore blocca le date usando 0 ospiti, forziamo un numero alto per riempire la disponibilità
        if ($guests <= 0) $guests = 9999;

        while ($start < $end) {
            $current_date = $start->format('Y-m-d');

            // 1. Controlliamo se esiste già una riga per questo prodotto in questo giorno
            $exists_id = $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$table} WHERE product_id = %d AND date = %s",
                $product_id, $current_date
            ));

            if ($exists_id) {
                // 2. AGGIORNO RIGA ESISTENTE
                // Uso GREATEST(0, ...) per evitare che i posti prenotati scendano sotto lo zero in caso di bug
                $safe_math = ($action === 'decrease') ? "GREATEST(0, booked - %d)" : "booked + %d";
                
                $wpdb->query($wpdb->prepare(
                    "UPDATE {$table} SET booked = {$safe_math} WHERE id = %d",
                    $guests, $exists_id
                ));
            } else {
                // 3. CREO NUOVA RIGA (Solo se stiamo aggiungendo una prenotazione)
                if ($action === 'increase') {
                    $max_guests = (int) get_post_meta($product_id, 'max_guests', true) ?: 999;
                    
                    $wpdb->insert(
                        $table,
                        [
                            'product_id'   => $product_id,
                            'structure_id' => $structure_id,
                            'date'         => $current_date,
                            'total'        => $max_guests,
                            'booked'       => $guests
                        ],
                        ['%d', '%d', '%s', '%d', '%d']
                    );
                }
            }

            $start->modify('+1 day');
        }
    }
}