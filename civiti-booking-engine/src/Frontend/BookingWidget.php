<?php
namespace Civiti\BookingEngine\Frontend;

class BookingWidget {

    public function hooks() {
        add_shortcode('civiti_search_form', [$this, 'render_widget']);
    }

    public function render_widget($atts) {
        $args = shortcode_atts([
            'results_url' => ''
        ], $atts);

        global $wpdb;

        // --- FILTRO INVERSO: Trova le strutture che offrono ESPERIENZE (non camere) ---
        $strutture_con_esperienze = $wpdb->get_col("
            SELECT DISTINCT pm.meta_value 
            FROM {$wpdb->postmeta} pm
            JOIN {$wpdb->posts} p ON p.ID = pm.post_id
            WHERE pm.meta_key = 'structure_id' 
            AND p.post_type IN ('tour', 'event', 'cooking_class', 'diving', 'wellness', 'trekking') 
            AND p.post_status = 'publish'
            AND pm.meta_value != ''
        ");

        $structures = [];
        if (!empty($strutture_con_esperienze)) {
            $structures = get_posts([
                'post_type'      => 'structure',
                'posts_per_page' => -1,
                'post_status'    => 'publish',
                'post__in'       => array_map('intval', $strutture_con_esperienze),
                'orderby'        => 'title',
                'order'          => 'ASC'
            ]);
        }

        ob_start();
        ?>
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
        <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
        <script src="https://npmcdn.com/flatpickr/dist/l10n/it.js"></script>

        <style>
            .civiti-smart-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; align-items: end; }
            .civiti-smart-grid label { display: block; margin-bottom: 8px; font-weight: 600; color: #1e293b; font-size: 14px; text-transform: uppercase;}
            .civiti-smart-grid .civiti-input-group { width: 100%; }
            .civiti-smart-grid select, .civiti-smart-grid input[type="text"], .civiti-smart-grid input[type="number"] { width: 100%; padding: 12px; border: 1px solid #cbd5e1; border-radius: 8px; background: #fff; font-size: 15px; box-sizing: border-box; }
            .civiti-smart-grid .civiti-flex-inputs { display: flex; gap: 10px; align-items: center; }
            .civiti-smart-grid .civiti-flex-inputs input { flex: 1; min-width: 0; }
            .civiti-smart-grid .civiti-arrow { color: #64748b; font-weight: bold; }
            .civiti-smart-grid .civiti-group-btn { grid-column: 1 / -1; margin-top: 5px; }
            .civiti-smart-grid .civiti-btn-search { width: 100%; padding: 15px; background-color: #1a4d8f; color: white; border: none; border-radius: 8px; font-weight: bold; font-size: 16px; cursor: pointer; transition: background 0.3s ease; }
            .civiti-smart-grid .civiti-btn-search:hover { background-color: #113666; }
            @media (max-width: 768px) { .civiti-smart-grid { grid-template-columns: 1fr; } }
        </style>

        <div class="civiti-widget-container">
            <form id="civiti-agoda-form" class="civiti-form civiti-agoda-style" data-results-url="<?php echo esc_attr($args['results_url']); ?>">
                <div class="civiti-smart-grid">
                    
                    <div class="civiti-input-group civiti-group-location">
                        <label>📍 Le nostre strutture</label>
                        <div class="civiti-controls">
                            <select name="structure_id">
                                <option value="">Tutte le strutture</option>
                                <?php foreach ($structures as $s): ?>
                                    <option value="<?php echo esc_attr($s->ID); ?>">
                                        <?php echo esc_html($s->post_title); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="civiti-input-group civiti-group-type">
                        <label>🏷️ Le nostre proposte</label>
                        <div class="civiti-controls">
                            <select name="product_type">
                                <option value="tour,event,cooking_class,diving,wellness,trekking">Tutte le esperienze</option>
                                <option value="tour">Tour</option>
                                <option value="event">Eventi</option>
                                <option value="cooking_class">Corsi di Cucina</option>
                                <option value="diving">Diving</option>
                                <option value="wellness">Benessere</option>
                                <option value="trekking">Trekking</option>
                            </select>
                        </div>
                    </div>

                    <div class="civiti-input-group civiti-group-dates">
                        <label>📅 Date</label>
                        <div class="civiti-controls civiti-flex-inputs">
                            <input type="text" id="civiti-checkin" name="start_date" required placeholder="Check-in">
                            <span class="civiti-arrow">→</span>
                            <input type="text" id="civiti-checkout" name="end_date" required placeholder="Check-out">
                        </div>
                    </div>

                    <div class="civiti-input-group civiti-group-guests">
                        <label>👥 Adulti e Bambini</label>
                        <div class="civiti-controls civiti-flex-inputs">
                            <input type="number" name="adults" value="2" min="1" placeholder="Adulti">
                            <input type="number" name="children" value="0" min="0" placeholder="Bambini">
                        </div>
                    </div>

                    <div class="civiti-input-group civiti-group-btn">
                        <button type="submit" class="civiti-btn-search">Cerca Esperienze</button>
                    </div>

                </div>
            </form>
            <div class="civiti-results"></div>
        </div>

        <script>
        document.addEventListener('DOMContentLoaded', function() {
            const isMobile = window.innerWidth < 768;
            
            const checkoutPicker = flatpickr("#civiti-checkout", {
                locale: "it", dateFormat: "Y-m-d", altInput: true, altFormat: "d M Y", showMonths: isMobile ? 1 : 2, minDate: "today"
            });

            flatpickr("#civiti-checkin", {
                locale: "it", dateFormat: "Y-m-d", altInput: true, altFormat: "d M Y", showMonths: isMobile ? 1 : 2, minDate: "today",
                onChange: function(selectedDates) {
                    if(selectedDates.length > 0) {
                        let minOut = new Date(selectedDates[0]);
                        minOut.setDate(minOut.getDate() + 1);
                        checkoutPicker.set('minDate', minOut);
                        setTimeout(() => checkoutPicker.open(), 100);
                    }
                }
            });

            const searchForm = document.getElementById('civiti-agoda-form');
            if(searchForm) {
                searchForm.addEventListener('submit', function(e) {
                    e.preventDefault();
                    const resultsUrl = this.getAttribute('data-results-url');
                    if (!resultsUrl || resultsUrl.trim() === '') {
                        alert("Errore: Assicurati di aver inserito results_url nello shortcode!");
                        return;
                    }
                    const formData = new FormData(this);
                    const params = new URLSearchParams();
                    for (const [key, value] of formData.entries()) {
                        if (value && value.trim() !== '') params.append(key, value);
                    }
                    const finalUrl = resultsUrl + (resultsUrl.includes('?') ? '&' : '?') + params.toString();
                    
                    const btn = this.querySelector('.civiti-btn-search');
                    btn.textContent = 'Attendere...';
                    btn.style.opacity = '0.8';

                    window.location.href = finalUrl;
                });
            }
        });
        </script>
        <?php
        return ob_get_clean();
    }
}