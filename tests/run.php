<?php

declare(strict_types=1);

namespace {
    define('ABSPATH', __DIR__ . '/../');
    define('REMESITA_PAY_FOR_WOOCOMMERCE_VERSION', '2.0.0');

    require_once __DIR__ . '/../includes/autoload.php';
    require_once __DIR__ . '/../includes/class-remesita-text-sanitizer.php';
    require_once __DIR__ . '/../includes/class-remesita-wp-transport.php';

    if (!function_exists('__')) {
        function __(string $text, string $domain = 'default'): string { return $text; }
    }
    if (!function_exists('esc_html__')) {
        function esc_html__(string $text, string $domain = 'default'): string { return $text; }
    }
    if (!function_exists('esc_html')) {
        function esc_html(string $text): string { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }
    }
    if (!function_exists('esc_url_raw')) {
        function esc_url_raw(string $url): string { return $url; }
    }
    if (!function_exists('esc_url')) {
        function esc_url(string $url): string { return htmlspecialchars($url, ENT_QUOTES, 'UTF-8'); }
    }
    if (!function_exists('esc_js')) {
        function esc_js(string $text): string { return addslashes($text); }
    }
    if (!function_exists('wpautop')) {
        function wpautop(string $text): string { return '<p>' . $text . '</p>'; }
    }
    if (!function_exists('wp_kses_post')) {
        function wp_kses_post(string $text): string { return $text; }
    }
    if (!function_exists('sanitize_text_field')) {
        function sanitize_text_field(string $str): string { return trim(strip_tags($str)); }
    }
    if (!function_exists('sanitize_email')) {
        function sanitize_email(string $email): string { return trim($email); }
    }
    if (!function_exists('remove_accents')) {
        function remove_accents(string $text): string {
            return strtr($text, [
                'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u',
                'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U',
                'ñ' => 'n', 'Ñ' => 'N', 'ü' => 'u', 'Ü' => 'U',
            ]);
        }
    }
    if (!function_exists('absint')) {
        function absint($val): int { return abs((int) $val); }
    }
    if (!function_exists('home_url')) {
        function home_url(string $path = ''): string { return 'https://store.example.com' . $path; }
    }
    if (!function_exists('wc_get_checkout_url')) {
        function wc_get_checkout_url(): string { return 'https://store.example.com/checkout'; }
    }
    if (!function_exists('wc_price')) {
        function wc_price($price): string { return '$' . number_format((float) $price, 2); }
    }
    if (!function_exists('wc_add_notice')) {
        $GLOBALS['__wc_notices'] = [];
        function wc_add_notice(string $msg, string $type = 'success'): void {
            $GLOBALS['__wc_notices'][] = [$type, $msg];
        }
    }
    if (!function_exists('get_bloginfo')) {
        function get_bloginfo(string $show = ''): string { return 'Tienda Café #1'; }
    }
    if (!function_exists('get_option')) {
        $GLOBALS['__wp_options'] = [];
        function get_option(string $key, $default = false) {
            return $GLOBALS['__wp_options'][$key] ?? $default;
        }
    }
    if (!function_exists('wp_remote_request')) {
        function wp_remote_request(string $url, array $args = []) {
            return $GLOBALS['__mock_wp_remote']($url, $args);
        }
    }
    if (!function_exists('is_wp_error')) {
        function is_wp_error($thing): bool { return $thing instanceof WP_Error; }
    }
    if (!function_exists('wp_remote_retrieve_response_code')) {
        function wp_remote_retrieve_response_code($resp): int { return (int) ($resp['response']['code'] ?? 0); }
    }
    if (!function_exists('wp_remote_retrieve_headers')) {
        function wp_remote_retrieve_headers($resp): array { return $resp['headers'] ?? []; }
    }
    if (!function_exists('wp_remote_retrieve_body')) {
        function wp_remote_retrieve_body($resp): string { return (string) ($resp['body'] ?? ''); }
    }

    class WP_Error
    {
        private string $code;
        private string $msg;
        public function __construct(string $code, string $msg) {
            $this->code = $code;
            $this->msg = $msg;
        }
        public function get_error_message(): string { return $this->msg; }
        public function get_error_code(): string { return $this->code; }
    }

    class WC_Order
    {
        public int $id;
        public float $total;
        public string $status = 'pending';
        public bool $paid = false;
        public array $meta = [];
        public array $notes = [];
        public string $transactionId = '';

        public function __construct(int $id, float $total = 49.99)
        {
            $this->id = $id;
            $this->total = $total;
        }
        public function get_id(): int { return $this->id; }
        public function get_total(): float { return $this->total; }
        public function get_item_count(): int { return 2; }
        public function get_billing_first_name(): string { return 'Ana'; }
        public function get_billing_last_name(): string { return 'Perez'; }
        public function get_billing_phone(): string { return '+5351234567'; }
        public function get_billing_email(): string { return 'ana@example.com'; }
        public function add_order_note(string $note): void { $this->notes[] = $note; }
        public function update_status(string $status, string $note = ''): void {
            $this->status = $status;
            if ($note !== '') { $this->notes[] = $note; }
        }
        public function payment_complete(string $txId = ''): void {
            $this->paid = true;
            $this->status = 'processing';
            $this->transactionId = $txId;
        }
        public function is_paid(): bool { return $this->paid; }
        public function update_meta_data(string $key, $value): void { $this->meta[$key] = $value; }
        public function get_meta(string $key, bool $single = true) { return $this->meta[$key] ?? ''; }
        public function save(): int { return $this->id; }
    }

    $GLOBALS['__mock_orders'] = [];
    function wc_get_order(int $id): ?WC_Order { return $GLOBALS['__mock_orders'][$id] ?? null; }
    function wc_get_orders(array $args): array {
        $key = $args['meta_key'] ?? '';
        $val = $args['meta_value'] ?? '';
        foreach ($GLOBALS['__mock_orders'] as $order) {
            if (($order->meta[$key] ?? null) === $val) {
                return [$order];
            }
        }
        return [];
    }

    class WC_Payment_Gateway
    {
        public string $id = '';
        public string $icon = '';
        public bool $has_fields = false;
        public string $method_title = '';
        public string $method_description = '';
        public array $supports = [];
        public array $form_fields = [];
        public array $settings = [];
        public string $title = '';
        public string $description = '';
        public string $enabled = 'no';

        public function init_settings(): void
        {
            $this->settings = $GLOBALS['__wp_options']['woocommerce_' . $this->id . '_settings'] ?? [];
        }
        public function get_option(string $key, $default = '')
        {
            return $this->settings[$key] ?? $default;
        }
        public function update_option(string $key, $value = ''): bool
        {
            $this->settings[$key] = $value;
            return true;
        }
        public function generate_settings_html($form_fields = array(), $echo = true): string
        {
            $html = '<tr><th>Mock Setting</th><td><input type="text" /></td></tr>';
            if ($echo) {
                echo $html;
                return '';
            }
            return $html;
        }
        public function is_available() { return $this->enabled === 'yes'; }
        public function get_return_url($order): string { return 'https://store.example.com/order-received/' . $order->get_id(); }
    }
}

namespace Automattic\WooCommerce\Blocks\Payments\Integrations {
    abstract class AbstractPaymentMethodType
    {
        protected array $settings = [];
        protected function get_setting(string $name, $default = '')
        {
            return $this->settings[$name] ?? $default;
        }
    }
}

namespace {
    use Remesita\Http\HttpResponse;
    use Remesita\Http\HttpTransportInterface;
    use Remesita\Webhooks\WebhookVerifier;

    require_once __DIR__ . '/../includes/class-wc-remesita-pay-gateway.php';
    require_once __DIR__ . '/../includes/class-wc-remesita-pay-blocks.php';

    class MockSdkTransport implements HttpTransportInterface
    {
        public array $requests = [];
        private $handler;
        public function __construct(callable $handler) { $this->handler = $handler; }
        public function send(string $method, string $url, array $headers, ?string $body, float $timeout): HttpResponse {
            $this->requests[] = compact('method', 'url', 'headers', 'body', 'timeout');
            return ($this->handler)($method, $url, $headers, $body, $timeout);
        }
    }

    function assertTrue(bool $cond, string $msg): void {
        if (!$cond) { throw new RuntimeException('Assertion failed: ' . $msg); }
    }
    function assertSame($expected, $actual, string $msg): void {
        if ($expected !== $actual) {
            throw new RuntimeException(sprintf('%s (expected %s, got %s)', $msg, var_export($expected, true), var_export($actual, true)));
        }
    }

    // 1. Text sanitizer + unsupported payment method filtering
    assertSame('Tienda Cafe 1', Remesita_Text_Sanitizer::cleanConcept('Tienda Café #1!'), 'cleanConcept removes accents and punctuation');
    assertSame(['REMWALLET', 'ZELLE'], Remesita_Text_Sanitizer::filterSupportedMethods(['PREPAIDCARDBALANCE', 'remwallet', 'ZELLE', 'UNKNOWN']), 'filterSupportedMethods strips legacy unsupported methods');

    // 2. WP HTTP Transport normalization
    $GLOBALS['__mock_wp_remote'] = fn($url, $args) => [
        'response' => ['code' => 200],
        'headers' => ['X-Custom' => 'ok'],
        'body' => '{"ok":true}',
    ];
    $wpTransport = new Remesita_WP_Http_Transport();
    $wpRes = $wpTransport->send('POST', 'https://api.remesita.com/test', ['Content-Type' => 'application/json'], '{"a":1}', 10.0);
    assertSame(200, $wpRes->getStatusCode(), 'WP transport status code');
    assertSame('ok', $wpRes->getHeader('x-custom'), 'WP transport normalizes header case');

    // 3. process_payment persists reference cleanly & filters deprecated methods
    $GLOBALS['__wp_options']['woocommerce_remesita-pay_settings'] = [
        'enabled' => 'yes',
        'title' => 'RemesitaPay',
        'description' => 'Pay with Remesita',
        'business_unit_id' => 'bu_123',
        'api_key' => 'rk_live',
        'api_secret' => 'rs_live',
        'webhook_secret' => 'whsec_test_123',
        'ipn_hash' => 'testhash123',
        'fee_assumed_by' => 'payer',
        'payment_methods' => ['PREPAIDCARDBALANCE', 'REMWALLET', 'USDT'],
        'verify_ipn_with_api' => 'yes',
    ];
    $order101 = new WC_Order(101, 49.99);
    $GLOBALS['__mock_orders'][101] = $order101;

    $transport = new MockSdkTransport(function ($method, $url, $headers, $body) {
        if (strpos($url, '/rest/v1/auth') !== false) {
            return new HttpResponse(200, [], json_encode(['accessToken' => 'Bearer tok_abc']));
        }
        if (strpos($url, '/rest/v1/payment-link') !== false) {
            return new HttpResponse(200, [], json_encode([
                'link' => 'https://pay.remesita.com/xyz123',
                'reference' => 'RM998877',
                'cutid' => 'cut_1',
            ]));
        }
        if (strpos($url, '/rest/v1/operation/order/RM998877') !== false) {
            return new HttpResponse(200, [], json_encode([
                'reference' => 'RM998877',
                'status' => 'paid',
                'amount' => 49.99,
            ]));
        }
        if (strpos($url, '/rest/v1/payment/refund') !== false) {
            return new HttpResponse(410, [], json_encode([
                'id' => 'rf_777',
                'success' => true,
            ]));
        }
        return new HttpResponse(404, [], '{"error":"not found"}');
    });

    $gateway = new WC_RemesitaPay_Gateway($transport);
    assertTrue($gateway->is_available(), 'Gateway is available with credentials');
    $payResult = $gateway->process_payment(101);
    assertSame('success', $payResult['result'], 'process_payment succeeds');
    assertSame('https://pay.remesita.com/xyz123', $payResult['redirect'], 'process_payment returns checkout URL');
    assertSame('RM998877', $order101->get_meta('_remesita_payment_reference'), 'Saves _remesita_payment_reference');
    assertSame('RM998877', $order101->get_meta('external_payment_reference'), 'Saves external_payment_reference');

    $linkReqBody = json_decode((string) $transport->requests[1]['body'], true);
    assertSame('Bearer tok_abc', $transport->requests[1]['headers']['Authorization'] ?? '', 'Normalizes Bearer token');
    assertSame(['REMWALLET', 'USDT'], $linkReqBody['methods'], 'Filters deprecated methods from outgoing payload');
    assertSame('payer', $linkReqBody['feeAssumedBy'], 'Respects configured feeAssumedBy');

    // 4. Hardened IPN rejects bad HMAC (401), verifies valid HMAC + remote order (200), returns idempotent 200
    $ipnPayload = json_encode([
        'custom_id' => 'WP101',
        'ref' => 'RM998877',
        'status' => 'paid',
        'customer' => ['name' => 'Ana <script>x</script>', 'email' => 'ana@example.com', 'phone' => '+5351234567'],
    ]);
    $badSigRes = $gateway->process_ipn_payload($ipnPayload, ['x-remesita-signature' => 'invalid']);
    assertSame(401, $badSigRes['status'], 'Rejects invalid HMAC signature with 401');
    assertTrue(!$order101->is_paid(), 'Order stays unpaid after invalid HMAC');

    $validSig = WebhookVerifier::signPayload($ipnPayload, 'whsec_test_123', time());
    $okIpnRes = $gateway->process_ipn_payload($ipnPayload, ['X-Remesita-Signature' => $validSig]);
    assertSame(200, $okIpnRes['status'], 'Valid HMAC + API-confirmed IPN returns 200');
    assertTrue($order101->is_paid(), 'Order marked paid after verified IPN');

    $retryIpnRes = $gateway->process_ipn_payload($ipnPayload, ['X-Remesita-Signature' => $validSig]);
    assertSame(200, $retryIpnRes['status'], 'Repeated paid IPN returns idempotent 200 (never 409)');
    assertSame('already_paid', $retryIpnRes['body']['status'], 'Repeated paid IPN returns already_paid');

    // 5. Seamless HMAC modes:
    //    5a. Strict mode falls back automatically to api_secret when webhook_secret is blank
    $GLOBALS['__wp_options']['woocommerce_remesita-pay_settings']['webhook_secret'] = '';
    $GLOBALS['__wp_options']['woocommerce_remesita-pay_settings']['hmac_mode'] = 'strict';
    $order102 = new WC_Order(102, 120.00);
    $GLOBALS['__mock_orders'][102] = $order102;
    $strictFallbackTransport = new MockSdkTransport(function ($method, $url) {
        if (strpos($url, '/rest/v1/auth') !== false) {
            return new HttpResponse(200, [], json_encode(['accessToken' => 'tok_abc']));
        }
        return new HttpResponse(200, [], json_encode(['reference' => 'RM102OK', 'status' => 'paid', 'amount' => 120.00]));
    });
    $strictFallbackGateway = new WC_RemesitaPay_Gateway($strictFallbackTransport);
    assertSame('rs_live', $strictFallbackGateway->get_effective_webhook_secret(), 'Falls back to api_secret when webhook_secret is blank');

    $strictPayload102 = json_encode(['custom_id' => 'WP102', 'ref' => 'RM102OK', 'status' => 'paid']);
    $missingSigRes = $strictFallbackGateway->process_ipn_payload($strictPayload102, []);
    assertSame(401, $missingSigRes['status'], 'Strict mode rejects unsigned webhook with 401');
    assertTrue(!$order102->is_paid(), 'Unsigned IPN leaves order unpaid in strict mode');

    $apiSecretSig = WebhookVerifier::signPayload($strictPayload102, 'rs_live', time());
    $strictOkRes = $strictFallbackGateway->process_ipn_payload($strictPayload102, ['X-Remesita-Signature' => $apiSecretSig]);
    assertSame(200, $strictOkRes['status'], 'Strict mode accepts X-Remesita-Signature signed with api_secret');
    assertTrue($order102->is_paid(), 'Order marked paid when strict HMAC + remote API both pass');

    //    5b. Custom webhook_secret override takes precedence over api_secret
    $GLOBALS['__wp_options']['woocommerce_remesita-pay_settings']['webhook_secret'] = 'whsec_override_999';
    $overrideGateway = new WC_RemesitaPay_Gateway($strictFallbackTransport);
    assertSame('whsec_override_999', $overrideGateway->get_effective_webhook_secret(), 'Custom webhook_secret overrides api_secret');
    $order103 = new WC_Order(103, 55.00);
    $GLOBALS['__mock_orders'][103] = $order103;
    $payload103 = json_encode(['custom_id' => 'WP103', 'ref' => 'RM102OK', 'status' => 'paid']);
    $wrongSecretSig = WebhookVerifier::signPayload($payload103, 'rs_live', time());
    assertSame(401, $overrideGateway->process_ipn_payload($payload103, ['X-Remesita-Signature' => $wrongSecretSig])['status'], 'Custom override rejects signatures signed with old api_secret');

    //    5c. Transition mode (verify_if_present): rejects bad signature (401) and blocks spoofed unsigned IPN via API check (403)
    $GLOBALS['__wp_options']['woocommerce_remesita-pay_settings']['webhook_secret'] = '';
    $GLOBALS['__wp_options']['woocommerce_remesita-pay_settings']['hmac_mode'] = 'verify_if_present';
    $order104 = new WC_Order(104, 120.00);
    $GLOBALS['__mock_orders'][104] = $order104;
    $spoofTransport = new MockSdkTransport(function ($method, $url) {
        if (strpos($url, '/rest/v1/auth') !== false) {
            return new HttpResponse(200, [], json_encode(['accessToken' => 'tok_abc']));
        }
        return new HttpResponse(200, [], json_encode(['reference' => 'FAKE104', 'status' => 'pending', 'amount' => 120.00]));
    });
    $transitionGateway = new WC_RemesitaPay_Gateway($spoofTransport);
    $transitionPayload = json_encode(['custom_id' => 'WP104', 'ref' => 'FAKE104', 'status' => 'paid']);
    assertSame(401, $transitionGateway->process_ipn_payload($transitionPayload, ['X-Remesita-Signature' => 't=1,v1=bad'])['status'], 'Transition mode rejects invalid HMAC header with 401');
    $spoofRes = $transitionGateway->process_ipn_payload($transitionPayload, []);
    assertSame(403, $spoofRes['status'], 'Server-to-server IPN guard blocks unsigned spoofed unpaid callback in transition mode');
    assertTrue(!$order104->is_paid(), 'Spoofed order stays unpaid');

    // 6. Refund accepts HTTP 410 from backend refundPayment
    $refundResult = $gateway->process_refund(101, 49.99, 'Customer requested refund');
    assertSame(true, $refundResult, 'process_refund succeeds on backend HTTP 410 with success/id');

    // 7. Blocks support returns safe non-secret public data
    $blocks = new WC_RemesitaPay_Blocks_Support();
    $blocks->initialize();
    assertTrue($blocks->is_active(), 'Blocks integration reports active when gateway enabled and configured');
    $blocksData = $blocks->get_payment_method_data();
    assertSame('RemesitaPay', $blocksData['title'], 'Blocks exposes public title');
    assertTrue(!array_key_exists('api_secret', $blocksData), 'Blocks never leaks secrets');

    // 8. Admin UI renders hero, status pills, connection tester, and IPN HMAC controls cleanly
    ob_start();
    $gateway->admin_options();
    $adminHtml = (string) ob_get_clean();
    assertTrue(strpos($adminHtml, 'remesita-admin-wrap') !== false, 'Admin UI renders root container');
    assertTrue(strpos($adminHtml, 'remesita-pay-test-btn') !== false, 'Admin UI renders connection tester button');
    assertTrue(strpos($adminHtml, 'remesita-pay-copy-ipn') !== false, 'Admin UI renders copy IPN URL button');
    assertTrue(strpos($adminHtml, 'HMAC-SHA256') !== false, 'Admin UI renders HMAC-SHA256 card');

    echo "All WooCommerce plugin unit assertions passed.\n";
}
