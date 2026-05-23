<?php
namespace Civiti\BookingEngine\Admin;

class AdminCalendar {

    public function hooks() {
        add_action('admin_menu', [$this, 'add_calendar_menu']);
        add_action('rest_api_init', [$this, 'register_calendar_endpoint']);
    }

    public function add_calendar_menu() {
        add_submenu_page(
            'edit.php?post_type=booking', 
            'Calendario Prenotazioni',    
            'Calendario',                 
            'edit_posts', // IL SEGRETO È QUI: 'edit_posts' accomuna sia te che Mario!        
            'civiti-booking-calendar',    
            [$this, 'render_calendar_page'] 
        );
    }

    private function get_allowed_structures() {
        // Usiamo 'manage_options' per identificare l'amministratore senza margini d'errore
        $is_admin = current_user_can('manage_options'); 
        
        $args = [
            'post_type'      => 'structure',
            'posts_per_page' => -1,
            'post_status'    => 'publish',
            'fields'         => 'ids' 
        ];

        if (!$is_admin) {
            $args['meta_query'] = [
                [
                    'key'     => 'assigned_manager',
                    'value'   => get_current_user_id(),
                    'compare' => '='
                ]
            ];
        }

        $query = new \WP_Query($args);
        return $query->posts;
    }

    public function render_calendar_page() {
        $allowed_structures_ids = $this->get_allowed_structures();
        
        if (empty($allowed_structures_ids)) {
            echo '<div class="wrap"><h1>Calendario</h1><p>Non ci sono strutture nel sistema o non ti sono state assegnate.</p></div>';
            return;
        }

        ?>
        <div class="wrap">
            <h1 class="wp-heading-inline">Calendario Prenotazioni</h1>
            <hr class="wp-header-end">
            
            <div style="margin-top: 15px; padding: 15px; background: #fff; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.1); display: flex; gap: 20px; align-items: center; flex-wrap: wrap;">
                
                <div>
                    <label for="civiti-type-filter" style="font-weight: 600; margin-right: 10px;">Tipologia:</label>
                    <select id="civiti-type-filter">
                        <option value="">Tutte le tipologie</option>
                        <option value="room">Camere</option>
                        <option value="tour">Tour</option>
                        <option value="event">Eventi</option>
                        <option value="cooking_class">Corsi di Cucina</option>
                        <option value="diving">Diving</option>
                        <option value="wellness">Benessere</option>
                        <option value="trekking">Trekking</option>
                    </select>
                </div>

                <div>
                    <label for="civiti-structure-filter" style="font-weight: 600; margin-right: 10px;">Struttura:</label>
                    <select id="civiti-structure-filter">
                        <option value="">Tutte le strutture visibili</option>
                        <?php foreach ($allowed_structures_ids as $s_id): ?>
                            <option value="<?php echo esc_attr($s_id); ?>">
                                <?php echo esc_html(get_the_title($s_id)); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

            </div>

            <div id="civiti-calendar" style="margin-top: 20px; background: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.1);"></div>
        </div>

        <script src='https://cdn.jsdelivr.net/npm/fullcalendar@6.1.10/index.global.min.js'></script>
        
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                var calendarEl = document.getElementById('civiti-calendar');
                var typeFilter = document.getElementById('civiti-type-filter');
                var structureFilter = document.getElementById('civiti-structure-filter');
                
                var calendar = new FullCalendar.Calendar(calendarEl, {
                    initialView: 'dayGridMonth',
                    locale: 'it',
                    headerToolbar: {
                        left: 'prev,next today',
                        center: 'title',
                        right: 'dayGridMonth,timeGridWeek,listWeek'
                    },
                    events: {
                        url: '/wp-json/civiti/v1/calendar-events',
                        extraParams: function() {
                            return {
                                type: typeFilter.value,
                                structure: structureFilter.value,
                                _wpnonce: '<?php echo wp_create_nonce("wp_rest"); ?>' 
                            };
                        }
                    },
                    eventClick: function(info) {
                        if (info.event.url) {
                            window.open(info.event.url, '_blank');
                            info.jsEvent.preventDefault();
                        }
                    }
                });
                
                calendar.render();

                typeFilter.addEventListener('change', function() { calendar.refetchEvents(); });
                structureFilter.addEventListener('change', function() { calendar.refetchEvents(); });
            });
        </script>
        <?php
    }

    public function register_calendar_endpoint() {
        register_rest_route('civiti/v1', '/calendar-events', [
            'methods'  => 'GET',
            'callback' => [$this, 'get_calendar_events'],
            'permission_callback' => function() { 
                return current_user_can('edit_posts'); 
            }
        ]);
    }

    public function get_calendar_events(\WP_REST_Request $request) {
        $allowed_structures = $this->get_allowed_structures();
        if (empty($allowed_structures)) return rest_ensure_response([]);

        $type_filter = sanitize_text_field($request->get_param('type'));
        $structure_filter = sanitize_text_field($request->get_param('structure'));

        // ==========================================
        // 1. RECUPERO DELLE PRENOTAZIONI REALI
        // ==========================================
        $args = [
            'post_type'      => 'booking',
            'posts_per_page' => -1,
            'post_status'    => 'publish',
        ];

        $meta_query = [];

        if (!current_user_can('manage_options')) {
            $meta_query[] = ['key' => 'structure_id', 'value' => $allowed_structures, 'compare' => 'IN'];
        }
        
        if (!empty($type_filter)) {
            $meta_query[] = ['key' => 'product_type', 'value' => $type_filter, 'compare' => '='];
        }
        
        if (!empty($structure_filter) && (current_user_can('manage_options') || in_array($structure_filter, $allowed_structures))) {
            $meta_query[] = ['key' => 'structure_id', 'value' => $structure_filter, 'compare' => '='];
        }

        if (count($meta_query) > 0) {
            $meta_query['relation'] = 'AND';
            $args['meta_query'] = $meta_query;
        }

        $bookings = new \WP_Query($args);
        $events = [];

        foreach ($bookings->posts as $post) {
            $start_date   = get_post_meta($post->ID, 'start_date', true);
            $end_date     = get_post_meta($post->ID, 'end_date', true);
            $product_id   = get_post_meta($post->ID, 'product_id', true);
            $product_type = get_post_meta($post->ID, 'product_type', true);
            $wc_order_id  = get_post_meta($post->ID, 'wc_order_id', true); 
            
            if (empty($start_date) || empty($end_date)) continue;

            $product_name  = get_the_title($product_id) ?: 'Prodotto';
            $is_manual = empty($wc_order_id); 
            
            if ($is_manual) {
                $color = '#4b5563'; 
                $booking_title = "🔒 BLOCCO - {$product_name}";
            } else {
                $color = '#0b6cff';
                if ($product_type === 'tour') $color = '#10b981';
                if ($product_type === 'event') $color = '#f59e0b';
                if ($product_type === 'room') $color = '#6366f1';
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
                'url'   => get_edit_post_link($post->ID, 'raw'),
                'color' => $color,
                'allDay'=> true
            ];
        }

        // ==========================================
        // 2. RECUPERO DEI BLOCCHI (REGOLE DELL'APP)
        // ==========================================
        
        $product_types = ['room', 'tour', 'event', 'cooking_class', 'diving', 'wellness', 'trekking'];
        
        // Applichiamo il filtro tipologia se presente
        if (!empty($type_filter)) {
            $product_types = [$type_filter];
        }

        // Determiniamo quali strutture cercare
        $structures_to_search = !empty($structure_filter) ? [$structure_filter] : $allowed_structures;

        if (!empty($structures_to_search)) {
            $products_query = new \WP_Query([
                'post_type'      => $product_types,
                'posts_per_page' => -1,
                'post_status'    => 'publish',
                'fields'         => 'ids', 
                'meta_query'     => [
                    [
                        'key'     => 'structure_id',
                        'value'   => $structures_to_search,
                        'compare' => 'IN'
                    ]
                ]
            ]);

            foreach ($products_query->posts as $p_id) {
                $rules_raw = get_post_meta($p_id, 'civiti_price_rules', true);
                
                // Decodifica blindata
                $rules = json_decode(stripslashes((string)$rules_raw), true);
                if (!$rules) $rules = json_decode((string)$rules_raw, true);

                if (is_array($rules)) {
                    $p_title = get_the_title($p_id);
                    foreach ($rules as $rule) {
                        if (isset($rule['status']) && $rule['status'] === 'closed') {
                            $events[] = [
                                'id'    => 'block-' . $p_id . '-' . $rule['start'],
                                'title' => "🚫 CHIUSO - {$p_title}",
                                'start' => $rule['start'],
                                'end'   => date('Y-m-d', strtotime($rule['end'] . ' +1 day')),
                                'color' => '#ef4444', // Rosso allarme per i blocchi
                                'allDay'=> true,
                                'url'   => get_edit_post_link($p_id, 'raw'), // Se cliccano vanno a modificare il prodotto
                            ];
                        }
                    }
                }
            }
        }

        return rest_ensure_response($events);
    }
}