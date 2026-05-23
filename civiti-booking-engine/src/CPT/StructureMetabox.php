<?php
namespace Civiti\BookingEngine\CPT;

class StructureMetabox {
    public function hooks() {
        add_action('add_meta_boxes', [$this, 'register_metabox']);
        add_action('save_post', [$this, 'save_metabox']);
    }

    public function register_metabox() {
        add_meta_box(
            'civiti_structure_manager_box',
            'Assegnazione Gestore',
            [$this, 'render_metabox'],
            'structure', // Appare SOLO nelle strutture
            'side',
            'high'
        );
    }

    public function render_metabox($post) {
        wp_nonce_field('civiti_structure_nonce', 'civiti_struct_nonce');

        // Recuperiamo il gestore salvato (se c'è)
        $assigned_manager = get_post_meta($post->ID, 'assigned_manager', true);

        // Recuperiamo dal database tutti gli utenti che sono "Gestori" o "Amministratori"
        $users = get_users([
            'role__in' => ['structure_manager', 'administrator']
        ]);
        ?>
        <p>Seleziona l'utente autorizzato a gestire questa struttura e visualizzarne le prenotazioni:</p>
        <select name="assigned_manager" style="width:100%;">
            <option value="">— Nessun gestore assegnato —</option>
            <?php foreach ($users as $user): ?>
                <option value="<?php echo esc_attr($user->ID); ?>" <?php selected($assigned_manager, $user->ID); ?>>
                    <?php echo esc_html($user->display_name . ' (' . $user->user_email . ')'); ?>
                </option>
            <?php endforeach; ?>
        </select>
        <?php
    }

    public function save_metabox($post_id) {
        if (!isset($_POST['civiti_struct_nonce']) || !wp_verify_nonce($_POST['civiti_struct_nonce'], 'civiti_structure_nonce')) {
            return;
        }

        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        // Salviamo l'ID dell'utente associato a questa struttura
        if (isset($_POST['assigned_manager']) && $_POST['assigned_manager'] !== '') {
            update_post_meta($post_id, 'assigned_manager', intval($_POST['assigned_manager']));
        } else {
            delete_post_meta($post_id, 'assigned_manager');
        }
    }
}