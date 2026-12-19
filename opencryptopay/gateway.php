<?php
namespace OpenCryptoPay;
defined('ABSPATH') || exit;

final class Gateway extends \WC_Payment_Gateway {
    public function __construct() {
        $this->id = 'opencryptopay';
        $this->method_title = 'OpenCryptoPay';
        $this->method_description = __('Experimental gateway for USD orders. Enter fresh public addresses only. Never enter private keys or recovery words.', 'opencryptopay');
        $this->has_fields = false;
        $this->supports = ['products'];
        $this->form_fields = [
            'enabled'=>['title'=>__('Enable gateway','opencryptopay'),'type'=>'checkbox','default'=>'no'],
            'coin'=>['title'=>__('Settlement network','opencryptopay'),'type'=>'select','options'=>array_map(static fn($c)=>$c[3], ASSETS),'default'=>'btc'],
        ];
        foreach (ASSETS as $code=>$asset) {
            $this->form_fields['pool_'.$code] = [
                'title'=>$asset[3], 'type'=>'textarea', 'default'=>'',
                'description'=>__('One fresh public receiving address per line. Each address can be used for one order only.', 'opencryptopay')
            ];
        }
        $this->init_settings();
        $this->enabled = $this->get_option('enabled');
        $coin = $this->get_option('coin','btc');
        $this->title = sprintf(__('Pay with %s','opencryptopay'), ASSETS[$coin][3] ?? '');
        $this->description = __('An exact amount and a unique address will appear after checkout. The quote lasts 30 minutes.', 'opencryptopay');
        add_action('woocommerce_update_options_payment_gateways_'.$this->id, [$this,'process_admin_options']);
    }

    public function validate_textarea_field($key, $value) {
        $coin = substr($key,5);
        $pool = preg_split('/\R/', trim((string)$value), -1, PREG_SPLIT_NO_EMPTY);
        if (count($pool)>500) throw new \Exception(__('Use at most 500 addresses at a time.', 'opencryptopay'));
        foreach ($pool as $line) {
            if (!isset(ASSETS[$coin]) || !preg_match(ASSETS[$coin][4], trim($line))) {
                throw new \Exception(__('Invalid receiving address. Verify the selected network.', 'opencryptopay'));
            }
        }
        return implode("\n", array_unique(array_map('trim',$pool)));
    }

    public function is_available() {
        $coin = $this->get_option('coin','btc');
        return parent::is_available() && get_woocommerce_currency() === 'USD' && isset(ASSETS[$coin])
            && ($coin !== 'eth' || (defined('OCP_ETHERSCAN_KEY') && OCP_ETHERSCAN_KEY))
            && trim($this->get_option('pool_'.$coin,'')) !== '';
    }

    public function process_payment($order_id) {
        try {
            $order = wc_get_order($order_id);
            if (!$order || !$order->has_status(['pending','failed']) || $order->get_currency() !== 'USD' || !$this->is_available()) {
                throw new \RuntimeException('Order unavailable');
            }
            $coin = $this->get_option('coin','btc');
            $pool = explode("\n", $this->get_option('pool_'.$coin));
            issue((int)$order_id, cents($order->get_total()), $coin, $pool);
            $order->update_status('on-hold', __('Waiting for an on-chain payment.', 'opencryptopay'));
            WC()->cart->empty_cart();
            return ['result'=>'success', 'redirect'=>$this->get_return_url($order)];
        } catch (\Throwable $e) {
            wc_add_notice(__('Crypto checkout is unavailable. Please choose another payment method.', 'opencryptopay'), 'error');
            return ['result'=>'failure'];
        }
    }
}
