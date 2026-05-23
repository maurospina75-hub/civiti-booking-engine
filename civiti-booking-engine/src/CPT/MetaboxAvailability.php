<?php
namespace Civiti\BookingEngine\CPT;

class MetaboxAvailability {

    public function hooks(): void {
        add_action('add_meta_boxes', [$this, 'register_box']);
        add_action('save_post_room', [$this, 'save'], 10, 2);
    }

    public function register_box(): void {
        add_meta_box(
            'civiti_room_availability',
            'Disponibilità giornaliere (Camere)',
            [$this, 'render'],
            'room',
            'normal',
            'default'
        );
    }

    public function render(\WP_Post $post): void {
        global $wpdb;
        wp_nonce_field('civiti_room_avl_nonce', 'civiti_room_avl_nonce');

        $table = $wpdb->prefix.'civiti_availability';
        $rows  = $wpdb->get_results($wpdb->prepare(
            "SELECT id, date, total, booked FROM {$table} WHERE product_id=%d ORDER BY date ASC",
            $post->ID
        ), ARRAY_A);

        ?>
        <style>
          .civiti-table{width:100%;border-collapse:collapse;margin:8px 0}
          .civiti-table th,.civiti-table td{border:1px solid #e5e7eb;padding:6px;text-align:left}
          .civiti-flex{display:flex;gap:8px;flex-wrap:wrap;margin:6px 0}
          .civiti-flex input{min-width:140px}
        </style>

        <div class="civiti-flex">
          <div>
            <label><strong>Data</strong><br>
              <input type="date" id="av_date">
            </label>
          </div>
          <div>
            <label><strong>Totale camere</strong><br>
              <input type="number" id="av_total" min="0" value="0">
            </label>
          </div>
          <div>
            <label><strong>Occupate</strong><br>
              <input type="number" id="av_booked" min="0" value="0">
            </label>
          </div>
          <div style="align-self:end">
            <button type="button" class="button" id="av_add">Aggiungi giorno</button>
          </div>
        </div>

        <table class="civiti-table" id="av_table">
          <thead><tr>
            <th>Data</th><th>Totale</th><th>Occupate</th><th>Azioni</th>
          </tr></thead>
          <tbody>
          <?php if($rows): foreach($rows as $r): ?>
            <tr>
              <td>
                <input type="date" name="civiti_av_date[]" value="<?php echo esc_attr($r['date']); ?>">
              </td>
              <td><input type="number" name="civiti_av_total[]" min="0" value="<?php echo esc_attr($r['total']); ?>"></td>
              <td><input type="number" name="civiti_av_booked[]" min="0" value="<?php echo esc_attr($r['booked']); ?>"></td>
              <td><button type="button" class="button link-delete">Rimuovi</button></td>
            </tr>
          <?php endforeach; endif; ?>
          </tbody>
        </table>

        <script>
        (function(){
          const addBtn = document.getElementById('av_add');
          const tbl = document.getElementById('av_table').querySelector('tbody');
          addBtn?.addEventListener('click', ()=>{
            const d = document.getElementById('av_date').value;
            const t = document.getElementById('av_total').value || 0;
            const b = document.getElementById('av_booked').value || 0;
            if(!d){ alert('Seleziona una data'); return; }
            const tr = document.createElement('tr');
            tr.innerHTML = `
              <td><input type="date" name="civiti_av_date[]" value="${d}"></td>
              <td><input type="number" name="civiti_av_total[]" min="0" value="${t}"></td>
              <td><input type="number" name="civiti_av_booked[]" min="0" value="${b}"></td>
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
        if (!isset($_POST['civiti_room_avl_nonce']) || !wp_verify_nonce($_POST['civiti_room_avl_nonce'], 'civiti_room_avl_nonce')) return;
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
        if ($post->post_type !== 'room') return;

        global $wpdb;
        $table = $wpdb->prefix.'civiti_availability';

        // Svuota le righe esistenti per il prodotto e reinserisci (approccio semplice e robusto)
        $wpdb->delete($table, ['product_id' => $post_id], ['%d']);

        $dates   = $_POST['civiti_av_date']   ?? [];
        $totals  = $_POST['civiti_av_total']  ?? [];
        $bookeds = $_POST['civiti_av_booked'] ?? [];

        foreach ($dates as $i => $d) {
            $date = sanitize_text_field($d);
            if (!$date) continue;
            $total  = isset($totals[$i])  ? (int)$totals[$i]  : 0;
            $booked = isset($bookeds[$i]) ? (int)$bookeds[$i] : 0;
            $wpdb->insert($table, [
                'product_id'   => $post_id,
                'structure_id' => (int) get_post_meta($post_id, 'structure_id', true),
                'date'         => $date,
                'total'        => max(0,$total),
                'booked'       => max(0,$booked)
            ], ['%d','%d','%s','%d','%d']);
        }
    }
}