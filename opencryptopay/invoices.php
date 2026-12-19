<?php
namespace OpenCryptoPay;

defined('ABSPATH') || exit;

function table(): string {
    global $wpdb;
    return $wpdb->prefix.'ocp_invoices';
}

function install(): void {
    global $wpdb;
    require_once ABSPATH.'wp-admin/includes/upgrade.php';
    $table = table();
    dbDelta("CREATE TABLE $table (
        order_id bigint unsigned NOT NULL,
        coin varchar(16) NOT NULL,
        address varbinary(128) NOT NULL,
        cents bigint unsigned NOT NULL,
        units varchar(48) NOT NULL,
        starts bigint unsigned NOT NULL,
        expires bigint unsigned NOT NULL,
        tx varchar(66) DEFAULT NULL,
        checked bigint unsigned NOT NULL DEFAULT 0,
        PRIMARY KEY  (order_id),
        UNIQUE KEY recipient (coin,address),
        UNIQUE KEY transfer (tx),
        KEY check_queue (checked)
    ) ".$wpdb->get_charset_collate().';');
    if (!wp_next_scheduled('ocp_reconcile')) wp_schedule_event(time()+60, 'ocp_two_minutes', 'ocp_reconcile');
}

function invoice(int $order_id): ?object {
    global $wpdb;
    return $wpdb->get_row($wpdb->prepare('SELECT * FROM '.table().' WHERE order_id=%d', $order_id));
}

function issue(int $id, int $cents, string $coin, array $pool): object {
    global $wpdb;
    $q = invoice($id);
    if (!$q) {
        $units = quote_units($cents, price($coin), ASSETS[$coin][1]);
        $start = time();
        foreach ($pool as $addr) {
            if (!preg_match(ASSETS[$coin][4], $addr)) throw new \RuntimeException('Invalid address');
            if ($coin === 'eth') $addr = strtolower($addr);
            // Unique indexes decide races. A duplicate never overwrites an invoice.
            $sql = 'INSERT INTO '.table().' (order_id,coin,address,cents,units,starts,expires)
                VALUES (%d,%s,%s,%d,%s,%d,%d) ON DUPLICATE KEY UPDATE checked=checked';
            if (false === $wpdb->query($wpdb->prepare($sql,$id,$coin,$addr,$cents,$units,$start,$start+1800))) {
                throw new \RuntimeException('Invoice storage unavailable');
            }
            $q = invoice($id);
            if ($q) break;
        }
    }
    if (!$q || $q->tx || $q->coin !== $coin || (int)$q->cents !== $cents || time() >= $q->expires) {
        throw new \RuntimeException('Cannot issue invoice');
    }
    return $q;
}

function instructions(int $id): void {
    $order = wc_get_order($id);
    if (!$order || $order->get_payment_method() !== 'opencryptopay' || !$order->has_status('on-hold')) return;
    $key = isset($_GET['key']) ? wc_clean(wp_unslash($_GET['key'])) : '';
    if (!current_user_can('view_order', $id) && (!$key || !is_string($key) || !hash_equals($order->get_order_key(), $key))) return;
    $q = invoice($id);
    if (!$q) return;
    if (time() >= $q->expires || $q->tx || $order->get_currency() !== 'USD' || cents($order->get_total()) !== (int)$q->cents) {
        echo '<p>'.esc_html__('Do not send another payment. Contact the store if you need help.', 'opencryptopay').'</p>';
        return;
    }
    $asset = ASSETS[$q->coin];
    echo '<section class="woocommerce-info"><strong>'.esc_html__('Send exactly', 'opencryptopay').' ';
    echo esc_html(display_amount($q->units,$asset[1]).' · '.$asset[3]).'</strong><br>';
    echo '<code style="overflow-wrap:anywhere">'.esc_html($q->address).'</code><br>';
    echo esc_html__('Include the transfer in a block by', 'opencryptopay').' '.esc_html(gmdate('Y-m-d H:i:s', $q->expires)).' UTC. ';
    echo esc_html__('Pay fees separately. Refresh this page to check status. Never pay twice.', 'opencryptopay').'</section>';
}

function eligible($order, object $q): bool {
    return $order && $order->has_status('on-hold') && $order->get_payment_method() === 'opencryptopay'
        && $order->get_currency() === 'USD' && cents($order->get_total()) === (int)$q->cents;
}

function reconcile(): void {
    global $wpdb;
    $table = table();
    $pending = $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM $table WHERE tx IS NULL AND expires >= %d ORDER BY checked, order_id LIMIT 4",
        time()-86400
    ));
    foreach ($pending as $q) {
        try {
            $id = (int)$q->order_id;
            $wpdb->update($table, ['checked'=>time()], ['order_id'=>$id]);
            if (!eligible(wc_get_order($id), $q)) continue;
            $hash = observe($q);
            if (!$hash) continue;
            $order = wc_get_order($id);
            if (!eligible($order, $q)) continue;
            // Exactly one worker can reserve this hash. A failed handoff needs manual review.
            $changed = $wpdb->query($wpdb->prepare(
                "UPDATE $table SET tx=%s WHERE order_id=%d AND tx IS NULL", $hash, $id
            ));
            if ($changed !== 1) throw new \RuntimeException('Claim conflict');
            $order->update_meta_data('_ocp_confirmed_tx', $hash);
            $order->save();
            if (!$order->payment_complete($hash)) throw new \RuntimeException('Order handoff failed');
        } catch (\Throwable $e) {
            wc_get_logger()->warning('Review crypto payment for order '.(int)$q->order_id, ['source'=>'opencryptopay']);
        }
    }
}
