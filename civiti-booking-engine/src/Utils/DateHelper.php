<?php
namespace Civiti\BookingEngine\Utils;

/**
 * Gestore centralizzato per tutte le logiche temporali del Booking Engine.
 */
class DateHelper {

    /**
     * Restituisce un array di date formattate in base all'intervallo richiesto.
     * Gestisce la differenza logica tra "Notti" (Camere) e "Giorni" (Esperienze).
     */
    public static function get_dates_in_range(string $start_date, string $end_date, bool $is_nightly = true): array {
        $dates = [];
        try {
            $start = new \DateTime($start_date);
            $end   = new \DateTime($end_date);
            
            // Se non ragiona a notti (es. un tour che inizia e finisce il 10 maggio),
            // dobbiamo includere anche l'ultimo giorno nel calcolo.
            if (!$is_nightly) {
                $end->modify('+1 day');
            }
            
            // Prevenzione: se la data di fine è antecedente all'inizio
            if ($start >= $end) {
                return [$start->format('Y-m-d')];
            }

            while ($start < $end) {
                $dates[] = $start->format('Y-m-d');
                $start->modify('+1 day');
            }
        } catch (\Exception $e) {
            // In futuro qui potremo agganciare il logger degli errori
        }
        
        return $dates;
    }

    /**
     * Calcola il numero di notti esatte tra due date.
     * Garantisce un minimo di 1 notte in caso di errori di input.
     */
    public static function get_nights(string $start_date, string $end_date): int {
        try {
            $start  = new \DateTime($start_date);
            $end    = new \DateTime($end_date);
            $nights = $start->diff($end)->days;
            return $nights > 0 ? (int) $nights : 1;
        } catch (\Exception $e) {
            return 1;
        }
    }

    /**
     * Controlla se due intervalli di date si sovrappongono.
     * Utilissimo per controllare le chiusure (PriceRules) rispetto alle date richieste.
     */
    public static function is_overlap(string $req_start, string $req_end, string $block_start, string $block_end): bool {
        // C'è sovrapposizione solo se l'inizio richiesto è prima della fine del blocco
        // E la fine richiesta è dopo l'inizio del blocco.
        return ($req_start <= $block_end && $req_end >= $block_start);
    }

    /**
     * Formatta e standardizza una data per l'inserimento o la ricerca nel Database (Y-m-d).
     */
    public static function format_for_db(string $date): string {
        try {
            // Tenta di pulire i formati italiani con gli slash (d/m/Y)
            $clean_date = str_replace('/', '-', $date);
            $dt = new \DateTime($clean_date);
            return $dt->format('Y-m-d');
        } catch (\Exception $e) {
            return '';
        }
    }
}