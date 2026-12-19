<?php
namespace OpenCryptoPay;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;
defined('ABSPATH') || exit;

final class Blocks extends AbstractPaymentMethodType {
    protected $name = 'opencryptopay';

    public function initialize(): void {
        $this->settings = get_option('woocommerce_opencryptopay_settings', []);
    }

    public function is_active(): bool {
        $gateway = WC()->payment_gateways()->payment_gateways()[$this->name] ?? null;
        return $gateway && $gateway->is_available();
    }

    public function get_payment_method_script_handles(): array {
        wp_register_script('ocp-blocks', plugins_url('blocks.js', __FILE__),
            ['wc-blocks-registry','wc-settings','wp-element'], '0.1.0-alpha.1', true);
        return ['ocp-blocks'];
    }

    public function get_payment_method_data(): array {
        $gateway = WC()->payment_gateways()->payment_gateways()[$this->name];
        return ['title'=>$gateway->title,'description'=>$gateway->description,'supports'=>['products']];
    }
}
