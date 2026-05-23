<?php
namespace Civiti\BookingEngine\Frontend;

class RoomSearchWidget {

    public function hooks() {
        add_shortcode('civiti_room_search', [$this, 'render_widget']);
    }

    public function render_widget($atts) {
        $args = shortcode_atts([
            'results_url' => ''
        ], $atts);

        global $wpdb;

        // Recuperiamo solo le strutture che hanno camere
        $strutture_con_camere = $wpdb->get_col("
            SELECT DISTINCT pm.meta_value 
            FROM {$wpdb->postmeta} pm
            JOIN {$wpdb->posts} p ON p.ID = pm.post_id
            WHERE pm.meta_key = 'structure_id' 
            AND p.post_type = 'room' 
            AND p.post_status = 'publish'
            AND pm.meta_value != ''
        ");

        $structures = [];
        if (!empty($strutture_con_camere)) {
            $structures = get_posts([
                'post_type'      => 'structure',
                'posts_per_page' => -1,
                'post_status'    => 'publish',
                'post__in'       => array_map('intval', $strutture_con_camere),
                'orderby'        => 'title',
                'order'          => 'ASC'
            ]);
        }

        ob_start();
        ?>
        <style>
            /* Contenitore bianco principale */
            .civiti-room-grid { display: flex; flex-wrap: wrap; gap: 15px; background: #fff; padding: 25px; border-radius: 12px; box-shadow: 0 10px 25px rgba(0,0,0,0.08); align-items: end; }
            
            /* Colonne Standard (Struttura, Ospiti) */
            .civiti-room-col { flex: 1 1 180px; min-width: 0; }
            
            /* Colonna Larga per le Date (prende il doppio dello spazio) */
            .civiti-room-col-dates { flex: 2 1 320px; display: flex; gap: 10px; min-width: 0; }
            .civiti-room-col-dates > div { flex: 1; min-width: 0; }

            .civiti-room-grid label { display: block; font-size: 12px; font-weight: bold; text-transform: uppercase; color: #4b5563; margin-bottom: 8px; white-space: nowrap; }
            
            /* Input e Select ottimizzati per evitare tagli di testo */
            .civiti-room-grid input, .civiti-room-grid select { width: 100%; padding: 14px 12px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 15px; box-sizing: border-box; background: #f9fafb; text-overflow: ellipsis; }
            
            /* Riga a larghezza intera per il pulsante */
            .civiti-room-col-full { flex: 0 0 100%; margin-top: 10px; }
            .civiti-btn-rooms { width: 100%; background: #10b981; color: white; border: none; padding: 16px; border-radius: 8px; font-weight: bold; font-size: 18px; cursor: pointer; transition: background 0.3s; text-transform: uppercase; letter-spacing: 1px; }
            .civiti-btn-rooms:hover { background: #059669; }
        </style>

        <form id="civiti-room-form" class="civiti-form" data-results-url="<?php echo esc_attr($args['results_url']); ?>">
            <input type="hidden" name="product_type" value="room">

            <div class="civiti-room-grid">
                
                <div class="civiti-room-col">
                    <label>📍 Dove alloggiare</label>
                    <select name="structure_id">
                        <option value="">Tutti gli alloggi</option>
                        <?php foreach ($structures as $s): ?>
                            <option value="<?php echo esc_attr($s->ID); ?>"><?php echo esc_html($s->post_title); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="civiti-room-col-dates">
                    <div>
                        <label>Arrivo</label>
                        <input type="text" id="civiti-room-in" name="start_date" required placeholder="Check-in">
                    </div>
                    <div>
                        <label>Partenza</label>
                        <input type="text" id="civiti-room-out" name="end_date" required placeholder="Check-out">
                    </div>
                </div>

                <div class="civiti-room-col" style="display:flex; gap:10px;">
                    <div style="flex:1; min-width:0;">
                        <label>Adulti</label>
                        <input type="number" name="adults" value="2" min="1">
                    </div>
                    <div style="flex:1; min-width:0;">
                        <label>Bambini</label>
                        <input type="number" name="children" value="0" min="0">
                    </div>
                </div>

                <div class="civiti-room-col-full">
                    <button type="submit" class="civiti-btn-rooms">Cerca Camere</button>
                </div>
                
            </div>
        </form>

        <script>
        document.addEventListener('DOMContentLoaded', function() {
            const isMobile = window.innerWidth < 768;
            
            const outPicker = flatpickr("#civiti-room-out", { locale: "it", minDate: "today", altInput: true, altFormat: "d M Y", showMonths: isMobile ? 1 : 2 });
            flatpickr("#civiti-room-in", {
                locale: "it", minDate: "today", altInput: true, altFormat: "d M Y", showMonths: isMobile ? 1 : 2,
                onChange: function(dates) {
                    if(dates.length) {
                        let minOut = new Date(dates[0]); minOut.setDate(minOut.getDate() + 1);
                        outPicker.set('minDate', minOut);
                        setTimeout(() => outPicker.open(), 100);
                    }
                }
            });

            document.getElementById('civiti-room-form').addEventListener('submit', function(e) {
                e.preventDefault();
                const resultsUrl = this.getAttribute('data-results-url');
                if (!resultsUrl) { alert("Inserisci results_url nello shortcode."); return; }
                
                const formData = new FormData(this);
                const params = new URLSearchParams();
                for (const [key, value] of formData.entries()) {
                    if (value && value.trim() !== '') params.append(key, value);
                }

                const btn = this.querySelector('.civiti-btn-rooms');
                btn.textContent = 'Ricerca in corso...';
                btn.style.opacity = '0.8';

                window.location.href = resultsUrl + (resultsUrl.includes('?') ? '&' : '?') + params.toString();
            });
        });
        </script>
        <?php
        return ob_get_clean();
    }
}