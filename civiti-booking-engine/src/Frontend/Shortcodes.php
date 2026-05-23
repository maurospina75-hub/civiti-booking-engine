<?php
namespace Civiti\BookingEngine\Frontend;

class Shortcodes {
    public function hooks(): void {
        add_shortcode('civiti_booking_widget', [$this, 'render_widget']);
        /*add_shortcode('civiti_booking_results', [$this, 'render_results']); // NUOVO SHORTCODE*/
    }

    public function render_widget($atts = []): string {
        wp_enqueue_style('civiti-booking-style');
        wp_enqueue_script('civiti-booking-script');

        $a = shortcode_atts([
            'structure_id'   => '',
            'hide_structure' => 'false',
            'product_type'   => '',
            'results_url'    => '', // ES: [civiti_booking_widget results_url="/risultati-ricerca/"]
        ], $atts);

        $structures_query = new \WP_Query([
            'post_type'      => 'structure',
            'posts_per_page' => 500,
            'post_status'    => 'publish',
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
        ]);

        ob_start(); ?>
        
        <style>
            /* CSS Sicuro: non rompe il JS, si aggancia alle classi originali */
            .civiti-form {
                display: grid;
                grid-template-columns: repeat(4, 1fr); /* Griglia a 4 colonne */
                gap: 15px;
                align-items: end;
            }
            .civiti-form .row {
                margin: 0; /* Resetta i margini dei vecchi .row */
                width: 100%;
            }
            .civiti-form label {
                display: block;
                margin-bottom: 5px;
                font-size: 14px;
                font-weight: bold;
                color: #1e293b;
            }
            .civiti-form select, 
            .civiti-form input {
                width: 100%;
                padding: 12px;
                border-radius: 8px;
                border: 1px solid #cbd5e1;
                font-size: 15px;
                box-sizing: border-box;
            }
            
            /* Classi per la larghezza: occupano 2/4 o 1/4 dello spazio */
            .civiti-col-2 { grid-column: span 2; }
            .civiti-col-1 { grid-column: span 1; }
            
            /* Il bottone occupa tutta la riga inferiore */
            .civiti-btn-full {
                grid-column: 1 / -1;
                width: 100%;
                padding: 15px;
                background: #1a4d8f;
                color: #ffffff;
                border: none;
                border-radius: 8px;
                font-weight: bold;
                font-size: 16px;
                cursor: pointer;
                margin-top: 10px;
                transition: background 0.3s;
            }
            .civiti-btn-full:hover { background: #113666; }

            /* Mobile: si impila tutto su una singola colonna per comodità */
            @media (max-width: 768px) {
                .civiti-form { grid-template-columns: 1fr; }
                .civiti-col-2, .civiti-col-1 { grid-column: 1 / -1; }
            }
        </style>

        <div class="civiti-widget">
          <form class="civiti-form" data-results-url="<?php echo esc_url($a['results_url']); ?>">
            
            <?php if ($a['hide_structure'] !== 'true'): ?>
            <div class="row civiti-col-2">
              <label>Struttura</label>
              <select name="structure_id">
                <option value="">Tutte</option>
                <?php foreach ($structures_query->posts as $s): ?>
                  <option value="<?php echo esc_attr($s->ID); ?>" <?php selected($a['structure_id'], $s->ID); ?>>
                    <?php echo esc_html($s->post_title); ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <?php else: ?>
                <input type="hidden" name="structure_id" value="<?php echo esc_attr($a['structure_id']); ?>">
            <?php endif; ?>

            <div class="row civiti-col-2">
              <label>Tipo</label>
              <select name="product_type">
                <option value="">Tutti</option>
                <option value="room" <?php selected($a['product_type'], 'room'); ?>>Camere</option>
                <option value="tour" <?php selected($a['product_type'], 'tour'); ?>>Tour</option>
                <option value="event" <?php selected($a['product_type'], 'event'); ?>>Eventi</option>
                <option value="cooking_class" <?php selected($a['product_type'], 'cooking_class'); ?>>Corsi</option>
              </select>
            </div>
            
            <div class="row civiti-col-1">
              <label>Arrivo</label>
              <input type="date" name="start_date" min="<?php echo date('Y-m-d'); ?>" required>
            </div>
            <div class="row civiti-col-1">
              <label>Partenza</label>
              <input type="date" name="end_date" min="<?php echo date('Y-m-d'); ?>" required>
            </div>
            <div class="row civiti-col-1">
              <label>Adulti</label>
              <input type="number" name="adults" min="1" value="2" required>
            </div>
            <div class="row civiti-col-1">
              <label>Bambini</label>
              <input type="number" name="children" min="0" value="0" required>
            </div>
            
            <button type="submit" class="btn civiti-btn-full">Cerca disponibilità</button>
          </form>

          <?php if (empty($a['results_url'])): ?>
            <div class="civiti-results"></div>
          <?php endif; ?>
        </div>
        
        <?php
        return (string) ob_get_clean();
    }

    /**
     * Il nuovo Shortcode da inserire nella pagina "Risultati"
     */
    public function render_results(): string {
        wp_enqueue_style('civiti-booking-style');
        wp_enqueue_script('civiti-booking-script');

        ob_start(); ?>
        <div class="civiti-widget">
            <div id="civiti-standalone-results" class="civiti-results">
                <p>Verifica disponibilità in corso...</p>
            </div>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}