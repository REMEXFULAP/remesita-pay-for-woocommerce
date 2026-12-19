<?php
/**
 * RemesitaPay WooCommerce Payment Gateway (v2.0.0).
 *
 * @package Remesita_Pay_For_Woocommerce
 */

defined('ABSPATH') || exit;

use Remesita\Exceptions\AuthenticationException;
use Remesita\Exceptions\KycRequiredException;
use Remesita\Exceptions\RemesitaException;
use Remesita\Exceptions\ValidationException;
use Remesita\Http\HttpTransportInterface;
use Remesita\Http\SleeperInterface;
use Remesita\RemesitaClient;
use Remesita\Webhooks\WebhookVerifier;

if (!class_exists('WC_RemesitaPay_Gateway')) {
    class WC_RemesitaPay_Gateway extends WC_Payment_Gateway
    {
        private string $business_unit_id = '';
        private string $api_key = '';
        private string $api_secret = '';
        private string $webhook_secret = '';
        private string $hmac_mode = 'strict';
        private string $ipn_hash = '';
        private string $fee_assumed_by = 'collector';
        /** @var array<int, string> */
        private array $payment_methods = array();
        private bool $verify_ipn_with_api = true;
        private bool $sandbox = false;
        private bool $webhook_store = false;

        private ?HttpTransportInterface $customTransport;
        private ?SleeperInterface $customSleeper;

        public static bool $logEnabled = false;
        /** @var mixed */
        public static $log = false;

        public function __construct(
            ?HttpTransportInterface $transport = null,
            ?SleeperInterface $sleeper = null
        ) {
            $this->customTransport = $transport;
            $this->customSleeper   = $sleeper;

            $this->id                 = 'remesita-pay';
            $this->icon               = defined('REMESITA_PAY_PLUGIN_FILE') && function_exists('plugins_url')
                ? plugins_url('assets/remesita-pay-icon.png', REMESITA_PAY_PLUGIN_FILE)
                : '';
            $this->has_fields         = false;
            $this->method_title       = 'RemesitaPay';
            $this->method_description = __(
                'Accept payments through Remesita Wallet and supported payment methods with verified webhooks.',
                'remesita-pay-for-woocommerce'
            );
            $this->supports           = array('products', 'refunds');

            $this->init_form_fields();
            $this->init_settings();

            $this->title               = (string) $this->get_option('title', 'RemesitaPay');
            $this->description         = (string) $this->get_option(
                'description',
                __('Pay securely with your Remesita Wallet and supported payment methods.', 'remesita-pay-for-woocommerce')
            );
            $this->enabled             = (string) $this->get_option('enabled', 'no');
            $this->business_unit_id    = trim((string) $this->get_option('business_unit_id', ''));
            $this->api_key             = trim((string) $this->get_option('api_key', ''));
            $this->api_secret          = trim((string) $this->get_option('api_secret', ''));
            $this->webhook_secret      = trim((string) $this->get_option('webhook_secret', ''));
            $this->hmac_mode           = $this->get_option('hmac_mode', 'strict') === 'verify_if_present' ? 'verify_if_present' : 'strict';
            $this->ipn_hash            = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $this->get_option('ipn_hash', ''));
            $this->fee_assumed_by      = $this->get_option('fee_assumed_by', 'collector') === 'payer' ? 'payer' : 'collector';
            $this->payment_methods     = Remesita_Text_Sanitizer::filterSupportedMethods($this->get_option('payment_methods', array()));
            $this->verify_ipn_with_api = $this->get_option('verify_ipn_with_api', 'yes') === 'yes';
            $this->sandbox             = $this->get_option('sandbox', 'no') === 'yes';
            $this->webhook_store       = $this->get_option('webhook_store', 'no') === 'yes';

            self::$logEnabled = $this->get_option('debug', 'no') === 'yes';

            if ($this->ipn_hash === '') {
                $this->ipn_hash = bin2hex(random_bytes(12));
            }

            if (function_exists('add_action')) {
                if (function_exists('is_admin') && is_admin()) {
                    add_action('woocommerce_update_options_payment_gateways_' . $this->id, array($this, 'process_admin_options'));
                    add_action('admin_enqueue_scripts', array($this, 'admin_scripts'));
                }
                add_action('wp_enqueue_scripts', array($this, 'payment_scripts'));
                add_action('admin_notices', array($this, 'do_ssl_check'));
                add_action('woocommerce_api_remesita_pay_' . $this->ipn_hash . '_ipn', array($this, 'handle_ipn'));
                add_action('wp_ajax_remesita_pay_test_connection', array($this, 'ajax_test_connection'));
                add_action('wp_ajax_remesita_pay_regenerate_ipn_token', array($this, 'ajax_regenerate_ipn_token'));
            }
        }

        /**
         * Returns the active HMAC-SHA256 signing secret (custom override or merchant API Secret).
         */
        public function get_effective_webhook_secret(): string
        {
            return $this->webhook_secret !== '' ? $this->webhook_secret : $this->api_secret;
        }

        public function admin_scripts($hook = ''): void
        {
            if (!isset($_GET['page'], $_GET['section']) || $_GET['page'] !== 'wc-settings' || $_GET['section'] !== $this->id) {
                return;
            }
            if (!defined('REMESITA_PAY_PLUGIN_FILE') || !function_exists('plugins_url')) {
                return;
            }

            if (function_exists('wp_enqueue_style')) {
                wp_enqueue_style(
                    'remesita-pay-admin',
                    plugins_url('assets/css/remesita-pay-admin.css', REMESITA_PAY_PLUGIN_FILE),
                    array(),
                    REMESITA_PAY_FOR_WOOCOMMERCE_VERSION
                );
            }

            if (function_exists('wp_enqueue_script')) {
                wp_enqueue_script(
                    'remesita-pay-admin',
                    plugins_url('assets/js/remesita-pay-admin.js', REMESITA_PAY_PLUGIN_FILE),
                    array(),
                    REMESITA_PAY_FOR_WOOCOMMERCE_VERSION,
                    true
                );

                if (function_exists('wp_localize_script')) {
                    wp_localize_script(
                        'remesita-pay-admin',
                        'remesitaPayAdmin',
                        array(
                            'ajaxUrl'    => function_exists('admin_url') ? admin_url('admin-ajax.php') : '',
                            'testNonce'  => function_exists('wp_create_nonce') ? wp_create_nonce('remesita_pay_test_connection') : '',
                            'regenNonce' => function_exists('wp_create_nonce') ? wp_create_nonce('remesita_pay_regenerate_ipn_token') : '',
                            'i18n'       => array(
                                'showSecret'         => __('Show', 'remesita-pay-for-woocommerce'),
                                'hideSecret'         => __('Hide', 'remesita-pay-for-woocommerce'),
                                'checkingConnection' => __('Testing authentication & business units with Remesita API...', 'remesita-pay-for-woocommerce'),
                                'connected'          => __('Connected to Remesita API', 'remesita-pay-for-woocommerce'),
                                'connectionFailed'   => __('Connection failed', 'remesita-pay-for-woocommerce'),
                                'networkError'       => __('Network error while communicating with WordPress/Remesita.', 'remesita-pay-for-woocommerce'),
                                'accountLabel'       => __('Account', 'remesita-pay-for-woocommerce'),
                                'businessesLabel'    => __('Business Units', 'remesita-pay-for-woocommerce'),
                                'matchedUnitLabel'   => __('Matched Unit', 'remesita-pay-for-woocommerce'),
                                'latencyLabel'       => __('Latency', 'remesita-pay-for-woocommerce'),
                                'copied'             => __('Copied!', 'remesita-pay-for-woocommerce'),
                                'confirmRegenerate'  => __('Regenerating your IPN endpoint token will invalidate the previous callback URL. Update any custom webhook rules afterward. Continue?', 'remesita-pay-for-woocommerce'),
                                'regenerating'       => __('Regenerating token...', 'remesita-pay-for-woocommerce'),
                                'regenerated'        => __('IPN token updated.', 'remesita-pay-for-woocommerce'),
                                'regenFailed'        => __('Could not regenerate IPN token.', 'remesita-pay-for-woocommerce'),
                            ),
                        )
                    );
                }
            }
        }

        public function init_form_fields()
        {
            $this->form_fields = include dirname(__DIR__) . '/settings.php';
        }

        /**
         * Strips deprecated/unsupported payment methods when saving settings.
         *
         * @param string $key
         * @param mixed  $value
         * @return array<int, string>
         */
        public function validate_payment_methods_field($key, $value): array
        {
            return Remesita_Text_Sanitizer::filterSupportedMethods($value);
        }

        public function is_available()
        {
            if ($this->enabled !== 'yes') {
                return false;
            }
            if ($this->business_unit_id === '' || $this->api_key === '' || $this->api_secret === '') {
                return false;
            }

            return parent::is_available();
        }

        public function build_client(): RemesitaClient
        {
            $config = array(
                'apiKey'     => $this->api_key,
                'apiSecret'  => $this->api_secret,
                'timeout'    => 30.0,
                'maxRetries' => 2,
                'transport'  => $this->customTransport ?? new Remesita_WP_Http_Transport(),
            );

            if ($this->customSleeper !== null) {
                $config['sleeper'] = $this->customSleeper;
            }

            return new RemesitaClient($config);
        }

        public function get_ipn_url(): string
        {
            $callback = 'remesita_pay_' . $this->ipn_hash . '_ipn';
            if (function_exists('WC') && WC() && method_exists(WC(), 'api_request_url')) {
                return (string) WC()->api_request_url($callback);
            }
            if (function_exists('home_url')) {
                return (string) home_url('/wc-api/' . $callback);
            }

            return '/wc-api/' . $callback;
        }

        public function payment_fields()
        {
            if ($this->description !== '') {
                echo wpautop(wp_kses_post($this->description));
            }
        }

        public function payment_scripts()
        {
            if (function_exists('is_cart') && function_exists('is_checkout')) {
                if (!is_cart() && !is_checkout() && !isset($_GET['pay_for_order'])) {
                    return;
                }
            }

            if ($this->enabled !== 'yes' || $this->api_key === '' || $this->api_secret === '' || $this->business_unit_id === '') {
                return;
            }

            if (function_exists('wp_enqueue_style') && defined('REMESITA_PAY_PLUGIN_FILE')) {
                wp_enqueue_style(
                    'remesita-pay-gateway-styles',
                    plugins_url('assets/remesita-pay-styles.css', REMESITA_PAY_PLUGIN_FILE),
                    array(),
                    REMESITA_PAY_FOR_WOOCOMMERCE_VERSION
                );
            }
        }

        public function admin_options()
        {
            $logoUrl = defined('REMESITA_PAY_PLUGIN_FILE') && function_exists('plugins_url')
                ? plugins_url('assets/remesita-pay.png', REMESITA_PAY_PLUGIN_FILE)
                : '';
            $backUrl = function_exists('admin_url')
                ? admin_url('admin.php?page=wc-settings&tab=checkout')
                : '#';
            $ipnUrl = $this->get_ipn_url();
            $version = defined('REMESITA_PAY_FOR_WOOCOMMERCE_VERSION') ? REMESITA_PAY_FOR_WOOCOMMERCE_VERSION : '2.0.0';
            $isSsl = function_exists('is_ssl') ? is_ssl() : false;
            $hasCreds = $this->business_unit_id !== '' && $this->api_key !== '' && $this->api_secret !== '';
            $isStrictHmac = $this->hmac_mode === 'strict';
            $usingCustomSecret = $this->webhook_secret !== '';
            $effectiveSecretReady = $this->get_effective_webhook_secret() !== '';
            $escapeAttr = function_exists('esc_attr') ? 'esc_attr' : 'esc_html';
            ?>
            <div class="remesita-admin-wrap">
                <div class="remesita-hero">
                    <div class="remesita-hero-top">
                        <div class="remesita-brand">
                            <?php if ($logoUrl !== '') : ?>
                                <div class="remesita-brand-logo">
                                    <img src="<?php echo esc_url($logoUrl); ?>" alt="RemesitaPay" />
                                </div>
                            <?php endif; ?>
                            <div class="remesita-brand-text">
                                <h2>
                                    <?php echo esc_html__('RemesitaPay for WooCommerce', 'remesita-pay-for-woocommerce'); ?>
                                    <span class="remesita-version-badge">v<?php echo esc_html($version); ?></span>
                                </h2>
                                <p><?php echo esc_html($this->method_description); ?></p>
                            </div>
                        </div>
                        <div class="remesita-hero-links">
                            <a class="remesita-hero-link" href="<?php echo esc_url($backUrl); ?>">
                                &larr; <?php echo esc_html__('All Payments', 'remesita-pay-for-woocommerce'); ?>
                            </a>
                            <a class="remesita-hero-link" href="https://remesita.com/business/developer" target="_blank" rel="noopener noreferrer">
                                <?php echo esc_html__('Developer Portal', 'remesita-pay-for-woocommerce'); ?> &#8599;
                            </a>
                            <a class="remesita-hero-link" href="https://remesita.com/api-docs" target="_blank" rel="noopener noreferrer">
                                <?php echo esc_html__('API Docs', 'remesita-pay-for-woocommerce'); ?> &#8599;
                            </a>
                            <a class="remesita-hero-link" href="https://github.com/REMEXFULAP/remesita-sdks" target="_blank" rel="noopener noreferrer">
                                <?php echo esc_html__('Official SDKs', 'remesita-pay-for-woocommerce'); ?> &#8599;
                            </a>
                        </div>
                    </div>

                    <div class="remesita-status-strip">
                        <span class="remesita-pill <?php echo $this->enabled === 'yes' ? 'remesita-pill--ok' : 'remesita-pill--muted'; ?>">
                            <span class="remesita-pill-dot"></span>
                            <?php echo $this->enabled === 'yes'
                                ? esc_html__('Gateway Enabled', 'remesita-pay-for-woocommerce')
                                : esc_html__('Gateway Disabled', 'remesita-pay-for-woocommerce'); ?>
                        </span>
                        <span class="remesita-pill <?php echo $this->sandbox ? 'remesita-pill--warn' : 'remesita-pill--ok'; ?>">
                            <span class="remesita-pill-dot"></span>
                            <?php echo $this->sandbox
                                ? esc_html__('Sandbox Mode', 'remesita-pay-for-woocommerce')
                                : esc_html__('Live Environment', 'remesita-pay-for-woocommerce'); ?>
                        </span>
                        <span class="remesita-pill <?php echo $isSsl ? 'remesita-pill--ok' : 'remesita-pill--warn'; ?>">
                            <span class="remesita-pill-dot"></span>
                            <?php echo $isSsl
                                ? esc_html__('HTTPS / SSL Active', 'remesita-pay-for-woocommerce')
                                : esc_html__('SSL Recommended', 'remesita-pay-for-woocommerce'); ?>
                        </span>
                        <span class="remesita-pill <?php echo ($isStrictHmac && $effectiveSecretReady) ? 'remesita-pill--ok' : 'remesita-pill--warn'; ?>">
                            <span class="remesita-pill-dot"></span>
                            <?php echo $isStrictHmac
                                ? esc_html__('HMAC-SHA256 Strict', 'remesita-pay-for-woocommerce')
                                : esc_html__('HMAC-SHA256 Transition', 'remesita-pay-for-woocommerce'); ?>
                        </span>
                        <span class="remesita-pill remesita-pill--info">
                            <span class="remesita-pill-dot"></span>
                            <?php echo esc_html__('HPOS &amp; Blocks Ready', 'remesita-pay-for-woocommerce'); ?>
                        </span>
                    </div>
                </div>

                <div class="remesita-ops-grid">
                    <div class="remesita-card">
                        <div class="remesita-card-header">
                            <div>
                                <h3 class="remesita-card-title"><?php echo esc_html__('Live API Diagnostics', 'remesita-pay-for-woocommerce'); ?></h3>
                                <p class="remesita-card-subtitle"><?php echo esc_html__('Verify OAuth credentials, KYC status, latency, and active business unit ownership in real time.', 'remesita-pay-for-woocommerce'); ?></p>
                            </div>
                            <span class="remesita-card-badge"><?php echo $hasCreds ? esc_html__('Ready', 'remesita-pay-for-woocommerce') : esc_html__('Setup', 'remesita-pay-for-woocommerce'); ?></span>
                        </div>

                        <div class="remesita-checklist">
                            <div class="remesita-check-item">
                                <span class="remesita-check-mark <?php echo $this->business_unit_id !== '' ? 'remesita-check-mark--ok' : 'remesita-check-mark--missing'; ?>">
                                    <?php echo $this->business_unit_id !== '' ? '&#10003;' : '!'; ?>
                                </span>
                                <span><?php echo esc_html__('Business Unit ID', 'remesita-pay-for-woocommerce'); ?></span>
                            </div>
                            <div class="remesita-check-item">
                                <span class="remesita-check-mark <?php echo $this->api_key !== '' ? 'remesita-check-mark--ok' : 'remesita-check-mark--missing'; ?>">
                                    <?php echo $this->api_key !== '' ? '&#10003;' : '!'; ?>
                                </span>
                                <span><?php echo esc_html__('API Key', 'remesita-pay-for-woocommerce'); ?></span>
                            </div>
                            <div class="remesita-check-item">
                                <span class="remesita-check-mark <?php echo $this->api_secret !== '' ? 'remesita-check-mark--ok' : 'remesita-check-mark--missing'; ?>">
                                    <?php echo $this->api_secret !== '' ? '&#10003;' : '!'; ?>
                                </span>
                                <span><?php echo esc_html__('API Secret', 'remesita-pay-for-woocommerce'); ?></span>
                            </div>
                            <div class="remesita-check-item">
                                <span class="remesita-check-mark <?php echo $effectiveSecretReady ? 'remesita-check-mark--ok' : 'remesita-check-mark--missing'; ?>">
                                    <?php echo $effectiveSecretReady ? '&#10003;' : '!'; ?>
                                </span>
                                <span><?php echo esc_html__('HMAC Signing Key', 'remesita-pay-for-woocommerce'); ?></span>
                            </div>
                        </div>

                        <div class="remesita-actions-row">
                            <button type="button" class="button remesita-btn-primary" id="remesita-pay-test-btn">
                                <?php echo esc_html__('Test Remesita API Connection', 'remesita-pay-for-woocommerce'); ?>
                            </button>
                        </div>
                        <div id="remesita-pay-test-status" class="remesita-diag-result" aria-live="polite"></div>
                    </div>

                    <div class="remesita-card">
                        <div class="remesita-card-header">
                            <div>
                                <h3 class="remesita-card-title"><?php echo esc_html__('Webhook &amp; HMAC-SHA256 Endpoint', 'remesita-pay-for-woocommerce'); ?></h3>
                                <p class="remesita-card-subtitle"><?php echo esc_html__('Automatically sent per payment link and signed with X-Remesita-Signature.', 'remesita-pay-for-woocommerce'); ?></p>
                            </div>
                            <span class="remesita-card-badge">HMAC-SHA256</span>
                        </div>

                        <div class="remesita-url-box">
                            <code id="remesita-pay-ipn-url" class="remesita-url-code"><?php echo esc_html($ipnUrl); ?></code>
                            <button type="button" class="button remesita-btn-secondary" id="remesita-pay-copy-ipn">
                                <?php echo esc_html__('Copy URL', 'remesita-pay-for-woocommerce'); ?>
                            </button>
                        </div>

                        <div class="remesita-actions-row">
                            <button type="button" class="button remesita-btn-secondary" id="remesita-pay-regen-ipn">
                                <?php echo esc_html__('Regenerate IPN Token', 'remesita-pay-for-woocommerce'); ?>
                            </button>
                            <span id="remesita-pay-regen-status" class="remesita-regen-status" aria-live="polite"></span>
                        </div>

                        <div class="remesita-meta-grid">
                            <div>
                                <span class="remesita-meta-label"><?php echo esc_html__('Signature Header', 'remesita-pay-for-woocommerce'); ?></span>
                                <span class="remesita-meta-value"><code>X-Remesita-Signature</code></span>
                            </div>
                            <div>
                                <span class="remesita-meta-label"><?php echo esc_html__('Verification Key Source', 'remesita-pay-for-woocommerce'); ?></span>
                                <span class="remesita-meta-value">
                                    <?php if ($usingCustomSecret) : ?>
                                        <?php echo esc_html__('Custom Webhook Secret Override', 'remesita-pay-for-woocommerce'); ?>
                                    <?php elseif ($this->api_secret !== '') : ?>
                                        <?php echo esc_html__('API Secret (Automatic)', 'remesita-pay-for-woocommerce'); ?>
                                    <?php else : ?>
                                        <?php echo esc_html__('Not Configured', 'remesita-pay-for-woocommerce'); ?>
                                    <?php endif; ?>
                                </span>
                            </div>
                            <div>
                                <span class="remesita-meta-label"><?php echo esc_html__('Replay Tolerance', 'remesita-pay-for-woocommerce'); ?></span>
                                <span class="remesita-meta-value"><?php echo esc_html__('300 seconds (signed timestamp + HMAC hex)', 'remesita-pay-for-woocommerce'); ?></span>
                            </div>
                            <div>
                                <span class="remesita-meta-label"><?php echo esc_html__('Server API Confirmation', 'remesita-pay-for-woocommerce'); ?></span>
                                <span class="remesita-meta-value">
                                    <?php echo $this->verify_ipn_with_api
                                        ? esc_html__('Enabled (GET /operation/order)', 'remesita-pay-for-woocommerce')
                                        : esc_html__('Disabled', 'remesita-pay-for-woocommerce'); ?>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="remesita-settings-card" data-gateway-id="<?php echo $escapeAttr($this->id); ?>">
                    <table class="form-table">
                        <?php $this->generate_settings_html(); ?>
                    </table>
                </div>
            </div>
            <?php
        }

        public function ajax_test_connection()
        {
            if (function_exists('check_ajax_referer')) {
                check_ajax_referer('remesita_pay_test_connection', 'nonce');
            }
            if (function_exists('current_user_can') && !current_user_can('manage_woocommerce')) {
                wp_send_json_error(array('message' => __('Unauthorized.', 'remesita-pay-for-woocommerce')), 403);
            }

            if ($this->api_key === '' || $this->api_secret === '') {
                wp_send_json_error(array(
                    'message' => __('Save your API Key and API Secret before testing the connection.', 'remesita-pay-for-woocommerce'),
                ), 400);
            }

            $startedAt = microtime(true);
            try {
                $client = $this->build_client();
                $profile = $client->account->me();
                $businesses = $client->account->listBusinesses();
                $latencyMs = (int) round((microtime(true) - $startedAt) * 1000);
                $email = isset($profile['email']) ? sanitize_text_field((string) $profile['email']) : 'verified account';

                $businessList = is_array($businesses) ? $businesses : array();
                $matchedBusiness = null;
                if ($this->business_unit_id !== '') {
                    foreach ($businessList as $bu) {
                        if (!is_array($bu)) {
                            continue;
                        }
                        foreach (array('id', 'uid', 'uuid', 'code') as $idKey) {
                            if (isset($bu[$idKey]) && (string) $bu[$idKey] === $this->business_unit_id) {
                                $matchedBusiness = $bu;
                                break 2;
                            }
                        }
                    }
                }

                $businessMatched = $matchedBusiness !== null;
                $businessName = $businessMatched
                    ? sanitize_text_field((string) ($matchedBusiness['name'] ?? ($matchedBusiness['title'] ?? $this->business_unit_id)))
                    : '';
                $businessStatus = $businessMatched
                    ? sanitize_text_field((string) ($matchedBusiness['status'] ?? ''))
                    : '';

                $warning = ($this->business_unit_id !== '' && !$businessMatched)
                    || ($businessStatus !== '' && strtolower($businessStatus) !== 'approved');

                $message = $businessMatched
                    ? sprintf(
                        __('Authenticated as %s and verified Business Unit "%s".', 'remesita-pay-for-woocommerce'),
                        $email,
                        $businessName
                    )
                    : ($this->business_unit_id !== ''
                        ? sprintf(
                            __('Authenticated as %s, but Business Unit ID "%s" was not found among %d units on this account.', 'remesita-pay-for-woocommerce'),
                            $email,
                            sanitize_text_field($this->business_unit_id),
                            count($businessList)
                        )
                        : sprintf(
                            __('Authenticated as %s (%d business units available).', 'remesita-pay-for-woocommerce'),
                            $email,
                            count($businessList)
                        ));

                wp_send_json_success(array(
                    'message'          => $message,
                    'email'            => $email,
                    'business_count'   => count($businessList),
                    'business_unit_id' => sanitize_text_field($this->business_unit_id),
                    'business_matched' => $businessMatched,
                    'business_name'    => $businessName,
                    'business_status'  => $businessStatus,
                    'business_warning' => $warning,
                    'latency_ms'       => $latencyMs,
                ));
            } catch (KycRequiredException $e) {
                wp_send_json_error(array(
                    'message' => __('KYC verification is required on this Remesita account.', 'remesita-pay-for-woocommerce'),
                ), 403);
            } catch (RemesitaException $e) {
                wp_send_json_error(array(
                    'message' => sanitize_text_field($e->getMessage()),
                ), 400);
            }
        }

        public function ajax_regenerate_ipn_token(): void
        {
            if (function_exists('check_ajax_referer')) {
                check_ajax_referer('remesita_pay_regenerate_ipn_token', 'nonce');
            }
            if (function_exists('current_user_can') && !current_user_can('manage_woocommerce')) {
                wp_send_json_error(array('message' => __('Unauthorized.', 'remesita-pay-for-woocommerce')), 403);
            }

            $newHash = bin2hex(random_bytes(12));
            $this->ipn_hash = $newHash;
            $this->update_option('ipn_hash', $newHash);

            wp_send_json_success(array(
                'ipn_hash' => $newHash,
                'ipn_url'  => $this->get_ipn_url(),
                'message'  => __('IPN endpoint token rotated and saved.', 'remesita-pay-for-woocommerce'),
            ));
        }

        /**
         * Creates a Remesita hosted payment link for the WooCommerce order and returns redirect instructions.
         *
         * @param int $order_id
         * @return array<string, string>|null
         */
        public function process_payment($order_id)
        {
            $order_id = absint($order_id);
            if (!$order_id) {
                $this->add_checkout_notice(__('Invalid order ID.', 'remesita-pay-for-woocommerce'), 'error');
                return null;
            }

            $order = wc_get_order($order_id);
            if (!$order) {
                $this->add_checkout_notice(__('Order could not be found.', 'remesita-pay-for-woocommerce'), 'error');
                return null;
            }

            try {
                $data = $this->create_payment_link($order);
            } catch (KycRequiredException $e) {
                self::log('Remesita KYC required: ' . $e->getMessage(), 'error');
                $this->add_checkout_notice(__('Payment gateway account verification is pending. Please contact the store owner.', 'remesita-pay-for-woocommerce'), 'error');
                return array('result' => 'failure');
            } catch (AuthenticationException $e) {
                self::log('Remesita authentication error: ' . $e->getMessage(), 'error');
                $this->add_checkout_notice(__('Could not authenticate with RemesitaPay. Please try again shortly.', 'remesita-pay-for-woocommerce'), 'error');
                return array('result' => 'failure');
            } catch (ValidationException $e) {
                self::log('Remesita validation error: ' . $e->getMessage(), 'error');
                $this->add_checkout_notice(__('Payment details could not be validated by RemesitaPay.', 'remesita-pay-for-woocommerce'), 'error');
                return array('result' => 'failure');
            } catch (RemesitaException $e) {
                self::log('Remesita API error generating payment link: ' . $e->getMessage(), 'error');
                $this->add_checkout_notice(__('Unable to generate RemesitaPay checkout link. Please try again.', 'remesita-pay-for-woocommerce'), 'error');
                return array('result' => 'failure');
            }

            if (empty($data['link'])) {
                self::log('Remesita API returned no checkout link.', 'error');
                $this->add_checkout_notice(__('Unable to generate RemesitaPay checkout link. Please try again.', 'remesita-pay-for-woocommerce'), 'error');
                return array('result' => 'failure');
            }

            $paymentUrl = (string) $data['link'];
            $reference  = isset($data['reference']) ? sanitize_text_field((string) $data['reference']) : '';
            $cutId      = isset($data['cutid']) ? sanitize_text_field((string) $data['cutid']) : '';

            $order->add_order_note(
                sprintf(
                    /* translators: %s: Remesita checkout URL */
                    __('RemesitaPay payment link generated: %s', 'remesita-pay-for-woocommerce'),
                    esc_url_raw($paymentUrl)
                )
            );
            self::log('Payment link generated for order #' . $order->get_id() . ': ' . $paymentUrl);

            if ($reference !== '') {
                $order->update_meta_data('_remesita_payment_reference', $reference);
                $order->update_meta_data('external_payment_reference', $reference);
            }
            if ($cutId !== '') {
                $order->update_meta_data('_remesita_cut_id', $cutId);
            }
            $order->update_meta_data('_remesita_payment_link', esc_url_raw($paymentUrl));
            $order->update_status('pending', __('Awaiting RemesitaPay payment.', 'remesita-pay-for-woocommerce'));
            $order->save();

            return array(
                'result'   => 'success',
                'redirect' => $paymentUrl,
            );
        }

        /**
         * Calls POST /rest/v1/payment-link via the Remesita PHP SDK.
         *
         * @param WC_Order $order
         * @return array<string, mixed>
         */
        private function create_payment_link($order): array
        {
            $itemCount = method_exists($order, 'get_item_count') ? (int) $order->get_item_count() : 1;
            $storeName = function_exists('get_bloginfo') ? trim((string) get_bloginfo('name')) : 'Store';
            $concept = Remesita_Text_Sanitizer::cleanConcept(
                sprintf('%s Order %d %d items', $storeName, $order->get_id(), max(1, $itemCount))
            );
            if ($concept === '') {
                $concept = 'Order ' . $order->get_id();
            }

            $cancelUrl = function_exists('wc_get_checkout_url')
                ? wc_get_checkout_url()
                : (function_exists('wc_get_cart_url') ? wc_get_cart_url() : '');

            $payload = array(
                'businessUnitId' => $this->business_unit_id,
                'amount'         => (float) $order->get_total(),
                'concept'        => $concept,
                'ipnUrl'         => $this->get_ipn_url(),
                'successUrl'     => $this->get_return_url($order),
                'cancelUrl'      => $cancelUrl,
                'customId'       => 'WP' . $order->get_id(),
                'sandbox'        => $this->sandbox,
                'feeAssumedBy'   => $this->fee_assumed_by,
                'payerName'      => trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name()),
                'payerPhone'     => (string) $order->get_billing_phone(),
                'payerEmail'     => (string) $order->get_billing_email(),
            );

            // Filter strictly via supported-methods allowlist; omit if all business methods are allowed.
            $methods = Remesita_Text_Sanitizer::filterSupportedMethods($this->payment_methods);
            if (!empty($methods)) {
                $payload['methods'] = $methods;
            }

            return $this->build_client()->paymentLinks->create($payload);
        }

        /**
         * Entry point hooked into WooCommerce API endpoint (`wc-api/remesita_pay_<hash>_ipn`).
         */
        public function handle_ipn()
        {
            $rawBody = file_get_contents('php://input');
            $headers = $this->collect_request_headers();
            $result  = $this->process_ipn_payload($rawBody === false ? '' : $rawBody, $headers);

            if (function_exists('status_header')) {
                status_header((int) $result['status']);
            } else {
                http_response_code((int) $result['status']);
            }

            if (function_exists('wp_send_json')) {
                wp_send_json($result['body'], (int) $result['status']);
            }

            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($result['body']);
            exit;
        }

        /**
         * Pure testable IPN handler validating HMAC signature, order ownership, remote API state/amount, and idempotency.
         *
         * @param string               $rawBody
         * @param array<string,string> $headers
         * @return array{status:int, body:array<string,mixed>}
         */
        public function process_ipn_payload(string $rawBody, array $headers = array()): array
        {
            if ($rawBody === '') {
                self::log('IPN error: Empty request body.', 'error');
                return array('status' => 400, 'body' => array('ok' => false, 'error' => 'Empty request body'));
            }

            $data = json_decode($rawBody, true);
            if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
                self::log('IPN error: Invalid JSON payload: ' . json_last_error_msg(), 'error');
                return array('status' => 400, 'body' => array('ok' => false, 'error' => 'Invalid JSON payload'));
            }

            // 1. Cryptographic HMAC-SHA256 verification (custom override or merchant API Secret).
            $effectiveSecret = $this->get_effective_webhook_secret();
            $signature       = $this->extract_signature_header($headers);
            $hmacVerified    = false;

            if ($this->hmac_mode === 'strict') {
                if ($effectiveSecret === '') {
                    self::log('IPN error: Webhook HMAC signing secret is not configured.', 'error');
                    return array('status' => 401, 'body' => array('ok' => false, 'error' => 'Webhook signing secret is not configured'));
                }
                if ($signature === '' || !WebhookVerifier::verifySignature($rawBody, $signature, $effectiveSecret, 300)) {
                    self::log('IPN security warning: Missing or invalid HMAC signature in strict mode.', 'warning');
                    return array('status' => 401, 'body' => array('ok' => false, 'error' => 'Invalid or missing webhook signature'));
                }
                $hmacVerified = true;
            } elseif ($signature !== '') {
                if ($effectiveSecret === '' || !WebhookVerifier::verifySignature($rawBody, $signature, $effectiveSecret, 300)) {
                    self::log('IPN security warning: HMAC signature verification failed.', 'warning');
                    return array('status' => 401, 'body' => array('ok' => false, 'error' => 'Invalid webhook signature'));
                }
                $hmacVerified = true;
            }

            $customId = isset($data['custom_id']) ? sanitize_text_field((string) $data['custom_id']) : '';
            $ref      = isset($data['ref']) ? sanitize_text_field((string) $data['ref']) : '';

            if ($customId === '' && $ref === '') {
                self::log('IPN error: Missing both custom_id and ref.', 'error');
                return array('status' => 400, 'body' => array('ok' => false, 'error' => 'Missing order identifier'));
            }

            $order = $this->resolve_order_from_ipn($customId, $ref);
            if (!$order) {
                self::log(sprintf('IPN error: Order not found (custom_id=%s, ref=%s).', $customId, $ref), 'warning');
                return array('status' => 404, 'body' => array('ok' => false, 'error' => 'Order not found'));
            }

            $status = isset($data['status']) ? strtolower(trim(sanitize_text_field((string) $data['status']))) : '';
            if ($status === '') {
                return array('status' => 400, 'body' => array('ok' => false, 'error' => 'Missing status'));
            }

            // Idempotency: webhooks retried after payment_complete must return 200 OK.
            if ($order->is_paid() && in_array($status, array('start', 'processing', 'paid'), true)) {
                return array('status' => 200, 'body' => array('ok' => true, 'status' => 'already_paid'));
            }

            // 2. Server-to-server verification before fulfilling paid/completed states (prevents forged callbacks).
            if (in_array($status, array('paid', 'completed'), true) && ($this->verify_ipn_with_api || !$hmacVerified)) {
                $effectiveRef = $ref !== '' ? $ref : $this->get_stored_reference($order);

                if ($effectiveRef === '') {
                    if (!$hmacVerified) {
                        self::log('IPN security error: Unsigned paid callback missing reference for order #' . $order->get_id(), 'warning');
                        $order->add_order_note(__('Rejected unverified RemesitaPay IPN notification without order reference.', 'remesita-pay-for-woocommerce'));
                        $order->save();
                        return array('status' => 403, 'body' => array('ok' => false, 'error' => 'Missing reference for server verification'));
                    }
                } else {
                    $verification = $this->verify_remote_order_status($order, $effectiveRef);
                    if ($verification !== true) {
                        return $verification;
                    }
                }
            }

            switch ($status) {
                case 'start':
                case 'processing':
                    if (!$order->is_paid()) {
                        $order->update_status('pending', __('RemesitaPay payment session started.', 'remesita-pay-for-woocommerce'));
                    }
                    $order->add_order_note(__('Payment session started at RemesitaPay checkout.', 'remesita-pay-for-woocommerce'));
                    break;

                case 'paid':
                    $effectiveRef = $ref !== '' ? $ref : $this->get_stored_reference($order);
                    $order->payment_complete($effectiveRef);
                    if ($effectiveRef !== '') {
                        $order->update_meta_data('_remesita_payment_reference', $effectiveRef);
                        $order->update_meta_data('external_payment_reference', $effectiveRef);
                    }
                    $order->add_order_note(__('Payment confirmed via verified RemesitaPay IPN.', 'remesita-pay-for-woocommerce'));
                    $this->append_payer_note($order, $data);
                    $this->maybe_append_webhook_note($order, $data);
                    if (function_exists('WC') && WC() && WC()->cart) {
                        WC()->cart->empty_cart();
                    }
                    break;

                case 'payment_review':
                    if (!$order->is_paid()) {
                        $order->update_status('on-hold', __('Payment is under compliance review at RemesitaPay.', 'remesita-pay-for-woocommerce'));
                    } else {
                        $order->add_order_note(__('Payment flagged under review at RemesitaPay.', 'remesita-pay-for-woocommerce'));
                    }
                    break;

                case 'completed':
                    if ($ref !== '' && $this->get_stored_reference($order) === '') {
                        $order->update_meta_data('_remesita_payment_reference', $ref);
                        $order->update_meta_data('external_payment_reference', $ref);
                    }
                    if (!$order->is_paid()) {
                        $order->payment_complete($ref !== '' ? $ref : $this->get_stored_reference($order));
                    }
                    $order->add_order_note(__('Funds settled into the Remesita business account.', 'remesita-pay-for-woocommerce'));
                    $this->maybe_append_webhook_note($order, $data);
                    break;

                case 'cancelled':
                case 'canceled':
                    $rawReason = $data['cancelReason'] ?? ($data['cancel_reason'] ?? '');
                    $reason    = sanitize_text_field((string) $rawReason);
                    if ($order->is_paid()) {
                        self::log('Ignored cancel IPN for already-paid order #' . $order->get_id(), 'warning');
                        $order->add_order_note(
                            sprintf(
                                /* translators: %s: cancellation reason */
                                __('Ignored RemesitaPay cancellation webhook on already-paid order. Reason: %s', 'remesita-pay-for-woocommerce'),
                                esc_html($reason !== '' ? $reason : 'N/A')
                            )
                        );
                    } else {
                        $order->update_status(
                            'cancelled',
                            trim(__('Payment cancelled at RemesitaPay.', 'remesita-pay-for-woocommerce') . ($reason !== '' ? ' ' . $reason : ''))
                        );
                        if ($reason !== '') {
                            $order->add_order_note(
                                sprintf(
                                    /* translators: %s: cancellation reason */
                                    __('Cancellation reason: %s', 'remesita-pay-for-woocommerce'),
                                    esc_html($reason)
                                )
                            );
                        }
                    }
                    $this->maybe_append_webhook_note($order, $data);
                    break;

                default:
                    self::log('IPN warning: Unknown status "' . $status . '"', 'warning');
                    return array('status' => 400, 'body' => array('ok' => false, 'error' => 'Unknown status'));
            }

            $order->save();

            return array('status' => 200, 'body' => array('ok' => true, 'status' => $status));
        }

        /**
         * Confirms payment state and amount with Remesita API (`GET /rest/v1/operation/order/{reference}`).
         *
         * @param WC_Order $order
         * @param string   $reference
         * @return true|array{status:int, body:array<string,mixed>}
         */
        private function verify_remote_order_status($order, string $reference)
        {
            try {
                $remote = $this->build_client()->orders->get($reference);
            } catch (RemesitaException $e) {
                self::log('IPN API verification failed for ' . $reference . ': ' . $e->getMessage(), 'error');
                return array(
                    'status' => 502,
                    'body'   => array('ok' => false, 'error' => 'Unable to verify order against Remesita API'),
                );
            }

            $remotePayload = isset($remote['order']) && is_array($remote['order']) ? $remote['order'] : $remote;
            $remoteStatus  = strtolower(trim((string) ($remotePayload['status'] ?? ($remotePayload['state'] ?? ''))));
            $paidFlag      = !empty($remotePayload['paid']);
            $paidStatuses  = array('paid', 'completed', 'settled', 'approved', 'success', 'succeeded');

            if (!$paidFlag && !in_array($remoteStatus, $paidStatuses, true)) {
                self::log(
                    sprintf('IPN spoof guard: Remote order %s status is "%s" (not paid).', $reference, $remoteStatus),
                    'warning'
                );
                $order->add_order_note(
                    sprintf(
                        __('Blocked unconfirmed RemesitaPay IPN for reference %s (remote status: %s).', 'remesita-pay-for-woocommerce'),
                        esc_html($reference),
                        esc_html($remoteStatus !== '' ? $remoteStatus : 'unknown')
                    )
                );
                $order->save();

                return array('status' => 403, 'body' => array('ok' => false, 'error' => 'Remote order is not paid'));
            }

            $remoteAmountRaw = $remotePayload['amount'] ?? ($remotePayload['totalAmount'] ?? ($remotePayload['total'] ?? null));
            if (is_numeric($remoteAmountRaw)) {
                $remoteAmount = (float) $remoteAmountRaw;
                $orderTotal   = (float) $order->get_total();
                if ($remoteAmount > 0 && ($remoteAmount + 0.02) < $orderTotal) {
                    self::log(
                        sprintf('IPN amount mismatch for %s: remote=%.2f < expected=%.2f', $reference, $remoteAmount, $orderTotal),
                        'warning'
                    );
                    $order->add_order_note(
                        sprintf(
                            __('Blocked RemesitaPay IPN amount mismatch for %s (received %.2f, expected %.2f).', 'remesita-pay-for-woocommerce'),
                            esc_html($reference),
                            $remoteAmount,
                            $orderTotal
                        )
                    );
                    $order->save();

                    return array('status' => 403, 'body' => array('ok' => false, 'error' => 'Remote order amount mismatch'));
                }
            }

            return true;
        }

        /**
         * Processes full or partial refunds through POST /rest/v1/payment/refund.
         *
         * @param int        $order_id
         * @param float|null $amount
         * @param string     $reason
         * @return bool|WP_Error
         */
        public function process_refund($order_id, $amount = null, $reason = '')
        {
            $order = wc_get_order(absint($order_id));
            if (!$order) {
                return new WP_Error('remesita_refund_order_missing', __('Order not found.', 'remesita-pay-for-woocommerce'));
            }

            $reference = $this->get_stored_reference($order);
            if ($reference === '') {
                return new WP_Error('remesita_refund_missing_ref', __('No Remesita payment reference found on this order.', 'remesita-pay-for-woocommerce'));
            }

            $numericAmount = $amount === null ? (float) $order->get_total() : (float) $amount;
            if ($numericAmount <= 0) {
                return new WP_Error('remesita_refund_invalid_amount', __('Refund amount must be positive.', 'remesita-pay-for-woocommerce'));
            }

            try {
                $client = $this->build_client();
                $client->auth->authenticate();
                $token = $client->getAccessToken();

                $payload = array(
                    'businessUnitId' => $this->business_unit_id,
                    'reference'      => $reference,
                    'amount'         => $numericAmount,
                    'reason'         => Remesita_Text_Sanitizer::cleanConcept($reason !== '' ? $reason : ('Refund order ' . $order->get_id())),
                );

                $transport = $this->customTransport ?? new Remesita_WP_Http_Transport();
                $response  = $transport->send(
                    'POST',
                    rtrim($client->getConfig()->getBaseUrl(), '/') . '/rest/v1/payment/refund',
                    array(
                        'Accept'        => 'application/json',
                        'Content-Type'  => 'application/json',
                        'Authorization' => 'Bearer ' . (string) $token,
                    ),
                    json_encode($payload) ?: '{}',
                    30.0
                );

                $body       = json_decode($response->getBody(), true);
                $bodyArray  = is_array($body) ? $body : array();
                $statusCode = $response->getStatusCode();

                // PaymentController::refundPayment returns HTTP 200 or 410 on completed refund.
                if (in_array($statusCode, array(200, 410), true) && (!empty($bodyArray['success']) || !empty($bodyArray['id']))) {
                    $refundTxId = isset($bodyArray['id']) ? sanitize_text_field((string) $bodyArray['id']) : 'N/A';
                    $formatted  = function_exists('wc_price') ? strip_tags((string) wc_price($numericAmount)) : number_format($numericAmount, 2);
                    $order->add_order_note(
                        sprintf(
                            __('RemesitaPay refund completed (%s). Transaction ID: %s', 'remesita-pay-for-woocommerce'),
                            esc_html($formatted),
                            esc_html($refundTxId)
                        )
                    );
                    $order->save();
                    return true;
                }

                $errorMsg = isset($bodyArray['error']) && is_string($bodyArray['error'])
                    ? sanitize_text_field($bodyArray['error'])
                    : sprintf(__('Refund rejected by RemesitaPay (HTTP %d).', 'remesita-pay-for-woocommerce'), $statusCode);

                $order->add_order_note(esc_html($errorMsg));
                $order->save();
                self::log('Refund rejected: ' . $errorMsg, 'error');
                return new WP_Error('remesita_refund_failed', $errorMsg);
            } catch (RemesitaException $e) {
                $msg = sanitize_text_field($e->getMessage());
                $order->add_order_note(__('RemesitaPay refund error: ', 'remesita-pay-for-woocommerce') . esc_html($msg));
                $order->save();
                self::log('Refund exception: ' . $msg, 'error');
                return new WP_Error('remesita_refund_exception', $msg);
            }
        }

        public function do_ssl_check()
        {
            if ($this->enabled !== 'yes' || $this->sandbox) {
                return;
            }
            if (function_exists('is_ssl') && !is_ssl()) {
                echo '<div class="notice notice-warning"><p><strong>RemesitaPay:</strong> '
                    . esc_html__('HTTPS / SSL is recommended for live WooCommerce checkouts and IPN webhook delivery.', 'remesita-pay-for-woocommerce')
                    . '</p></div>';
            }
        }

        /**
         * @return WC_Order|null
         */
        private function resolve_order_from_ipn(string $customId, string $ref)
        {
            if ($customId !== '') {
                $numericId = absint(str_ireplace('WP', '', $customId));
                if ($numericId > 0) {
                    $order = wc_get_order($numericId);
                    if ($order) {
                        return $order;
                    }
                }
            }

            if ($ref !== '' && function_exists('wc_get_orders')) {
                foreach (array('_remesita_payment_reference', 'external_payment_reference') as $metaKey) {
                    $orders = wc_get_orders(array(
                        'limit'      => 1,
                        'meta_key'   => $metaKey,
                        'meta_value' => $ref,
                    ));
                    if (!empty($orders)) {
                        return $orders[0];
                    }
                }
            }

            return null;
        }

        private function get_stored_reference($order): string
        {
            $ref = (string) $order->get_meta('_remesita_payment_reference');
            if ($ref === '') {
                $ref = (string) $order->get_meta('external_payment_reference');
            }
            return trim($ref);
        }

        private function append_payer_note($order, array $data): void
        {
            if (!isset($data['customer']) || !is_array($data['customer'])) {
                return;
            }
            $name  = sanitize_text_field((string) ($data['customer']['name'] ?? ''));
            $phone = sanitize_text_field((string) ($data['customer']['phone'] ?? ''));
            $email = sanitize_email((string) ($data['customer']['email'] ?? ''));

            if ($name === '' && $phone === '' && $email === '') {
                return;
            }

            $order->add_order_note(
                sprintf(
                    "%s\n%s: %s | %s: %s | %s: %s",
                    esc_html__('Payer details:', 'remesita-pay-for-woocommerce'),
                    esc_html__('Name', 'remesita-pay-for-woocommerce'),
                    esc_html($name),
                    esc_html__('Phone', 'remesita-pay-for-woocommerce'),
                    esc_html($phone),
                    esc_html__('Email', 'remesita-pay-for-woocommerce'),
                    esc_html($email)
                )
            );
        }

        private function maybe_append_webhook_note($order, array $data): void
        {
            if (!$this->webhook_store) {
                return;
            }
            $json = function_exists('wp_json_encode')
                ? wp_json_encode($data, JSON_PRETTY_PRINT)
                : json_encode($data, JSON_PRETTY_PRINT);
            if (is_string($json)) {
                $order->add_order_note("WEBHOOK\n" . esc_html($json));
            }
        }

        /**
         * @return array<string, string>
         */
        private function collect_request_headers(): array
        {
            $headers = array();
            if (function_exists('getallheaders')) {
                $raw = getallheaders();
                if (is_array($raw)) {
                    foreach ($raw as $k => $v) {
                        $headers[strtolower((string) $k)] = (string) $v;
                    }
                }
            }
            foreach ($_SERVER as $k => $v) {
                if (strpos((string) $k, 'HTTP_') === 0) {
                    $name = strtolower(str_replace('_', '-', substr((string) $k, 5)));
                    if (!isset($headers[$name])) {
                        $headers[$name] = (string) $v;
                    }
                }
            }

            return $headers;
        }

        /**
         * @param array<string, string> $headers
         */
        private function extract_signature_header(array $headers): string
        {
            foreach ($headers as $k => $v) {
                $lower = strtolower((string) $k);
                if ($lower === 'x-remesita-signature' || $lower === 'x-qvapay-signature') {
                    return trim((string) $v);
                }
            }

            return '';
        }

        private function add_checkout_notice(string $message, string $type = 'error'): void
        {
            if (function_exists('wc_add_notice')) {
                wc_add_notice($message, $type);
            }
        }

        public static function log(string $message, string $level = 'info'): void
        {
            if (self::$logEnabled && function_exists('wc_get_logger')) {
                if (empty(self::$log)) {
                    self::$log = wc_get_logger();
                }
                self::$log->log($level, $message, array('source' => 'remesita-pay'));
            }
        }
    }
}
