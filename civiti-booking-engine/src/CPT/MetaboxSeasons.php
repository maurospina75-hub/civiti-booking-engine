<?php
namespace Civiti\BookingEngine\CPT;

/**
 * Memorizza regole stagionali come meta JSON:
 * _season_rules = [
 *   ['from'=>'2026-06-01','to'=>'2026-08-31','price'=>129.00], // override per notte
 *   ['from'=>'2026-12-20','to'=>'2027-01-07','multiplier'=>1.2] // moltiplicatore sul base_price
 * ]
 */
class MetaboxSeasons {

    public function hooks(): void {
        add_action('add_meta_boxes', [$this, 'register_box']);
        add_action('save_post_room', [$this, 'save'], 10, 2);
    }

    public function register_box(): void {
        add_meta_box(
            'civiti_seasons_box',
            'Tariffe stagionali (Camere)',
            [$this, 'render'],
            'room',
            'side',
            'default'
        );
    }

    public function render(\WP_Post $post): void {
        wp_nonce_field('civiti_seasons_nonce', 'civiti_seasons_nonce');

        $rules = get_post_meta($post->ID, '_season_rules', true);
        $rules = is_array($rules) ? $rules : [];
        ?>
        <style>
          .civiti-seasons table{width:100%;border-collapse:collapse}
          .civiti-seasons th,.civiti-seasons td{border:1px solid #e5e7eb;padding:6px}
          .civiti-seasons input{width:100%}
        </style>

        <div class="civiti-seasons">
          <table id="seasons_tbl">
            <thead><tr><th>Dal</th><th>Al</th><th>Prezzo/Notte (€)</th><th>Moltiplicatore</th><th></th></tr></thead>
            <tbody>
              <?php foreach($rules as $r): ?>
                <tr>
                  <td><input type="date" name="season_from[]" value="<?php echo esc_attr($r['from'] ?? ''); ?>"></td>
                  <td><input type="date" name="season_to[]"   value="<?php echo esc_attr($r['to']   ?? ''); ?>"></td>
                  <td><input type="number" step="0.01" name="season_price[]" value="<?php echo esc_attr($r['price'] ?? ''); ?>"></td>
                  <td><input type="number" step="0.01" name="season_multiplier[]" value="<?php echo esc_attr($r['multiplier'] ?? ''); ?>"></td>
                  <td><button type="button" class="button link-delete">✕</button></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>

          <p><button type="button" class="button" id="season_add">Aggiungi regola</button></p>
        </div>

        <script>
        (function(){
          const tbl = document.getElementById('seasons_tbl').querySelector('tbody');
          document.getElementById('season_add')?.addEventListener('click', ()=>{
            const tr = document.createElement('tr');
            tr.innerHTML = `
              <td><input type="date" name="season_from[]"></td>
              <td><input type="date" name="season_to[]"></td>
              <td><input type="number" step="0.01" name="season_price[]"></td>
              <td><input type="number" step="0.01" name="season_multiplier[]"></td>
              <td><button type="button" class="button link-delete">✕</button></td>`;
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
        if (!isset($_POST['civiti_seasons_nonce']) || !wp_verify_nonce($_POST['civiti_seasons_nonce'], 'civiti_seasons_nonce')) return;
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
        if ($post->post_type !== 'room') return;

        $froms = $_POST['season_from'] ?? [];
        $tos   = $_POST['season_to']   ?? [];
        $prices= $_POST['season_price'] ?? [];
        $mults = $_POST['season_multiplier'] ?? [];

        $rules = [];
        foreach ($froms as $i => $f) {
            $from = sanitize_text_field($f);
            $to   = sanitize_text_field($tos[$i] ?? '');
            $p    = trim((string)($prices[$i] ?? ''));
            $m    = trim((string)($mults[$i]  ?? ''));
            if (!$from || !$to) continue;

            $rule = ['from'=>$from,'to'=>$to];
            if ($p !== '') { $rule['price'] = (float)$p; }
            if ($m !== '') { $rule['multiplier'] = (float)$m; }
            $rules[] = $rule;
        }
        update_post_meta($post_id, '_season_rules', $rules);
    }
}