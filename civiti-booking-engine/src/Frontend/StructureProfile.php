<?php
namespace Civiti\BookingEngine\Frontend;

class StructureProfile {

    public function hooks() {
        add_shortcode('civiti_structure_profile', [$this, 'render_profile']);
    }

    public function render_profile($atts) {
        // Possiamo passare l'ID via shortcode es. [civiti_structure_profile id="123"] 
        // oppure, se usato nella pagina singola del CPT "structure", prende in automatico l'ID corrente.
        $a = shortcode_atts(['id' => get_the_ID()], $atts);
        $structure_id = (int) $a['id'];

        if (!$structure_id || get_post_type($structure_id) !== 'structure') {
            return '<p>Errore: Impossibile caricare il profilo della struttura.</p>';
        }

        // 1. Dati Principali della Struttura
        $title = get_the_title($structure_id);
        $content = apply_filters('the_content', get_post_field('post_content', $structure_id));
        $thumbnail_url = get_the_post_thumbnail_url($structure_id, 'large') ?: 'https://via.placeholder.com/1200x500?text=Foto+Struttura';
        
        $address = get_post_meta($structure_id, 'address', true);
        $city = get_post_meta($structure_id, 'city', true);

        // 2. Query per trovare tutti i Prodotti (Camere, Tour, ecc.) collegati a QUESTA Struttura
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

        ob_start();
        ?>
        <style>
            /* Stili della Vetrina */
            .civiti-profile-hero { position: relative; height: 400px; border-radius: 16px; overflow: hidden; margin-bottom: 30px; box-shadow: 0 10px 25px rgba(0,0,0,0.1); }
            .civiti-profile-hero img { width: 100%; height: 100%; object-fit: cover; }
            .civiti-profile-overlay { position: absolute; inset: 0; background: linear-gradient(to top, rgba(17,24,39,0.9) 0%, rgba(17,24,39,0.1) 100%); display: flex; flex-direction: column; justify-content: flex-end; padding: 40px; }
            .civiti-profile-title { color: #fff; font-size: 36px; margin: 0 0 10px 0; font-weight: 800; }
            .civiti-profile-meta { color: #d1d5db; font-size: 16px; display: flex; gap: 15px; align-items: center; }
            
            .civiti-profile-body { display: grid; grid-template-columns: 2fr 1fr; gap: 40px; margin-bottom: 50px; }
            @media (max-width: 768px) { .civiti-profile-body { grid-template-columns: 1fr; } }
            
            .civiti-profile-content { color: #4b5563; line-height: 1.7; font-size: 16px; }
            
            .civiti-section-title { font-size: 24px; font-weight: 800; color: #111827; margin: 0 0 20px 0; padding-bottom: 15px; border-bottom: 2px solid #f3f4f6; }
            
            /* Stili della Griglia Prodotti */
            .civiti-products-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap: 25px; }
            .civiti-prod-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; overflow: hidden; display: flex; flex-direction: column; transition: transform 0.2s, box-shadow 0.2s; }
            .civiti-prod-card:hover { transform: translateY(-4px); box-shadow: 0 15px 30px rgba(0,0,0,0.08); }
            .civiti-prod-img { height: 220px; overflow: hidden; position: relative; }
            .civiti-prod-img img { width: 100%; height: 100%; object-fit: cover; }
            .civiti-prod-type-badge { position: absolute; top: 15px; left: 15px; background: rgba(11,108,255,0.9); color: #fff; padding: 4px 12px; border-radius: 20px; font-size: 12px; font-weight: 700; text-transform: uppercase; }
            
            .civiti-prod-info { padding: 20px; flex: 1; display: flex; flex-direction: column; }
            .civiti-prod-title { font-size: 18px; font-weight: 700; color: #111827; margin: 0 0 10px 0; }
            .civiti-prod-desc { color: #6b7280; font-size: 14px; margin-bottom: 20px; flex: 1; }
            
            .civiti-prod-footer { display: flex; justify-content: space-between; align-items: center; border-top: 1px solid #f3f4f6; padding-top: 15px; }
            .civiti-prod-price { font-size: 18px; font-weight: 800; color: #10b981; }
            .civiti-prod-price span { font-size: 12px; font-weight: normal; color: #6b7280; }
            .civiti-btn-outline { background: transparent; border: 2px solid #0b6cff; color: #0b6cff; padding: 8px 16px; border-radius: 8px; font-weight: 600; text-decoration: none; transition: 0.2s; }
            .civiti-btn-outline:hover { background: #0b6cff; color: #fff; }
        </style>

        <div class="civiti-structure-profile">
            
            <div class="civiti-profile-hero">
                <img src="<?php echo esc_url($thumbnail_url); ?>" alt="<?php echo esc_attr($title); ?>">
                <div class="civiti-profile-overlay">
                    <h1 class="civiti-profile-title"><?php echo esc_html($title); ?></h1>
                    <div class="civiti-profile-meta">
                        <?php if ($city): ?>
                            <span>📍 <?php echo esc_html($city); ?></span>
                        <?php endif; ?>
                        <?php if ($address): ?>
                            <span>🏠 <?php echo esc_html($address); ?></span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="civiti-profile-body">
                <div class="civiti-profile-content">
                    <?php echo $content; ?>
                </div>
                
                <div style="background: #f9fafb; padding: 25px; border-radius: 12px; border: 1px solid #e5e7eb;">
                    <h3 style="margin-top:0;">Informazioni</h3>
                    <p><strong>Località:</strong><br><?php echo esc_html($city ?: 'N/D'); ?></p>
                    <p><strong>Indirizzo:</strong><br><?php echo esc_html($address ?: 'N/D'); ?></p>
                </div>
            </div>

            <div class="civiti-profile-products">
                <h2 class="civiti-section-title">Le nostre proposte</h2>
                
                <?php if ($products_query->have_posts()): ?>
                    <div class="civiti-products-grid">
                        <?php 
                        while ($products_query->have_posts()): 
                            $products_query->the_post();
                            $p_id = get_the_ID();
                            $p_type = get_post_type();
                            $base_price = get_post_meta($p_id, 'base_price', true) ?: 0;
                            $p_image = get_the_post_thumbnail_url($p_id, 'medium_large') ?: 'https://via.placeholder.com/600x400';
                            
                            $type_label = get_post_type_object($p_type)->labels->singular_name;
                        ?>
                            <div class="civiti-prod-card">
                                <a href="<?php the_permalink(); ?>" class="civiti-prod-img">
                                    <span class="civiti-prod-type-badge"><?php echo esc_html($type_label); ?></span>
                                    <img src="<?php echo esc_url($p_image); ?>" alt="<?php the_title_attribute(); ?>">
                                </a>
                                <div class="civiti-prod-info">
                                    <h3 class="civiti-prod-title">
                                        <a href="<?php the_permalink(); ?>" style="color:inherit; text-decoration:none;"><?php the_title(); ?></a>
                                    </h3>
                                    <div class="civiti-prod-desc">
                                        <?php echo wp_trim_words(get_the_excerpt(), 15); ?>
                                    </div>
                                    <div class="civiti-prod-footer">
                                        <div class="civiti-prod-price">
                                            Da €<?php echo number_format((float)$base_price, 2, ',', '.'); ?>
                                            <span>/<?php echo ($p_type === 'room') ? 'notte' : 'persona'; ?></span>
                                        </div>
                                        <a href="<?php the_permalink(); ?>" class="civiti-btn-outline">Scopri</a>
                                    </div>
                                </div>
                            </div>
                        <?php endwhile; ?> 
                    </div>
                <?php else: ?>
                    <div style="padding: 20px; background: #fff8f1; border: 1px solid #fed7aa; color: #ea580c; border-radius: 8px;">
                        Questa struttura non ha ancora pubblicato le sue disponibilità.
                    </div>
                <?php endif; wp_reset_postdata(); ?>

            </div>

        </div>
        <?php
        return ob_get_clean();
    }
}