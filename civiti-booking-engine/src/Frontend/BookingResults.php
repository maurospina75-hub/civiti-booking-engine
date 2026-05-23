<?php
namespace Civiti\BookingEngine\Frontend;

use Civiti\BookingEngine\Booking\SearchService;

class BookingResults {

    public function hooks() {
        add_shortcode('civiti_booking_results', [$this, 'render_results']);
    }

    public function render_results() {
        // 1. Recuperiamo i dati passati nell'URL
        $start_date   = isset($_GET['start_date']) ? sanitize_text_field($_GET['start_date']) : '';
        $end_date     = isset($_GET['end_date']) ? sanitize_text_field($_GET['end_date']) : '';
        $adults       = isset($_GET['adults']) ? intval($_GET['adults']) : 2;
        $children     = isset($_GET['children']) ? intval($_GET['children']) : 0;
        $product_type = isset($_GET['product_type']) ? sanitize_text_field($_GET['product_type']) : '';
        $structure_id = isset($_GET['structure_id']) ? intval($_GET['structure_id']) : '';

        // Se mancano le date, mostriamo un avviso amichevole
        if (empty($start_date) || empty($end_date)) {
            return '<div style="padding:20px; background:#fff; border-radius:8px; border-left:4px solid #f59e0b; box-shadow:0 1px 3px rgba(0,0,0,0.1);">
                        <h3>Inizia la tua ricerca</h3>
                        <p>Usa il modulo di ricerca per inserire le date del tuo soggiorno e scoprire le disponibilità.</p>
                    </div>';
        }

        // 2. Chiamata al SearchService
        $search_service = new \Civiti\BookingEngine\Booking\SearchService();
        $available_products = $search_service->search([
            'start_date'   => $start_date,
            'end_date'     => $end_date,
            'adults'       => $adults,
            'children'     => $children,
            'product_type' => $product_type,
            'structure_id' => $structure_id
        ]);

        $available_ids = array_column($available_products, 'id');

        // 3. INIZIO OUTPUT HTML
        ob_start();
        
        // --- FEEDBACK DELLA RICERCA (Il nuovo header che dialoga) ---
        $dt_start = \DateTime::createFromFormat('d/m/Y', $start_date);
        $dt_end   = \DateTime::createFromFormat('d/m/Y', $end_date);
        $display_start = $dt_start ? $dt_start->format('d/m/Y') : $start_date;
        $display_end   = $dt_end ? $dt_end->format('d/m/Y') : $end_date;

        echo '<div class="civiti-search-feedback" style="background:#f8fafc; padding:20px; border-radius:12px; margin-bottom:30px; border:1px solid #e2e8f0;">';
        echo '<div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:15px;">';
        echo '<div>';
        echo '<h2 style="margin:0; font-size:1.5rem; color:#1a4d8f;">Risultati della ricerca</h2>';
        echo '<p style="margin:5px 0 0; color:#64748b;">';
        echo '📅 <strong>' . esc_html($display_start) . ' - ' . esc_html($display_end) . '</strong> | ';
        echo '👥 <strong>' . ($adults + $children) . ' Ospiti</strong>';
        if(!empty($structure_id)) echo ' | 🏨 <em>Struttura specifica</em>';
        echo '</p>';
        echo '</div>';
        
        // CORREZIONE QUI: Ora punta alla Home Page
        echo '<a href="' . esc_url(home_url('/')) . '" style="font-size:0.9rem; color:#ef4444; text-decoration:none;">✕ Nuova ricerca</a>';
        
        echo '</div>';
        echo '</div>';

        // --- CONTROLLO DISPONIBILITÀ ---
        if (empty($available_ids)) {
            echo '<div style="padding:20px; background:#fff; border-radius:8px; border-left:4px solid #ef4444;">Nessuna disponibilità trovata per queste date. Prova a cambiare periodo o a ridurre il numero di ospiti!</div>';
            
            // Inseriamo comunque il JS per ripopolare il form anche se non ci sono risultati
            $this->print_sync_script();
            return ob_get_clean();
        }

        // --- QUERY E GRIGLIA PRODOTTI ---
        $args = [
            'post_type'      => empty($product_type) ? ['room', 'tour', 'event', 'cooking_class', 'diving', 'wellness', 'trekking'] : (is_string($product_type) ? explode(',', $product_type) : $product_type),
            'posts_per_page' => -1,
            'post_status'    => 'publish',
            'post__in'       => $available_ids,
            'orderby'        => 'post__in'
        ];

        $products = new \WP_Query($args);

        echo '<div class="civiti-results-grid" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 20px;">';

        while ($products->have_posts()) {
            $products->the_post();
            $product_id = get_the_ID();
            
            $product_url = add_query_arg([
                'start_date' => $start_date,
                'end_date'   => $end_date,
                'adults'     => $adults,
                'children'   => $children
            ], get_permalink());

            $price = get_post_meta($product_id, 'base_price', true) ?: 'N/D';
            $image = get_the_post_thumbnail_url($product_id, 'medium_large') ?: 'https://via.placeholder.com/600x400?text=Nessuna+Foto';

            ?>
            <div class="civiti-card" style="text-align: left; display: flex; flex-direction: column;">
                <a href="<?php echo esc_url($product_url); ?>" style="display: block; height: 200px; overflow: hidden; border-radius: 8px 8px 0 0;">
                    <img src="<?php echo esc_url($image); ?>" alt="<?php the_title_attribute(); ?>" style="margin-bottom: 0; border-radius: 0;">
                </a>
                
                <div style="padding: 15px; flex: 1; display: flex; flex-direction: column;">
                    <div style="font-size: 12px; font-weight: bold; color: #1a4d8f; text-transform: uppercase; margin-bottom: 5px;">
                        <?php echo get_post_type_object(get_post_type())->labels->singular_name; ?>
                    </div>
                    
                    <h3 style="margin: 0 0 10px 0; font-size: 18px;">
                        <a href="<?php echo esc_url($product_url); ?>" style="color: #111827; text-decoration: none;"><?php the_title(); ?></a>
                    </h3>
                    
                    <p style="color: #6b7280; font-size: 14px; line-height: 1.5; flex: 1; margin: 0 0 15px 0;">
                        <?php echo wp_trim_words(get_the_excerpt(), 15); ?>
                    </p>
                    
                    <div style="display: flex; justify-content: space-between; align-items: center; border-top: 1px solid #f3f4f6; padding-top: 15px;">
                        <div style="font-size: 18px; font-weight: bold; color: #111827;">
                            <?php echo $price !== 'N/D' ? 'Da €' . number_format((float)$price, 2, ',', '.') : 'Su richiesta'; ?>
                        </div>
                        
                        <a href="<?php echo esc_url($product_url); ?>" class="civiti-btn civiti-btn-primary" style="padding: 8px 16px; font-size: 14px;">
                            Scopri
                        </a>
                    </div>
                </div>
            </div>
            <?php
        }
        
        echo '</div>'; 
        wp_reset_postdata();

        // --- INSERIMENTO DEL JAVASCRIPT ---
        $this->print_sync_script();

        return ob_get_clean();
    }

    // Nuova funzione helper per stampare lo script in modo pulito
    private function print_sync_script() {
        ?>
        <script>
        document.addEventListener('DOMContentLoaded', function() {
            const params = new URLSearchParams(window.location.search);
            const fields = {
                'start_date': params.get('start_date'),
                'end_date': params.get('end_date'),
                'adults': params.get('adults'),
                'children': params.get('children'),
                'structure_id': params.get('structure_id'),
                'product_type': params.get('product_type')
            };

            for (const [name, value] of Object.entries(fields)) {
                if (value) {
                    const inputs = document.querySelectorAll(`[name="${name}"]`);
                    inputs.forEach(input => {
                        input.value = value;
                    });
                }
            }
        });
        </script>
        <?php
    }
}