<?php
namespace Civiti\BookingEngine\Admin;

class ManagerBackendAccess {

    public function hooks() {
        // 1. Sblocchiamo il backend aggirando il blocco di WooCommerce
        add_filter('woocommerce_prevent_admin_access', [$this, 'allow_admin_access']);
        
        // 2. Diamo i poteri base al ruolo (poter modificare i propri post e caricare foto)
        add_action('init', [$this, 'update_role_caps']);

        // 3. Facciamo pulizia nel menu laterale di WordPress
        add_action('admin_menu', [$this, 'clean_admin_menu'], 999);

        // 4. Il cuore della sicurezza: filtriamo le liste per mostrare solo i suoi prodotti
        add_action('pre_get_posts', [$this, 'filter_manager_content']);
    }

    public function allow_admin_access($prevent_access) {
        if (current_user_can('structure_manager')) {
            return false; // Lascialo passare!
        }
        return $prevent_access;
    }

    public function update_role_caps() {
        $role = get_role('structure_manager');
        if ($role) {
            $role->add_cap('edit_posts');
            $role->add_cap('edit_published_posts');
            $role->add_cap('publish_posts'); // <-- IL TASSELLO MANCANTE!
            $role->add_cap('upload_files'); 
        }
    }
    

    public function clean_admin_menu() {
        // Se sei tu (admin), non nascondiamo nulla
        if (current_user_can('administrator')) return;

        // Rimuoviamo tutto ciò che potrebbe distrarre Mario o fargli fare danni
        remove_menu_page('edit.php');                   // Articoli
        remove_menu_page('edit.php?post_type=page');    // Pagine
        remove_menu_page('upload.php');                 // Media (li vede solo dal suo prodotto)
        remove_menu_page('edit-comments.php');          // Commenti
        remove_menu_page('tools.php');                  // Strumenti
        remove_menu_page('index.php');                  // Dashboard standard (Bacheca)
        
        // Nascondiamo anche il Custom Post Type "Strutture" se non vogliamo che ne crei di nuove
        // remove_menu_page('edit.php?post_type=structure'); 
    }

    public function filter_manager_content($query) {
        // Interveniamo solo nel backend e sulla query principale, ed escludiamo l'admin
        if (!is_admin() || !$query->is_main_query() || current_user_can('administrator')) {
            return;
        }

        $post_type = $query->get('post_type');
        $allowed_types = ['structure', 'room', 'tour', 'event', 'cooking_class', 'diving', 'wellness', 'trekking', 'booking'];

        if (in_array($post_type, $allowed_types)) {
            $manager_id = get_current_user_id();
            
            // Troviamo quali strutture sono state assegnate a Mario
            $structures = get_posts([
                'post_type'      => 'structure',
                'posts_per_page' => -1,
                'post_status'    => 'any',
                'fields'         => 'ids',
                'meta_query'     => [
                    ['key' => 'assigned_manager', 'value' => $manager_id, 'compare' => '=']
                ]
            ]);

            // Se povero Mario non ha strutture, non vede nulla
            if (empty($structures)) {
                $query->set('post__in', [0]); 
                return;
            }

            if ($post_type === 'structure') {
                // Filtra la lista delle Strutture
                $query->set('post__in', $structures);
            } else {
                // Filtra la lista di Camere, Tour e Prenotazioni
                $meta_query = $query->get('meta_query') ?: [];
                $meta_query[] = [
                    'key'     => 'structure_id',
                    'value'   => $structures,
                    'compare' => 'IN'
                ];
                $query->set('meta_query', $meta_query);
            }
        }
    }
}