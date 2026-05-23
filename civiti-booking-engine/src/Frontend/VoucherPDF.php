<?php
namespace Civiti\BookingEngine\Frontend;

class VoucherPDF {

    public function hooks() {
        // Aggiunge il pulsante nella pagina ordine di WooCommerce
        add_action('woocommerce_order_details_after_order_table', [$this, 'add_voucher_button']);
        
        // Crea l'endpoint per visualizzare il voucher pulito
        add_action('init', [$this, 'register_voucher_endpoint']);
        add_action('template_redirect', [$this, 'render_voucher_template']);
    }

    public function add_voucher_button($order) {
        if ($order->has_status(['completed', 'processing'])) {
            $voucher_url = add_query_arg('view_civiti_voucher', $order->get_id(), home_url('/'));
            echo '<div style="margin-top: 30px; padding: 20px; background: #f8fafc; border-radius: 12px; text-align: center; border: 1px solid #e2e8f0;">';
            echo '<h4 style="margin-bottom: 15px;">Il tuo Voucher CiViTu è pronto!</h4>';
            echo '<a href="' . esc_url($voucher_url) . '" target="_blank" class="button" style="background-color: #0b6cff; color: #fff; padding: 12px 25px; text-decoration: none; border-radius: 8px; font-weight: bold; display: inline-block;">📥 Visualizza e Stampa Voucher</a>';
            echo '</div>';
        }
    }

    public function register_voucher_endpoint() {
        add_rewrite_endpoint('view_civiti_voucher', EP_ALL);
    }

    public function render_voucher_template() {
        if (isset($_GET['view_civiti_voucher'])) {
            $order_id = intval($_GET['view_civiti_voucher']);
            $order = wc_get_order($order_id);
            
            // Sicurezza: solo l'utente proprietario o l'admin possono vederlo
            if (!$order || ($order->get_customer_id() !== get_current_user_id() && !current_user_can('manage_options'))) {
                wp_die('Accesso negato.');
            }

            echo $this->generate_voucher_html($order_id);
            exit;
        }
    }

    public function generate_voucher_html($order_id) {
        $order = wc_get_order($order_id);
        $first_name = $order->get_billing_first_name();
        $last_name  = $order->get_billing_last_name();

        // QR Code tramite QuickChart (Affidabile nel 2026)
        //$qr_content = "CiViTu-{$order_id}-{$last_name}";
        //$qr_url = "https://quickchart.io/qr?text=" . urlencode($qr_content) . "&size=150&centerImageUrl=https://civitu.it/wp-content/uploads/2026/01/favicon.png";

        // QR Code pulito tramite QuickChart (senza immagine centrale per evitare errori di timeout)
        $qr_content = "CiViTu-{$order_id}-{$last_name}";
        $qr_url = "https://quickchart.io/qr?text=" . urlencode($qr_content) . "&size=150&margin=1&ecLevel=M";

        ob_start();
        ?>
        <!DOCTYPE html>
        <html lang="it">
        <head>
            <meta charset="UTF-8">
            <title>Voucher CiViTu #<?php echo $order_id; ?></title>
            <style>
                body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f1f5f9; padding: 40px; margin: 0; }
                .voucher-card { background: #fff; max-width: 800px; margin: 0 auto; border-radius: 20px; overflow: hidden; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.1); border: 1px solid #e2e8f0; }
                .header-brand { background: #0b6cff; color: #fff; padding: 30px; text-align: center; }
                .content { padding: 40px; }
                .section-title { font-size: 12px; text-transform: uppercase; color: #64748b; font-weight: 800; border-bottom: 1px solid #f1f5f9; padding-bottom: 8px; margin-bottom: 15px; }
                .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 30px; }
                .item-row { background: #f8fafc; padding: 15px; border-radius: 12px; margin-bottom: 10px; border-left: 4px solid #0b6cff; }
                .qr-section { text-align: center; background: #f8fafc; padding: 20px; border-radius: 15px; }
                .print-btn { position: fixed; bottom: 30px; right: 30px; background: #1e293b; color: #fff; padding: 15px 25px; border-radius: 50px; cursor: pointer; border: none; font-weight: bold; box-shadow: 0 10px 15px rgba(0,0,0,0.2); }
                @media print { .print-btn { display: none; } body { background: #fff; padding: 0; } .voucher-card { box-shadow: none; border: none; } }
            </style>
        </head>
        <body>
            <button class="print-btn" onclick="window.print()">🖨️ Stampa o Salva PDF</button>

            <div class="voucher-card">
                <div class="header-brand">
                    <h1 style="margin:0; font-size: 28px;">VOUCHER DI PRENOTAZIONE</h1>
                    <div style="opacity: 0.8;">CiViTu - Portale Turistico</div>
                </div>

                <div class="content">
                    <div class="grid">
                        <div>
                            <div class="section-title">Dati Viaggiatore</div>
                            <strong style="font-size: 18px;"><?php echo $first_name . ' ' . $last_name; ?></strong><br>
                            <?php echo $order->get_billing_email(); ?><br>
                            <?php echo $order->get_billing_phone(); ?>
                        </div>
                        <div style="text-align: right;">
                            <div class="section-title">Riferimento</div>
                            <strong>Ordine #<?php echo $order_id; ?></strong><br>
                            Data: <?php echo $order->get_date_created()->date('d/m/Y'); ?>
                        </div>
                    </div>

                    <div class="section-title">Le tue Prenotazioni</div>
                    <?php foreach ($order->get_items() as $item) : 
                        $time = $item->get_meta('Orario Scelto');
                    ?>
                        <div class="item-row">
                            <div style="display:flex; justify-content: space-between;">
                                <strong><?php echo $item->get_name(); ?></strong>
                                <span style="font-weight: 800; color: #0b6cff;">Confirmed</span>
                            </div>
                            <div style="margin-top: 5px; font-size: 14px; color: #475569;">
                                📅 <?php echo $item->get_meta('Data Inizio'); ?>
                                <?php if($item->get_meta('Data Fine')) echo ' al ' . $item->get_meta('Data Fine'); ?>
                                <?php if($time) echo ' | ⏱️ <b>Orario: ' . $time . '</b>'; ?>
                            </div>
                            <div style="font-size: 13px; margin-top: 3px;">
                                👥 <?php echo $item->get_meta('Adulti'); ?> Adulti, <?php echo $item->get_meta('Bambini'); ?> Bambini
                            </div>
                        </div>
                    <?php endforeach; ?>

                    <div class="qr-section" style="margin-top: 30px;">
                        <img src="<?php echo $qr_url; ?>" style="width: 130px; height: 130px;"><br>
                        <p style="font-size: 12px; color: #64748b; margin-top: 10px;">Scansiona per la validazione digitale su CiViTu.it</p>
                    </div>
                </div>
            </div>
        </body>
        </html>
        <?php
        return ob_get_clean();
    }
}