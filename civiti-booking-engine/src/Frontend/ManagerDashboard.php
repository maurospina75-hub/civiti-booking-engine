<?php
namespace Civiti\BookingEngine\Frontend;

class ManagerDashboard {
    
    public function hooks() {
        add_shortcode('civiti_manager_app', [$this, 'render_app']);
        add_filter('woocommerce_login_redirect', [$this, 'redirect_manager_after_login'], 9999, 2);
        
        // OPZIONE 3: Iniettiamo i tag PWA nella testata (Head) del sito
        add_action('wp_head', [$this, 'add_pwa_tags']);
    }

    public function redirect_manager_after_login($redirect, $user) {
        if (isset($user->roles) && is_array($user->roles)) {
            if (in_array('structure_manager', $user->roles)) {
                return home_url('/area-gestori/'); 
            }
        }
        return $redirect;
    }

    /**
     * OPZIONE 3: Aggiunge i meta tag per trasformare il sito in un'App su iOS e Android
     */
    public function add_pwa_tags() {
        if (current_user_can('structure_manager')) {
            // Un mini-manifest generato al volo per dire ad Android/Chrome che è un'app
            $manifest = json_encode([
                "name" => "Civiti Manager",
                "short_name" => "Gestore",
                "display" => "standalone",
                "start_url" => "/area-gestori/",
                "background_color" => "#f3f4f6",
                "theme_color" => "#0b6cff"
            ]);
            $manifest_url = 'data:application/manifest+json;charset=utf-8,' . urlencode($manifest);
            
            echo '
            <meta name="theme-color" content="#0b6cff">
            <meta name="apple-mobile-web-app-capable" content="yes">
            <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
            <meta name="apple-mobile-web-app-title" content="Gestore">
            <link rel="manifest" href="' . $manifest_url . '">
            ';
        }
    }

    public function render_app() {
        if (!is_user_logged_in()) {
            return '<div style="padding:20px;background:#fff;border-radius:8px;border-left:4px solid #f59e0b;"><h3>Accesso Riservato</h3><p>Devi fare il login per accedere.</p></div>';
        }

        if (!current_user_can('structure_manager') && !current_user_can('administrator')) {
            return '<div style="padding:20px;background:#fff;border-radius:8px;border-left:4px solid #ef4444;"><h3>Accesso Negato</h3><p>Non sei un Gestore Struttura.</p></div>';
        }

        $allowed_structures = $this->get_allowed_structures();
        if (empty($allowed_structures)) {
            return '<div style="padding:20px;background:#fff;border-radius:8px;border-left:4px solid #3b82f6;"><h3>Nessuna Struttura</h3><p>Non hai strutture assegnate.</p></div>';
        }

        $events = $this->get_events_data($allowed_structures);

        // OPZIONE 1: Generiamo il link sicuro per uscire (Logout)
        $logout_url = wp_logout_url(home_url('/mio-account/'));

        ob_start();
        ?>
        <style>
            /* OPZIONE 2: Stile del nuovo Popup dei Dettagli */
            .civiti-app-overlay {
                position: fixed; top: 0; left: 0; right: 0; bottom: 0;
                background: rgba(17,24,39,0.7); backdrop-filter: blur(4px);
                display: flex; align-items: center; justify-content: center;
                z-index: 99999; opacity: 0; visibility: hidden; transition: all 0.3s;
            }
            .civiti-app-overlay.active { opacity: 1; visibility: visible; }
            .civiti-app-modal {
                background: #fff; width: 90%; max-width: 400px; border-radius: 16px;
                padding: 24px; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.25);
                transform: translateY(20px); transition: transform 0.3s; position: relative;
            }
            .civiti-app-overlay.active .civiti-app-modal { transform: translateY(0); }
            .civiti-app-modal-close {
                position: absolute; top: 15px; right: 15px; background: #f3f4f6;
                border: none; width: 30px; height: 30px; border-radius: 50%;
                cursor: pointer; font-weight: bold; color: #6b7280;
            }
            .civiti-app-modal-close:hover { background: #e5e7eb; color: #111827; }
            .civiti-detail-row {
                display: flex; justify-content: space-between; padding: 12px 0;
                border-bottom: 1px solid #f3f4f6;
            }
            .civiti-detail-row:last-child { border-bottom: none; }
            .civiti-detail-label { color: #6b7280; font-size: 14px; }
            .civiti-detail-val { color: #111827; font-weight: 600; font-size: 15px; text-align: right; }
        </style>

        <div class="civiti-manager-app" style="max-width: 1000px; margin: 0 auto; padding: 10px; background: #f3f4f6; border-radius: 12px; font-family: sans-serif; min-height: 80vh;">
            
            <div style="background: #fff; padding: 15px 20px; border-radius: 12px; margin-bottom: 20px; box-shadow: 0 1px 3px rgba(0,0,0,0.1); display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <h2 style="margin: 0; color: #111827; font-size: 20px; font-weight: 700;">Le mie Strutture</h2>
                    <p style="margin: 2px 0 0; color: #6b7280; font-size: 13px;">Ciao, <?php echo wp_get_current_user()->display_name; ?></p>
                </div>
                <a href="<?php echo esc_url($logout_url); ?>" style="background: #fee2e2; color: #ef4444; padding: 8px 16px; border-radius: 8px; text-decoration: none; font-weight: 600; font-size: 14px;">Esci</a>
            </div>

            <div id="civiti-app-calendar" style="background: #fff; padding: 15px; border-radius: 12px; box-shadow: 0 1px 3px rgba(0,0,0,0.1);"></div>
        </div>

        <div class="civiti-app-overlay" id="civitiAppModal">
            <div class="civiti-app-modal">
                <button class="civiti-app-modal-close" onclick="closeCivitiModal()">✕</button>
                <h3 id="modalTitle" style="margin: 0 0 5px 0; font-size: 18px; color: #111827;">Dettagli</h3>
                <p id="modalType" style="margin: 0 0 20px 0; font-size: 13px; color: #0b6cff; font-weight: 600;"></p>
                
                <div class="civiti-detail-row">
                    <span class="civiti-detail-label">Check-in</span>
                    <span class="civiti-detail-val" id="modalStart"></span>
                </div>
                <div class="civiti-detail-row">
                    <span class="civiti-detail-label">Check-out</span>
                    <span class="civiti-detail-val" id="modalEnd"></span>
                </div>
                <div class="civiti-detail-row">
                    <span class="civiti-detail-label">Ospiti</span>
                    <span class="civiti-detail-val" id="modalGuests"></span>
                </div>
                <div class="civiti-detail-row" style="background: #f8fafc; padding: 12px; border-radius: 8px; margin-top: 10px;">
                    <span class="civiti-detail-label" style="color:#111827;">Totale Ordine</span>
                    <span class="civiti-detail-val" id="modalPrice" style="color:#10b981;"></span>
                </div>
            </div>
        </div>

        <script src='https://cdn.jsdelivr.net/npm/fullcalendar@6.1.10/index.global.min.js'></script>
        
        <script>
            function closeCivitiModal() {
                document.getElementById('civitiAppModal').classList.remove('active');
            }

            document.addEventListener('DOMContentLoaded', function() {
                var calendarEl = document.getElementById('civiti-app-calendar');
                var isMobile = window.innerWidth < 768;

                var calendar = new FullCalendar.Calendar(calendarEl, {
                    initialView: isMobile ? 'listWeek' : 'dayGridMonth',
                    locale: 'it',
                    headerToolbar: {
                        left: 'prev,next today',
                        center: 'title',
                        right: isMobile ? 'listWeek,timeGridDay' : 'dayGridMonth,listWeek'
                    },
                    buttonText: { month: 'Mese', week: 'Sett', list: 'Lista', day: 'Giorno', today: 'Oggi' },
                    events: <?php echo json_encode($events); ?>,
                    height: 'auto',
                    
                    // OPZIONE 2: Quando l'utente clicca, apriamo il nostro bellissimo Popup!
                    eventClick: function(info) {
                        info.jsEvent.preventDefault();
                        var props = info.event.extendedProps;
                        
                        document.getElementById('modalTitle').textContent = info.event.title;
                        document.getElementById('modalType').textContent = props.structName.toUpperCase();
                        
                        // Formattiamo le date per l'Italia
                        var dStart = new Date(info.event.start);
                        document.getElementById('modalStart').textContent = dStart.toLocaleDateString('it-IT');
                        
                        if (info.event.end) {
                            var dEnd = new Date(info.event.end);
                            dEnd.setDate(dEnd.getDate() - 1); // FullCalendar aggiunge 1 giorno, noi lo togliamo per visualizzarlo giusto
                            document.getElementById('modalEnd').textContent = dEnd.toLocaleDateString('it-IT');
                        } else {
                            document.getElementById('modalEnd').textContent = dStart.toLocaleDateString('it-IT');
                        }

                        document.getElementById('modalGuests').textContent = props.adults + " Adulti, " + props.children + " Bambini";
                        document.getElementById('modalPrice').textContent = "€ " + parseFloat(props.price).toFixed(2);
                        
                        document.getElementById('civitiAppModal').classList.add('active');
                    }
                });
                
                calendar.render();

                // Chiudi il modal cliccando fuori
                document.getElementById('civitiAppModal').addEventListener('click', function(e) {
                    if (e.target === this) closeCivitiModal();
                });
            });
        </script>
        <?php
        return ob_get_clean();
    }

    private function get_allowed_structures() {
        $is_admin = current_user_can('administrator');
        $args = [ 'post_type' => 'structure', 'posts_per_page' => -1, 'post_status' => 'publish', 'fields' => 'ids' ];
        if (!$is_admin) {
            $args['meta_query'] = [[ 'key' => 'assigned_manager', 'value' => get_current_user_id(), 'compare' => '=' ]];
        }
        $query = new \WP_Query($args);
        return $query->posts;
    }

    private function get_events_data($allowed_structures) {
        $args = [ 'post_type' => 'booking', 'posts_per_page' => -1, 'post_status' => 'publish' ];
        if (!current_user_can('administrator')) {
            $args['meta_query'] = [[ 'key' => 'structure_id', 'value' => $allowed_structures, 'compare' => 'IN' ]];
        }
        
        $bookings = new \WP_Query($args);
        $events = [];

        foreach ($bookings->posts as $post) {
            $start_date   = get_post_meta($post->ID, 'start_date', true);
            $end_date     = get_post_meta($post->ID, 'end_date', true);
            $product_id   = get_post_meta($post->ID, 'product_id', true);
            $structure_id = get_post_meta($post->ID, 'structure_id', true);
            $product_type = get_post_meta($post->ID, 'product_type', true);
            $wc_order_id  = get_post_meta($post->ID, 'wc_order_id', true);
            
            // Dati extra per il popup
            $adults       = get_post_meta($post->ID, 'adults', true) ?: 1;
            $children     = get_post_meta($post->ID, 'children', true) ?: 0;
            $price        = get_post_meta($post->ID, 'price', true) ?: 0;
            
            if (empty($start_date) || empty($end_date)) continue;

            $product_name  = get_the_title($product_id) ?: 'Prodotto N/D';
            $struct_name   = get_the_title($structure_id) ?: 'Struttura N/D';
            
            $is_manual = empty($wc_order_id);
            
            if ($is_manual) {
                $color = '#4b5563'; // Grigio scuro
                $booking_title = "🔒 MANUALE - {$product_name}";
            } else {
                $color = '#0b6cff'; // Blu base di fallback
                if ($product_type === 'room') $color = '#6366f1';
                if ($product_type === 'tour') $color = '#10b981';
                if ($product_type === 'event') $color = '#f59e0b';
                if ($product_type === 'cooking_class') $color = '#ec4899';
                if ($product_type === 'diving') $color = '#06b6d4';
                if ($product_type === 'wellness') $color = '#8b5cf6';
                if ($product_type === 'trekking') $color = '#84cc16';

                $booking_title = "Pren. #{$post->ID} - {$product_name}";
            }

            try {
                $end_date_obj = new \DateTime($end_date);
                $end_date_obj->modify('+1 day');
                $formatted_end = $end_date_obj->format('Y-m-d');
            } catch (\Exception $e) { continue; }

            $events[] = [
                'id'    => $post->ID,
                'title' => $booking_title,
                'start' => $start_date,
                'end'   => $formatted_end,
                'color' => $color,
                'allDay'=> true,
                'extendedProps' => [
                    'structName' => $struct_name,
                    'adults'     => $is_manual && $adults == 1 ? '-' : $adults, // Nascondi adulti se è solo un blocco
                    'children'   => $is_manual && $children == 0 ? '-' : $children,
                    'price'      => $is_manual && $price == 0 ? 'Blocco / Pagato Cash' : $price
                ]
            ];
        }
        return $events;
    }
}