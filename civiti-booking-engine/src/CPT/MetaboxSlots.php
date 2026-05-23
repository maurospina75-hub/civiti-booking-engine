<?php
namespace Civiti\BookingEngine\CPT;

class MetaboxSlots {

    public function hooks(): void {
        add_action('add_meta_boxes', [$this, 'register_box']);
        add_action('save_post_tour', [$this, 'save'], 10, 2);
        add_action('save_post_cooking_class', [$this, 'save'], 10, 2);
    }

    public function register_box(): void {
        foreach (['tour','cooking_class'] as $pt) {
            add_meta_box(
                'civiti_slots_box',
                'Slot orari (Date, Orari, Capienza)',
                [$this, 'render'],
                $pt,
                'normal',
                'default'
            );
        }
    }

    public function render(\WP_Post $post): void {
        global $wpdb;
        wp_nonce_field('civiti_slots_nonce', 'civiti_slots_nonce');

        $table = $wpdb->prefix.'civiti_slots';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, slot_date, slot_time, capacity, booked FROM {$table} WHERE product_id=%d ORDER BY slot_date ASC, slot_time ASC",
            $post->ID
        ), ARRAY_A);
        ?>
        <style>
          .civiti-table{width:100%;border-collapse:collapse;margin:8px 0}
          .civiti-table th,.civiti-table td{border:1px solid #e5e7eb;padding:6px}
          .civiti-flex{display:flex;gap:8px;flex-wrap:wrap;margin:6px 0}
        </style>

        <div class="civiti-flex">
          <div><label><strong>Data</strong><br><input type="date" id="slot_date"></label></div>
          <div><label><strong>Ora</strong><br><input type="time" id="slot_time" step="900" value="10:00"></label></div>
          <div><label><strong>Capienza</strong><br><input type="number" id="slot_capacity" min="1" value="10"></label></div>
          <div style="align-self:end"><button type="button" class="button" id="slot_add">Aggiungi slot</button></div>
        </div>

        <table class="civiti-table" id="slot_table">
          <thead><tr><th>Data</th><th>Ora</th><th>Capienza</th><th>Prenotati</th><th>Azioni</th></tr></thead>
          <tbody>
          <?php if($rows): foreach($rows as $r): ?>
            <tr>
              <td><input type="date" name="civiti_slot_date[]" value="<?php echo esc_attr($r['slot_date']); ?>"></td>
              <td><input type="time" name="civiti_slot_time[]" value="<?php echo esc_attr(substr($r['slot_time'],0,5)); ?>"></td>
              <td><input type="number" name="civiti_slot_capacity[]" min="1" value="<?php echo esc_attr($r['capacity']); ?>"></td>
              <td><input type="number" name="civiti_slot_booked[]" min="0" value="<?php echo esc_attr($r['booked']); ?>"></td>
              <td><button type="button" class="button link-delete">Rimuovi</button></td>
            </tr>
          <?php endforeach; endif; ?>
          </tbody>
        </table>

        <script>
        (function(){
          const addBtn = document.getElementById('slot_add');
          const tbl = document.getElementById('slot_table').querySelector('tbody');
          addBtn?.addEventListener('click', ()=>{
            const d = document.getElementById('slot_date').value;
            const t = document.getElementById('slot_time').value || '10:00';
            const c = document.getElementById('slot_capacity').value || 10;
            if(!d){ alert('Seleziona una data'); return; }
            const tr = document.createElement('tr');
            tr.innerHTML = `
              <td><input type="date" name="civiti_slot_date[]" value="${d}"></td>
              <td><input type="time" name="civiti_slot_time[]" value="${t}"></td>
              <td><input type="number" name="civiti_slot_capacity[]" min="1" value="${c}"></td>
              <td><input type="number" name="civiti_slot_booked[]" min="0" value="0"></td>
              <td><button type="button" class="button link-delete">Rimuovi</button></td>
            `;
            tbl.appendChild(tr);
          });
          document.addEventListener('click', (e)=>{
            if(e.target && e.target.classList.contains('link-delete')){
              e.target.closest('tr').remove();
            }
          });
        })();
        </script>
        <?php
    }

    public function save(int $post_id, \WP_Post $post): void {
        if (!isset($_POST['civiti_slots_nonce']) || !wp_verify_nonce($_POST['civiti_slots_nonce'], 'civiti_slots_nonce')) return;
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
        if (!in_array($post->post_type, ['tour','cooking_class'], true)) return;

        global $wpdb;
        $table = $wpdb->prefix.'civiti_slots';
        $wpdb->delete($table, ['product_id' => $post_id], ['%d']);

        $dates    = $_POST['civiti_slot_date']     ?? [];
        $times    = $_POST['civiti_slot_time']     ?? [];
        $capacity = $_POST['civiti_slot_capacity'] ?? [];
        $booked   = $_POST['civiti_slot_booked']   ?? [];

        foreach ($dates as $i => $d) {
            $date  = sanitize_text_field($d);
            if (!$date) continue;
            $time  = sanitize_text_field($times[$i] ?? '10:00');
            $cap   = (int)($capacity[$i] ?? 10);
            $book  = (int)($booked[$i]   ?? 0);
            $wpdb->insert($table, [
                'product_id'   => $post_id,
                'structure_id' => (int) get_post_meta($post_id, 'structure_id', true),
                'slot_date'    => $date,
                'slot_time'    => $time,
                'capacity'     => max(1,$cap),
                'booked'       => max(0,$book),
            ], ['%d','%d','%s','%s','%d','%d']);
        }
    }
}