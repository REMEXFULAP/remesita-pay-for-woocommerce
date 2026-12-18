<?php

/**
 * Plugin Name:       RemesitaPay
 * Plugin URI:        https://github.com/REMEXFULAP/remesita-pay-for-woocommerce
 * Description:       Accept payments in WooCommerce via Remesita Wallet and supported payment methods with verified IPN webhooks and HPOS / Checkout Blocks support.
 * Author:            REMEXFULAP
 * Author URI:        https://github.com/REMEXFULAP
 * License:           GPL-2.0+
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       remesita-pay-for-woocommerce
 * Domain Path:       /languages
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * WC requires at least: 6.5
 * WC tested up to:   9.8
 * Requires Plugins:  woocommerce
 * Version:           2.0.0
 *
 * @package Remesita_Pay_For_Woocommerce
 */

defined('ABSPATH') || exit;

define('REMESITA_PAY_FOR_WOOCOMMERCE_VERSION', '2.0.0');
define('REMESITA_PAY_PLUGIN_FILE', __FILE__);
define('REMESITA_PAY_PLUGIN_DIR', plugin_dir_path(__FILE__));

require_once REMESITA_PAY_PLUGIN_DIR . 'includes/autoload.php';
require_once REMESITA_PAY_PLUGIN_DIR . 'includes/class-remesita-text-sanitizer.php';
require_once REMESITA_PAY_PLUGIN_DIR . 'includes/class-remesita-wp-transport.php';

add_action('before_woocommerce_init', static function () {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks', __FILE__, true);
    }
});

add_action('init', static function () {
    load_plugin_textdomain(
        'remesita-pay-for-woocommerce',
        false,
        dirname(plugin_basename(__FILE__)) . '/languages'
    );
});

add_filter('woocommerce_payment_gateways', static function ($gateways) {
    $gateways[] = 'WC_RemesitaPay_Gateway';
    return $gateways;
});

add_filter('plugin_action_links_' . plugin_basename(__FILE__), static function ($links) {
    $settingsUrl = admin_url('admin.php?page=wc-settings&tab=checkout&section=remesita-pay');
    $pluginLinks = array(
        '<a href="' . esc_url($settingsUrl) . '">' . esc_html__('Settings', 'remesita-pay-for-woocommerce') . '</a>',
    );
    return array_merge($pluginLinks, $links);
});

add_action('plugins_loaded', static function () {
    if (!class_exists('WC_Payment_Gateway')) {
        return;
    }

    require_once REMESITA_PAY_PLUGIN_DIR . 'includes/class-wc-remesita-pay-gateway.php';
}, 11);

add_action('woocommerce_blocks_loaded', static function () {
    if (!class_exists(\Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType::class)) {
        return;
    }

    require_once REMESITA_PAY_PLUGIN_DIR . 'includes/class-wc-remesita-pay-blocks.php';

    add_action(
        'woocommerce_blocks_payment_method_type_registration',
        static function (\Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry $paymentMethodRegistry) {
            $paymentMethodRegistry->register(new WC_RemesitaPay_Blocks_Support());
        }
    );
});

add_action('admin_menu', static function () {
    add_submenu_page(
        'woocommerce',
        __('RemesitaPay Settings', 'remesita-pay-for-woocommerce'),
        __('RemesitaPay', 'remesita-pay-for-woocommerce'),
        'manage_woocommerce',
        'remesita-pay-settings',
        static function () {
            wp_safe_redirect(admin_url('admin.php?page=wc-settings&tab=checkout&section=remesita-pay'));
            exit;
        }
    );
});
