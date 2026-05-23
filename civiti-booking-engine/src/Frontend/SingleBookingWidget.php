<?php
namespace Civiti\BookingEngine\Frontend;

class SingleBookingWidget {

    public function hooks() {
        add_shortcode('civiti_book_now', [$this, 'render_widget']);
    }

    public function render_widget() {
        $post_id = get_the_ID();
        if (!$post_id) return '';

        $base_price = get_post_meta($post_id, 'base_price', true) ?: 0;
        $product_type = get_post_type($post_id);
        $is_nightly = ($product_type === 'room');

        // Recupero orari per il prodotto principale
        $available_times_str = get_post_meta($post_id, 'available_times', true) ?: '';
        $available_times = array_filter(array_map('trim', explode(',', $available_times_str)));

        // Regole di prezzo stagionali
        $rules_raw = get_post_meta($post_id, 'civiti_price_rules', true);
        $price_rules = !empty($rules_raw) && is_string($rules_raw) ? json_decode($rules_raw, true) : [];

        // --- DISPONIBILITA PRODOTTO PRINCIPALE ---
        $avail_type = get_post_meta($post_id, 'availability_type', true) ?: 'fixed';
        $custom_dates_str = get_post_meta($post_id, 'custom_dates', true) ?: '';
        $custom_dates_arr = array_filter(array_map('trim', explode(',', $custom_dates_str)));

        global $wpdb;
        $booked_dates = $wpdb->get_col($wpdb->prepare("SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = 'start_date' AND post_id IN (SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = 'product_id' AND meta_value = %d)", $post_id));

        // --- RECUPERO PRODOTTI CORRELATI (EXTRA) CON REGOLE DATE ---
        $saved_related_ids = get_post_meta($post_id, 'linked_products', true) ?: [];
        $extras = [];
        $extras_rules = [];

        if (!empty($saved_related_ids)) {
            $extras = get_posts([
                'post_type' => ['tour', 'event', 'room', 'cooking_class', 'diving', 'wellness', 'trekking'], 
                'post__in' => $saved_related_ids, 
                'posts_per_page' => -1, 
                'post_status' => 'publish'
            ]);
            foreach ($extras as $ex) {
                $e_id = $ex->ID;
                $e_times_str = get_post_meta($e_id, 'available_times', true) ?: '';
                
                // Recuperiamo le date occupate per l'extra
                $e_booked_dates = $wpdb->get_col($wpdb->prepare("SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = 'start_date' AND post_id IN (SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = 'product_id' AND meta_value = %d)", $e_id));

                // Recuperiamo le chiusure manuali per l'extra (per poterle bloccare)
                $e_rules_raw = get_post_meta($e_id, 'civiti_price_rules', true);
                $e_rules = is_string($e_rules_raw) ? json_decode(stripslashes($e_rules_raw), true) : $e_rules_raw;
                if (json_last_error() !== JSON_ERROR_NONE && is_string($e_rules_raw)) {
                    $e_rules = json_decode($e_rules_raw, true);
                }
                
                $e_closed_periods = [];
                if (is_array($e_rules)) {
                    foreach ($e_rules as $r) {
                        if (isset($r['status']) && $r['status'] === 'closed') {
                            $e_closed_periods[] = ['start' => $r['start'], 'end' => $r['end']];
                        }
                    }
                }

                $extras_rules[$e_id] = [
                    'post_type'      => get_post_type($e_id),
                    'base_price'     => get_post_meta($e_id, 'base_price', true) ?: 0,
                    'times'          => array_filter(array_map('trim', explode(',', $e_times_str))),
                    'avail_type'     => get_post_meta($e_id, 'availability_type', true) ?: 'fixed',
                    'custom_dates'   => array_filter(array_map('trim', explode(',', get_post_meta($e_id, 'custom_dates', true) ?: ''))),
                    'booked_dates'   => array_values($e_booked_dates),
                    'closed_periods' => $e_closed_periods
                ];
            }
        }

        ob_start();
        ?>
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
        <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
        <script src="https://npmcdn.com/flatpickr/dist/l10n/it.js"></script>

        <style>
            .civiti-horizontal-widget { background: #ffffff; padding: 25px; border-radius: 12px; box-shadow: 0 10px 30px rgba(0,0,0,0.06); border: 1px solid #eee; margin: 30px 0; font-family: sans-serif; }
            .civiti-form-row { display: flex; flex-wrap: wrap; gap: 15px; align-items: flex-end; }
            .civiti-input-group { flex: 1 1 140px; }
            .civiti-input-group label { display: block; font-size: 11px; text-transform: uppercase; font-weight: 800; color: #4b5563; margin-bottom: 6px; }
            .civiti-input-group input, .civiti-input-group select { width: 100%; padding: 0 12px; border: 1px solid #d1d5db; border-radius: 8px; height: 48px; background: #f9fafb; box-sizing: border-box; }
            .civiti-btn-prenota { flex: 0 0 200px; height: 48px; background-color: #0b6cff; color: #fff; border: none; font-size: 16px; font-weight: bold; border-radius: 8px; cursor: pointer; transition: background 0.3s; }
            .civiti-btn-prenota:hover { background-color: #0056b3; }
            .civiti-total-display { margin-top: 20px; text-align: right; font-size: 18px; font-weight: 600; color: #475569; }
            .civiti-total-price-val { font-size: 26px; font-weight: 900; color: #10b981; }
            .civiti-extras-container { margin-top: 25px; border-top: 1px solid #f1f5f9; padding-top: 20px; }
            .civiti-extra-wrapper { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 15px; margin-bottom: 12px; transition: 0.2s; }
            .civiti-extra-options { display: none; margin-top: 15px; padding-top: 15px; border-top: 1px dashed #cbd5e1; }
        </style>

        <div class="civiti-horizontal-widget">
            <form id="civiti-booking-form" method="POST">
                <input type="hidden" name="civiti_add_to_cart" value="1">
                <input type="hidden" name="product_id" value="<?php echo $post_id; ?>">
                
                <input type="hidden" id="civiti-is-nightly" value="<?php echo $is_nightly ? '1' : '0'; ?>">
                <input type="hidden" id="civiti-avail-type" value="<?php echo esc_attr($avail_type); ?>">
                <input type="hidden" id="civiti-custom-dates" value='<?php echo json_encode(array_values($custom_dates_arr)); ?>'>
                <input type="hidden" id="civiti-booked-dates" value='<?php echo json_encode(array_values($booked_dates)); ?>'>
                <input type="hidden" id="civiti-base-price" value="<?php echo $base_price; ?>">
                <input type="hidden" id="civiti-price-rules" value='<?php echo json_encode($price_rules); ?>'>
                <input type="hidden" id="civiti-extras-rules" value='<?php echo json_encode($extras_rules); ?>'>

                <div class="civiti-form-row">
                    <div class="civiti-input-group">
                        <label><?php echo $is_nightly ? 'Check-in' : 'Data'; ?></label>
                        <input type="text" id="civiti-checkin" name="start_date" required placeholder="Seleziona">
                    </div>

                    <?php if($is_nightly): ?>
                        <div class="civiti-input-group">
                            <label>Check-out</label>
                            <input type="text" id="civiti-checkout" name="end_date" required placeholder="Seleziona">
                        </div>
                    <?php elseif(!empty($available_times)): ?>
                        <div class="civiti-input-group">
                            <label>Orario</label>
                            <select name="booking_time" required>
                                <option value="">Scegli...</option>
                                <?php foreach($available_times as $time): ?>
                                    <option value="<?php echo esc_attr($time); ?>"><?php echo esc_html($time); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>

                    <div class="civiti-input-group" style="flex: 0 1 80px;">
                        <label>Adulti</label>
                        <input type="number" id="civiti-adults" name="adults" value="2" min="1">
                    </div>
                    <div class="civiti-input-group" style="flex: 0 1 80px;">
                        <label>Bambini</label>
                        <input type="number" id="civiti-children" name="children" value="0" min="0">
                    </div>
                    
                    <button type="submit" class="civiti-btn-prenota">🛒 Aggiungi al carrello</button>
                </div>

                <?php if (!empty($extras)): ?>
                <div class="civiti-extras-container" id="civiti-extras-container" style="display:none;">
                    <h3 style="font-size: 16px; font-weight: 800; margin-bottom: 15px;">Servizi Aggiuntivi:</h3>
                    <?php foreach ($extras as $extra): 
                        $e_id = $extra->ID;
                        $e_info = $extras_rules[$e_id];
                    ?>
                        <div class="civiti-extra-wrapper" id="civiti-extra-wrapper-<?php echo $e_id; ?>">
                            <label style="display:flex; align-items:center; cursor:pointer;">
                                <input type="checkbox" name="civiti_extras[]" value="<?php echo $e_id; ?>" class="civiti-extra-cb" style="margin-right:12px;">
                                <div style="flex-grow: 1;">
                                    <strong><?php echo esc_html($extra->post_title); ?></strong>
                                    <span style="color:#10b981; margin-left:10px;">+€<?php echo number_format($e_info['base_price'], 2, ',', '.'); ?></span>
                                </div>
                            </label>

                            <div class="civiti-extra-options" id="extra-options-<?php echo $e_id; ?>">
                                <div style="display:flex; gap:10px; flex-wrap:wrap;">
                                    <div style="flex:1;"><input type="text" name="civiti_extra_start[<?php echo $e_id; ?>]" id="extra-start-<?php echo $e_id; ?>" placeholder="Data"></div>
                                    
                                    <?php if($e_info['post_type'] === 'room'): ?>
                                        <div style="flex:1;"><input type="text" name="civiti_extra_end[<?php echo $e_id; ?>]" id="extra-end-<?php echo $e_id; ?>" placeholder="Check-out"></div>
                                    <?php elseif(!empty($e_info['times'])): ?>
                                        <div style="flex:1;">
                                            <select name="civiti_extra_time[<?php echo $e_id; ?>]">
                                                <option value="">Orario...</option>
                                                <?php foreach($e_info['times'] as $et): ?>
                                                    <option value="<?php echo esc_attr($et); ?>"><?php echo esc_html($et); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <div class="civiti-total-display">Totale: <span class="civiti-total-price-val">€<span id="civiti-total-price">0,00</span></span></div>
            </form>
        </div>

        <script>
        document.addEventListener('DOMContentLoaded', function() {
            const isNightly = document.getElementById('civiti-is-nightly')?.value === '1';
            const availType = document.getElementById('civiti-avail-type')?.value || 'fixed';
            const basePrice = parseFloat(document.getElementById('civiti-base-price')?.value || 0);
            const priceRules = JSON.parse(document.getElementById('civiti-price-rules')?.value || '[]');
            const extrasRules = JSON.parse(document.getElementById('civiti-extras-rules')?.value || '{}');
            const totalDisplay = document.getElementById('civiti-total-price');
            
            let customDates = [], bookedDates = [];
            try {
                customDates = JSON.parse(document.getElementById('civiti-custom-dates')?.value || '[]');
                bookedDates = JSON.parse(document.getElementById('civiti-booked-dates')?.value || '[]');
            } catch(e) {}

            // Funzione utile per formattare la data immune dai fusi orari
            function formatISODate(d) {
                let month = '' + (d.getMonth() + 1), day = '' + d.getDate(), year = d.getFullYear();
                if (month.length < 2) month = '0' + month;
                if (day.length < 2) day = '0' + day;
                return [year, month, day].join('-');
            }

            // --- FUNZIONE CHE NASCONDE GLI EXTRA NON DISPONIBILI ---
            function updateExtrasVisibility() {
                const mainStart = document.getElementById('civiti-checkin')._flatpickr?.selectedDates[0];
                const mainEnd = document.getElementById('civiti-checkout')?._flatpickr?.selectedDates[0];
                
                // Se non c'è una data, mostra gli extra normalmente
                if(!mainStart) {
                    document.getElementById('civiti-extras-container').style.display = 'block';
                    return;
                }

                // Genero l'array dei giorni selezionati dall'utente per la camera
                let selectedDays = [];
                let cur = new Date(mainStart);
                let end = mainEnd ? new Date(mainEnd) : new Date(mainStart);
                
                while(cur <= end) {
                    selectedDays.push(formatISODate(cur));
                    cur.setDate(cur.getDate() + 1);
                }

                let visibleCount = 0;

                // Controllo ogni singolo extra
                document.querySelectorAll('.civiti-extra-wrapper').forEach(wrapper => {
                    const cb = wrapper.querySelector('.civiti-extra-cb');
                    const eid = cb.value;
                    const rule = extrasRules[eid];
                    
                    let isAvailable = false;
                    let daysToCheck = [...selectedDays];

                    // 1. Rimuovo i giorni manualmente chiusi per l'extra
                    if (rule.closed_periods) {
                        daysToCheck = daysToCheck.filter(day => {
                            let isClosed = false;
                            rule.closed_periods.forEach(cp => {
                                if (day >= cp.start && day <= cp.end) isClosed = true;
                            });
                            return !isClosed;
                        });
                    }

                    // 2. Controllo disponibilità base (Whitelist/Blacklist)
                    if (daysToCheck.length > 0) {
                        const exAvail = rule.avail_type || 'fixed';
                        const exCustom = rule.custom_dates || [];
                        const exBooked = rule.booked_dates || [];

                        if (exAvail === 'fixed') {
                            const validCustom = exCustom.filter(d => !exBooked.includes(d));
                            const intersect = daysToCheck.filter(d => validCustom.includes(d));
                            if (intersect.length > 0) isAvailable = true;
                        } else {
                            const blocked = [...exCustom, ...exBooked];
                            const intersect = daysToCheck.filter(d => !blocked.includes(d));
                            if (intersect.length > 0) isAvailable = true;
                        }
                    }

                    // 3. Mostra/Nascondi
                    if (isAvailable) {
                        wrapper.style.display = 'block';
                        visibleCount++;
                    } else {
                        wrapper.style.display = 'none';
                        if (cb.checked) {
                            cb.checked = false;
                            document.getElementById('extra-options-' + eid).style.display = 'none';
                        }
                    }
                });

                // Se non c'è nessun extra visibile in quelle date, nascondi l'intero blocco
                document.getElementById('civiti-extras-container').style.display = visibleCount > 0 ? 'block' : 'none';
            }

            // --- CALCOLO TOTALE ---
            function calculateTotal() {
                if(!totalDisplay) return;
                let total = 0;
                const adults = parseInt(document.getElementById('civiti-adults').value) || 0;
                const children = parseInt(document.getElementById('civiti-children').value) || 0;
                const guests = adults + children;

                const mainStart = document.getElementById('civiti-checkin')._flatpickr?.selectedDates[0];
                const mainEnd = document.getElementById('civiti-checkout')?._flatpickr?.selectedDates[0];

                if(mainStart) {
                    if(isNightly && mainEnd) {
                        let d = new Date(mainStart);
                        while(d < mainEnd) {
                            let p = basePrice;
                            let dStr = formatISODate(d);
                            priceRules.forEach(r => { if(dStr >= r.start && dStr <= r.end) p = parseFloat(r.price); });
                            total += p;
                            d.setDate(d.getDate() + 1);
                        }
                    } else {
                        total = basePrice * guests;
                    }
                }

                document.querySelectorAll('.civiti-extra-cb:checked').forEach(cb => {
                    const eid = cb.value;
                    const rule = extrasRules[eid];
                    const eStart = document.getElementById('extra-start-' + eid)._flatpickr?.selectedDates[0];
                    const eEnd = document.getElementById('extra-end-' + eid)?._flatpickr?.selectedDates[0];

                    if(rule.post_type === 'room' && eStart && eEnd) {
                        let d = new Date(eStart);
                        while(d < eEnd) { total += parseFloat(rule.base_price); d.setDate(d.getDate() + 1); }
                    } else {
                        total += parseFloat(rule.base_price) * guests;
                    }
                });

                totalDisplay.textContent = total.toLocaleString('it-IT', { minimumFractionDigits: 2 });
            }

            // --- INIZIALIZZAZIONE CALENDARI PRINCIPALI ---
            let mainConf = { 
                locale: "it", dateFormat: "Y-m-d", altInput: true, altFormat: "d M Y", minDate: "today", disableMobile: true,
                onChange: function(selectedDates) {
                    if (isNightly && selectedDates.length > 0 && checkoutPicker) {
                        let minOut = new Date(selectedDates[0]); minOut.setDate(minOut.getDate() + 1);
                        checkoutPicker.set('minDate', minOut);
                    }
                    updateExtrasVisibility();
                    calculateTotal();
                }
            };
            if (availType === 'always') {
                mainConf.disable = [...bookedDates, ...customDates];
            } else {
                const whitelist = customDates.filter(d => !bookedDates.includes(d));
                mainConf.enable = whitelist.length > 0 ? whitelist : ["9999-12-31"];
            }
            flatpickr("#civiti-checkin", mainConf);

            let checkoutPicker = null;
            if (isNightly) {
                checkoutPicker = flatpickr("#civiti-checkout", { 
                    locale: "it", minDate: "today", altInput: true, altFormat: "d M Y", disableMobile: true, 
                    onChange: function() {
                        updateExtrasVisibility();
                        calculateTotal();
                    }
                });
            }

            // --- INIZIALIZZAZIONE CALENDARI EXTRA ---
            document.querySelectorAll('.civiti-extra-cb').forEach(cb => {
                const eid = cb.value;
                const rule = extrasRules[eid];
                const isRoom = rule.post_type === 'room';

                let exConf = { 
                    locale: "it", dateFormat: "Y-m-d", altInput: true, altFormat: "d M Y", minDate: "today", disableMobile: true,
                    onChange: function(dates) {
                        if(isRoom && dates.length > 0 && exOutPicker) {
                            let minOut = new Date(dates[0]); minOut.setDate(minOut.getDate() + 1);
                            exOutPicker.set('minDate', minOut);
                        }
                        calculateTotal();
                    }
                };

                const exAvail = rule.avail_type || 'fixed';
                const exCustom = rule.custom_dates || [];
                const exBooked = rule.booked_dates || [];
                const blocked = [...exCustom, ...exBooked];

                if (exAvail === 'always') {
                    exConf.disable = blocked;
                } else {
                    const exWhitelist = exCustom.filter(d => !exBooked.includes(d));
                    exConf.enable = exWhitelist.length > 0 ? exWhitelist : ["9999-12-31"];
                }

                flatpickr("#extra-start-" + eid, exConf);
                let exOutPicker = null;
                if(isRoom) exOutPicker = flatpickr("#extra-end-" + eid, { locale: "it", minDate: "today", altInput: true, altFormat: "d M Y", disableMobile: true, onChange: calculateTotal });

                cb.addEventListener('change', function() {
                    document.getElementById('extra-options-' + eid).style.display = this.checked ? 'block' : 'none';
                    calculateTotal();
                });
            });

            document.getElementById('civiti-adults').addEventListener('input', calculateTotal);
            document.getElementById('civiti-children').addEventListener('input', calculateTotal);

            // Eseguiamo il controllo iniziale nel caso i campi arrivino precompilati dalla ricerca
            setTimeout(() => { updateExtrasVisibility(); calculateTotal(); }, 500);
        });
        </script>
        <?php
        return ob_get_clean();
    }
}