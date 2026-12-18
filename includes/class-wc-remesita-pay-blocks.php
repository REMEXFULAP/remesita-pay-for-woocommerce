<?php
/**
 * WooCommerce Checkout Blocks integration for RemesitaPay.
 *
 * @package Remesita_Pay_For_Woocommerce
 */

defined('ABSPATH') || exit;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

if (!class_exists('WC_RemesitaPay_Blocks_Support')) {
    final class WC_RemesitaPay_Blocks_Support extends AbstractPaymentMethodType
    {
        /** @var string */
        protected $name = 'remesita-pay';

        /** @var WC_RemesitaPay_Gateway|null */
        private $gateway = null;

        public function initialize()
        {
            $this->settings = function_exists('get_option')
                ? get_option('woocommerce_remesita-pay_settings', array())
                : array();

            if (function_exists('WC') && WC() && WC()->payment_gateways()) {
                $gateways = WC()->payment_gateways()->payment_gateways();
                if (isset($gateways[$this->name]) && $gateways[$this->name] instanceof WC_RemesitaPay_Gateway) {
                    $this->gateway = $gateways[$this->name];
                }
            }
        }

        public function is_active()
        {
            if ($this->gateway !== null) {
                return $this->gateway->is_available();
            }

            $enabled = isset($this->settings['enabled']) && $this->settings['enabled'] === 'yes';
            $hasCreds = !empty($this->settings['business_unit_id'])
                && !empty($this->settings['api_key'])
                && !empty($this->settings['api_secret']);

            return $enabled && $hasCreds;
        }

        /**
         * @return array<int, string>
         */
        public function get_payment_method_script_handles()
        {
            if (function_exists('wp_register_script') && defined('REMESITA_PAY_PLUGIN_FILE')) {
                wp_register_script(
                    'remesita-pay-blocks',
                    plugins_url('assets/js/remesita-pay-blocks.js', REMESITA_PAY_PLUGIN_FILE),
                    array('wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities'),
                    REMESITA_PAY_FOR_WOOCOMMERCE_VERSION,
                    true
                );
            }

            return array('remesita-pay-blocks');
        }

        /**
         * Public non-secret display metadata passed to the Checkout Blocks frontend.
         *
         * @return array<string, mixed>
         */
        public function get_payment_method_data()
        {
            $title = $this->get_setting('title', 'RemesitaPay');
            $description = $this->get_setting(
                'description',
                __('Pay securely with your Remesita Wallet and supported payment methods.', 'remesita-pay-for-woocommerce')
            );
            $iconUrl = defined('REMESITA_PAY_PLUGIN_FILE') && function_exists('plugins_url')
                ? plugins_url('assets/remesita-pay-icon.png', REMESITA_PAY_PLUGIN_FILE)
                : '';

            return array(
                'title'       => (string) $title,
                'description' => (string) $description,
                'icon'        => $iconUrl,
                'supports'    => $this->gateway !== null
                    ? $this->gateway->supports
                    : array('products', 'refunds'),
            );
        }
    }
}
