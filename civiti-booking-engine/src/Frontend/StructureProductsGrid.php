<?php
namespace Civiti\BookingEngine\Frontend;

class StructureProductsGrid {

    public function hooks() {
        add_shortcode('civiti_structure_products', [$this, 'render_grid']);
    }

    public function render_grid($atts) {
        $a = shortcode_atts(['id' => 0], $atts);
        $structure_id = (int) $a['id'];

        if (!$structure_id) {
            return '<p style="color:red;">Errore: Nessun ID struttura fornito allo shortcode.</p>';
        }

        // Recuperiamo tutti i prodotti legati a questa struttura
        $products_query = new \WP_Query([
            'post_type'      => ['room', 'tour', 'event', 'cooking_class', 'diving', 'wellness', 'trekking'],
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'meta_query'     => [
                [
                    'key'     => 'structure_id',
                    'value'   => $structure_id,
                    'compare' => '='
                ]
            ]
        ]);

        if (!$products_query->have_posts()) {
            return '<div style="padding: 20px; background: #fff8f1; border: 1px solid #fed7aa; color: #ea580c; border-radius: 8px; text-align:center;">Al momento non ci sono biglietti o attività prenotabili online.</div>';
        }

        ob_start();
        ?>
        <style>
            .civiti-grid-inline { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 25px; }
            .civiti-prod-card-inline { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; overflow: hidden; display: flex; flex-direction: column; transition: transform 0.2s, box-shadow 0.2s; }
            .civiti-prod-card-inline:hover { transform: translateY(-4px); box-shadow: 0 15px 30px rgba(0,0,0,0.08); border-color:#cbd5e1; }
            .civiti-prod-img-inline { height: 200px; overflow: hidden; position: relative; display: block; }
            .civiti-prod-img-inline img { width: 100%; height: 100%; object-fit: cover; transition: transform 0.3s; }
            .civiti-prod-card-inline:hover .civiti-prod-img-inline img { transform: scale(1.05); }
            .civiti-badge-inline { position: absolute; top: 15px; left: 15px; background: rgba(46,125,50,0.95); color: #fff; padding: 4px 12px; border-radius: 20px; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; }
            
            .civiti-info-inline { padding: 20px; flex: 1; display: flex; flex-direction: column; text-align: left; }
            .civiti-title-inline { font-size: 18px; font-weight: 700; color: #0f172a; margin: 0 0 10px 0; }
            .civiti-desc-inline { color: #64748b; font-size: 14px; margin-bottom: 20px; flex: 1; line-height: 1.5; }
            
            .civiti-footer-inline { display: flex; justify-content: space-between; align-items: center; border-top: 1px solid #f1f5f9; padding-top: 15px; }
            .civiti-price-inline { font-size: 18px; font-weight: 800; color: #15803d; }
            .civiti-price-inline span { font-size: 12px; font-weight: normal; color: #64748b; }
            .civiti-btn-inline { background: #f8fafc; border: 1px solid #cbd5e1; color: #334155; padding: 8px 16px; border-radius: 6px; font-weight: 600; font-size: 14px; text-decoration: none; transition: 0.2s; }
            .civiti-prod-card-inline:hover .civiti-btn-inline { background: #2e7d32; color: #fff; border-color: #2e7d32; }
        </style>

        <div class="civiti-grid-inline">
            <?php 
            while ($products_query->have_posts()): 
                $products_query->the_post();
                $p_id = get_the_ID();
                $p_type = get_post_type();
                $base_price = get_post_meta($p_id, 'base_price', true) ?: 0;
                $p_image = get_the_post_thumbnail_url($p_id, 'medium_large') ?: 'https://via.placeholder.com/600x400?text=Immagine';
                
                $type_label = get_post_type_object($p_type)->labels->singular_name;
            ?>
                <div class="civiti-prod-card-inline">
                    <a href="<?php the_permalink(); ?>" class="civiti-prod-img-inline">
                        <span class="civiti-badge-inline"><?php echo esc_html($type_label); ?></span>
                        <img src="<?php echo esc_url($p_image); ?>" alt="<?php the_title_attribute(); ?>" loading="lazy">
                    </a>
                    <div class="civiti-info-inline">
                        <h3 class="civiti-title-inline">
                            <a href="<?php the_permalink(); ?>" style="color:inherit; text-decoration:none;"><?php the_title(); ?></a>
                        </h3>
                        <div class="civiti-desc-inline">
                            <?php echo wp_trim_words(get_the_excerpt(), 15); ?>
                        </div>
                        <div class="civiti-footer-inline">
                            <div class="civiti-price-inline">
                                Da €<?php echo number_format((float)$base_price, 2, ',', '.'); ?>
                                <span>/<?php echo ($p_type === 'room') ? 'notte' : 'persona'; ?></span>
                            </div>
                            <a href="<?php the_permalink(); ?>" class="civiti-btn-inline">Prenota</a>
                        </div>
                    </div>
                </div>
            <?php endwhile; wp_reset_postdata(); ?>
        </div>
        <?php
        return ob_get_clean();
    }
}