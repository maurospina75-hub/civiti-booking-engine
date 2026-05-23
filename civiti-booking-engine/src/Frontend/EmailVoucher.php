<?php
namespace Civiti\BookingEngine\Frontend;

class EmailVoucher {

    public function hooks() {
        // Ci agganciamo a WooCommerce per stampare il voucher prima della noiosa tabella dell'ordine
        add_action('woocommerce_email_before_order_table', [$this, 'render_voucher_in_email'], 10, 4);
    }

    public function render_voucher_in_email($order, $sent_to_admin, $plain_text, $email) {
        // Non mostriamo il voucher all'admin o se l'email è in solo testo
        if ($plain_text || $sent_to_admin) return;

        // Lo mostriamo solo quando il cliente ha appena pagato ("In lavorazione" o "Completato")
        if (!in_array($email->id, ['customer_processing_order', 'customer_completed_order'])) return;

        // Cerchiamo nell'ordine se c'è almeno un prodotto con le nostre date
        $booking_items = [];
        foreach ($order->get_items() as $item) {
            if ($item->get_meta('Data Inizio')) {
                $booking_items[] = $item;
            }
        }

        // Se l'ordine era per una maglietta e non c'è una prenotazione, ci fermiamo
        if (empty($booking_items)) return;

        // INIZIO GRAFICA DEL VOUCHER
        echo '<div style="margin-bottom: 40px; font-family: Arial, sans-serif;">';
        echo '<h2 style="color: #0b6cff; font-size: 22px; margin-bottom: 15px;">I tuoi Voucher di Viaggio 🎫</h2>';

        foreach ($booking_items as $item) {
            $title    = $item->get_name();
            $start    = $item->get_meta('Data Inizio');
            $end      = $item->get_meta('Data Fine');
            $adults   = $item->get_meta('Adulti');
            $children = $item->get_meta('Bambini');
            $extras   = $item->get_meta('Esperienze Extra');
            
            ?>
            <div style="border: 2px dashed #cbd5e1; border-radius: 12px; padding: 20px; margin-bottom: 20px; background-color: #f8fafc;">
                <h3 style="margin-top: 0; color: #1e293b; border-bottom: 1px solid #e2e8f0; padding-bottom: 10px; font-size: 18px;"><?php echo esc_html($title); ?></h3>
                
                <table style="width: 100%; font-size: 14px; color: #475569; border-collapse: collapse;">
                    <tr>
                        <td style="padding: 8px 0; border-bottom: 1px solid #f1f5f9;"><strong>Check-in / Data:</strong></td>
                        <td style="text-align: right; font-weight: bold; color: #0f172a; padding: 8px 0; border-bottom: 1px solid #f1f5f9;"><?php echo esc_html($start); ?></td>
                    </tr>
                    
                    <?php if ($end && $end !== $start): ?>
                    <tr>
                        <td style="padding: 8px 0; border-bottom: 1px solid #f1f5f9;"><strong>Check-out:</strong></td>
                        <td style="text-align: right; font-weight: bold; color: #0f172a; padding: 8px 0; border-bottom: 1px solid #f1f5f9;"><?php echo esc_html($end); ?></td>
                    </tr>
                    <?php endif; ?>
                    
                    <tr>
                        <td style="padding: 8px 0;"><strong>Ospiti:</strong></td>
                        <td style="text-align: right; font-weight: bold; color: #0f172a; padding: 8px 0;">
                            <?php echo esc_html($adults); ?> Adulti <?php echo $children ? ", " . esc_html($children) . " Bambini" : ""; ?>
                        </td>
                    </tr>
                    
                    <?php if ($extras): ?>
                    <tr>
                        <td colspan="2" style="padding-top: 15px;">
                            <div style="background: #e0f2fe; padding: 12px; border-radius: 8px; border-left: 4px solid #0ea5e9; color: #0369a1;">
                                <strong style="display: block; margin-bottom: 5px;">Esperienze Incluse:</strong>
                                <?php echo esc_html($extras); ?>
                            </div>
                        </td>
                    </tr>
                    <?php endif; ?>
                </table>
            </div>
            <?php
        }
        echo '</div>';
    }
}