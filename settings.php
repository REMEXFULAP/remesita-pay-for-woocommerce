<?php
/**
 * RemesitaPay gateway settings fields.
 *
 * @package Remesita_Pay_For_Woocommerce
 */

defined('ABSPATH') || exit;

$defaultIpnHash = function_exists('wp_generate_password')
    ? strtolower(wp_generate_password(24, false, false))
    : bin2hex(random_bytes(12));

$currentIpnHash = '';
if (isset($this) && is_object($this) && method_exists($this, 'get_option')) {
    $currentIpnHash = (string) $this->get_option('ipn_hash', '');
}
$previewIpnHash = $currentIpnHash !== '' ? $currentIpnHash : $defaultIpnHash;
$previewIpnUrl  = function_exists('home_url')
    ? home_url('/wc-api/remesita_pay_' . $previewIpnHash . '_ipn')
    : '/wc-api/remesita_pay_' . $previewIpnHash . '_ipn';

return array(
    'enabled' => array(
        'title'   => __('Enable / Disable', 'remesita-pay-for-woocommerce'),
        'label'   => __('Enable RemesitaPay payments', 'remesita-pay-for-woocommerce'),
        'type'    => 'checkbox',
        'default' => 'no',
    ),
    'title' => array(
        'title'       => __('Title', 'remesita-pay-for-woocommerce'),
        'type'        => 'text',
        'description' => __('Payment method title displayed to customers during checkout.', 'remesita-pay-for-woocommerce'),
        'default'     => 'RemesitaPay',
        'desc_tip'    => true,
    ),
    'description' => array(
        'title'       => __('Description', 'remesita-pay-for-woocommerce'),
        'type'        => 'textarea',
        'description' => __('Payment method description displayed during checkout.', 'remesita-pay-for-woocommerce'),
        'default'     => __('Pay securely with your Remesita Wallet and supported payment methods.', 'remesita-pay-for-woocommerce'),
    ),
    'credentials_section' => array(
        'title'       => __('API Integration Credentials', 'remesita-pay-for-woocommerce'),
        'type'        => 'title',
        'description' => __('Obtain your Business Unit ID, API Key, API Secret, and Webhook Secret from your KYC-verified Remesita Business Developer portal.', 'remesita-pay-for-woocommerce'),
    ),
    'business_unit_id' => array(
        'title'       => __('Business Unit ID', 'remesita-pay-for-woocommerce'),
        'type'        => 'text',
        'description' => __('Approved business unit identifier in Remesita.', 'remesita-pay-for-woocommerce'),
        'desc_tip'    => true,
    ),
    'api_key' => array(
        'title'       => __('API Key', 'remesita-pay-for-woocommerce'),
        'type'        => 'text',
    ),
    'api_secret' => array(
        'title'       => __('API Secret', 'remesita-pay-for-woocommerce'),
        'type'        => 'password',
        'description' => __('Stored masked in the admin UI. Keep this secret strictly server-side.', 'remesita-pay-for-woocommerce'),
        'desc_tip'    => true,
    ),
    'webhook_secret' => array(
        'title'       => __('Webhook Secret Override (HMAC-SHA256)', 'remesita-pay-for-woocommerce'),
        'type'        => 'password',
        'description' => __('Optional custom HMAC-SHA256 secret override. Leave blank to automatically verify X-Remesita-Signature using your API Secret (matches Remesita backend default).', 'remesita-pay-for-woocommerce'),
    ),
    'ipn_hash' => array(
        'title'       => __('IPN Endpoint Secret Token', 'remesita-pay-for-woocommerce'),
        'type'        => 'text',
        'description' => sprintf(
            /* translators: %s: computed IPN callback URL */
            __('Unique token appended to your WooCommerce IPN callback URL: %s (use the Copy / Regenerate controls above).', 'remesita-pay-for-woocommerce'),
            '<code>' . esc_html($previewIpnUrl) . '</code>'
        ),
        'default'     => $defaultIpnHash,
    ),
    'checkout_section' => array(
        'title' => __('Checkout & Fee Behavior', 'remesita-pay-for-woocommerce'),
        'type'  => 'title',
    ),
    'fee_assumed_by' => array(
        'title'       => __('Processing Fees Assumed By', 'remesita-pay-for-woocommerce'),
        'type'        => 'select',
        'default'     => 'collector',
        'description' => __('Choose whether platform fees are absorbed by the merchant (collector) or added to the customer checkout total (payer).', 'remesita-pay-for-woocommerce'),
        'options'     => array(
            'collector' => __('Merchant (collector)', 'remesita-pay-for-woocommerce'),
            'payer'     => __('Customer (payer)', 'remesita-pay-for-woocommerce'),
        ),
    ),
    'payment_methods' => array(
        'title'       => __('Allowed Payment Methods', 'remesita-pay-for-woocommerce'),
        'type'        => 'multiselect',
        'class'       => 'wc-enhanced-select',
        'default'     => array('REMWALLET'),
        'description' => __('Select payment methods offered on the hosted Remesita checkout. Leave empty to allow all methods enabled on your Remesita business.', 'remesita-pay-for-woocommerce'),
        'options'     => array(
            'REMWALLET' => __('Remesita Wallet (REMWALLET)', 'remesita-pay-for-woocommerce'),
            'ZELLE'     => 'Zelle',
            'SPEI'      => 'SPEI (Mexico)',
            'BIZUM'     => 'Bizum (Spain)',
            'IBAN'      => 'SEPA / IBAN',
            'SEIS'      => 'Seis',
            'USDT'      => 'USDT (Tether)',
            'BITCOIN'   => 'Bitcoin (BTC)',
            'PAYPAL'    => 'PayPal',
        ),
    ),
    'security_section' => array(
        'title'       => __('Verification, Sandbox & Logging', 'remesita-pay-for-woocommerce'),
        'type'        => 'title',
        'description' => __('Configure cryptographic HMAC-SHA256 webhook verification, remote API confirmation, and environment diagnostics.', 'remesita-pay-for-woocommerce'),
    ),
    'hmac_mode' => array(
        'title'       => __('Webhook Signature Verification (HMAC-SHA256)', 'remesita-pay-for-woocommerce'),
        'type'        => 'select',
        'default'     => 'strict',
        'description' => __('In Strict mode, every incoming IPN must carry a valid X-Remesita-Signature header (t=<ts>,v1=<hex>) verified against your Webhook Secret override or automatically against your API Secret.', 'remesita-pay-for-woocommerce'),
        'options'     => array(
            'strict'            => __('Strict HMAC-SHA256 Required (Recommended)', 'remesita-pay-for-woocommerce'),
            'verify_if_present' => __('Transition Mode (Verify signature when present + API check)', 'remesita-pay-for-woocommerce'),
        ),
    ),
    'verify_ipn_with_api' => array(
        'title'       => __('Server-to-Server IPN Verification', 'remesita-pay-for-woocommerce'),
        'label'       => __('Confirm paid webhooks against Remesita API (GET /rest/v1/operation/order/{reference}) before marking orders paid', 'remesita-pay-for-woocommerce'),
        'type'        => 'checkbox',
        'default'     => 'yes',
    ),
    'sandbox' => array(
        'title'       => __('Sandbox Mode', 'remesita-pay-for-woocommerce'),
        'label'       => __('Enable test/sandbox mode on generated payment links', 'remesita-pay-for-woocommerce'),
        'type'        => 'checkbox',
        'description' => __('Do not leave sandbox enabled on live storefronts receiving real payments.', 'remesita-pay-for-woocommerce'),
        'default'     => 'no',
    ),
    'debug' => array(
        'title'   => __('Debug Logging', 'remesita-pay-for-woocommerce'),
        'label'   => __('Write gateway diagnostics to WooCommerce > Status > Logs (source: remesita-pay)', 'remesita-pay-for-woocommerce'),
        'type'    => 'checkbox',
        'default' => 'no',
    ),
    'webhook_store' => array(
        'title'   => __('Store Webhook Payloads on Orders', 'remesita-pay-for-woocommerce'),
        'label'   => __('Append sanitized IPN payload summaries as private order notes', 'remesita-pay-for-woocommerce'),
        'type'    => 'checkbox',
        'default' => 'no',
    ),
);
