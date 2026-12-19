<?php
/**
 * Plugin Name: OpenCryptoPay for WooCommerce
 * Description: Direct crypto payments with single-use receiving addresses. Experimental release for staging.
 * Version: 0.1.0-alpha.1
 * Requires PHP: 8.1
 * Requires at least: 6.5
 * Requires Plugins: woocommerce
 * License: GPL-2.0-or-later
 * Text Domain: opencryptopay
 */

namespace OpenCryptoPay;

defined('ABSPATH') || exit;
require_once __DIR__ . '/payments.php';
require_once __DIR__ . '/invoices.php';

register_activation_hook(__FILE__, __NAMESPACE__ . '\install');
register_deactivation_hook(__FILE__, static function () {
    wp_clear_scheduled_hook('ocp_reconcile');
});
add_filter('cron_schedules', static function ($schedules) {
    $schedules['ocp_two_minutes'] = ['interval' => 120, 'display' => 'OpenCryptoPay (2 min)'];
    return $schedules;
});
add_action('before_woocommerce_init', static function () {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});
add_action('plugins_loaded', static function () {
    if (!class_exists('WC_Payment_Gateway')) return;
    require_once __DIR__ . '/gateway.php';
    add_filter('woocommerce_payment_gateways', static function ($methods) {
        $methods[] = Gateway::class;
        return $methods;
    });
    add_action('ocp_reconcile', __NAMESPACE__ . '\reconcile');
    add_action('woocommerce_thankyou_opencryptopay', __NAMESPACE__ . '\instructions');
    add_action('woocommerce_order_details_after_order_table', static function ($order) {
        if (!is_order_received_page() && current_user_can('view_order', $order->get_id())) {
            instructions($order->get_id());
        }
    });
});
add_action('woocommerce_blocks_loaded', static function () {
    if (!class_exists(\Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType::class)) return;
    require_once __DIR__ . '/blocks.php';
    add_action('woocommerce_blocks_payment_method_type_registration', static function ($registry) {
        $registry->register(new Blocks());
    });
});
