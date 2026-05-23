<?php
namespace Civiti\BookingEngine\Frontend;

class StructuresList {

    public function hooks() {
        add_shortcode('civiti_structures', [$this, 'render_list']);
    }

    public function render_list($atts) {
        $a = shortcode_atts([
            'limit'   => -1, // -1 mostra tutte, oppure puoi mettere 12 per paginare
            'columns' => 3   // Numero di colonne di default su desktop
        ], $atts);

        $query_args = [
            'post_type'      => 'structure',
            'post_status'    => 'publish',
            'posts_per_page' => intval($a['limit']),
            'orderby'        => 'title',
            'order'          => 'ASC'
        ];

        $structures = new \WP_Query($query_args);

        if (!$structures->have_posts()) {
            return '<div style="padding: 20px; background: #f8fafc; border: 1px solid #e2e8f0; color: #475569; border-radius: 8px;">Nessuna struttura trovata al momento.</div>';
        }

        // Calcolo larghezza minima colonna per il CSS Grid
        $min_width = $a['columns'] == 4 ? '250px' : ($a['columns'] == 2 ? '400px' : '320px');

        ob_start();
        ?>
        <style>
            /* Stile "Kadence Vibe" per la griglia delle Strutture */
            .civiti-structures-grid {
                display: grid;
                grid-template-columns: repeat(auto-fill, minmax(<?php echo $min_width; ?>, 1fr));
                gap: 30px;
                margin: 20px 0;
                font-family: inherit; /* Eredita dal tema Kadence */
            }

            .civiti-structure-card {
                background: #ffffff;
                border-radius: 10px; /* Arrotondamento morbido */
                box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05), 0 2px 4px -1px rgba(0, 0, 0, 0.03);
                border: 1px solid rgba(0,0,0,0.03);
                overflow: hidden;
                display: flex;
                flex-direction: column;
                transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1), box-shadow 0.3s cubic-bezier(0.4, 0, 0.2, 1);
                text-decoration: none; /* Rimuove sottolineature se il tema le forza */
            }

            /* L'effetto Hover in stile Kadence */
            .civiti-structure-card:hover {
                transform: translateY(-5px);
                box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
            }

            .civiti-structure-image {
                position: relative;
                height: 240px;
                overflow: hidden;
                background: #f1f5f9;
            }

            .civiti-structure-image img {
                width: 100%;
                height: 100%;
                object-fit: cover;
                transition: transform 0.5s ease;
            }

            .civiti-structure-card:hover .civiti-structure-image img {
                transform: scale(1.03); /* Leggero zoom dell'immagine */
            }

            .civiti-structure-badge {
                position: absolute;
                bottom: 15px;
                left: 15px;
                background: rgba(255, 255, 255, 0.95);
                color: #1e293b;
                padding: 6px 12px;
                border-radius: 20px;
                font-size: 12px;
                font-weight: 700;
                box-shadow: 0 2px 4px rgba(0,0,0,0.1);
                display: flex;
                align-items: center;
                gap: 5px;
            }

            .civiti-structure-content {
                padding: 25px;
                display: flex;
                flex-direction: column;
                flex-grow: 1;
            }

            .civiti-structure-title {
                margin: 0 0 10px 0;
                font-size: 20px;
                font-weight: 700;
                color: #0f172a; /* Slate 900 */
                line-height: 1.3;
            }

            .civiti-structure-excerpt {
                color: #475569; /* Slate 600 */
                font-size: 15px;
                line-height: 1.6;
                margin-bottom: 20px;
                flex-grow: 1; /* Spinge il bottone sempre in fondo */
            }

            .civiti-structure-btn {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                width: 100%;
                padding: 12px 20px;
                background-color: var(--global-palette1, #2b6cb0); /* Cerca la palette di Kadence, o usa un blu di default */
                color: #ffffff !important;
                font-weight: 600;
                font-size: 15px;
                text-align: center;
                border-radius: 6px;
                text-decoration: none;
                transition: background-color 0.2s ease;
                border: none;
            }

            .civiti-structure-btn:hover {
                background-color: var(--global-palette2, #1a365d);
                text-decoration: none;
            }
        </style>

        <div class="civiti-structures-grid">
            <?php 
            while ($structures->have_posts()) : 
                $structures->the_post(); 
                $s_id = get_the_ID();
                $city = get_post_meta($s_id, 'city', true);
                $thumbnail = get_the_post_thumbnail_url($s_id, 'medium_large') ?: 'https://via.placeholder.com/600x400?text=Foto+Non+Disponibile';
                
                // Prendiamo il riassunto, se vuoto prendiamo le prime parole del contenuto
                $excerpt = get_the_excerpt();
                if (empty($excerpt)) {
                    $excerpt = wp_trim_words(get_the_content(), 20, '...');
                }
            ?>
                <div class="civiti-structure-card">
                    <a href="<?php the_permalink(); ?>" class="civiti-structure-image">
                        <img src="<?php echo esc_url($thumbnail); ?>" alt="<?php the_title_attribute(); ?>" loading="lazy">
                        <?php if ($city): ?>
                            <div class="civiti-structure-badge">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg>
                                <?php echo esc_html($city); ?>
                            </div>
                        <?php endif; ?>
                    </a>
                    
                    <div class="civiti-structure-content">
                        <h3 class="civiti-structure-title">
                            <a href="<?php the_permalink(); ?>" style="color: inherit; text-decoration: none;">
                                <?php the_title(); ?>
                            </a>
                        </h3>
                        
                        <div class="civiti-structure-excerpt">
                            <?php echo esc_html($excerpt); ?>
                        </div>
                        
                        <a href="<?php the_permalink(); ?>" class="civiti-structure-btn">
                            Esplora la Struttura
                        </a>
                    </div>
                </div>
            <?php 
            endwhile; 
            wp_reset_postdata(); 
            ?>
        </div>
        <?php
        return ob_get_clean();
    }
}