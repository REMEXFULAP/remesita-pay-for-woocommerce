=== RemesitaPay ===
Contributors: remesita, remexfulap
Tags: payment, remesita, woocommerce, gateway, checkout
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 7.4
WC requires at least: 6.5
WC tested up to: 9.8
Stable tag: 2.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Accept payments in WooCommerce using Remesita Wallet and supported payment methods with verified webhooks, HPOS, and Checkout Blocks support.

== Description ==

RemesitaPay for WooCommerce integrates the Remesita hosted payment gateway directly into your WordPress storefront using the official zero-dependency Remesita PHP SDK.

**Key features:**
- Hosted checkout redirect via `POST /rest/v1/payment-link`.
- Compatible with WooCommerce High-Performance Order Storage (HPOS) and Checkout Blocks.
- Hardened IPN webhook handling with HMAC-SHA256 signature verification and server-to-server order confirmation (`GET /rest/v1/operation/order/{reference}`).
- Full and partial refunds from WooCommerce order admin (`POST /rest/v1/payment/refund`).
- Configurable fee responsibility (`collector` or `payer`) and allowed payment methods (`REMWALLET`, `ZELLE`, `SPEI`, `BIZUM`, `IBAN`, `SEIS`, `USDT`, `BITCOIN`, `PAYPAL`).
- Built-in connection test inside WooCommerce gateway settings.

[Remesita Developer Portal](https://remesita.com/api-docs)
[Live WordPress Sandbox Demo](https://wordpress-demo.remesita.com/)

== Installation ==

1. Upload `remesita-pay-for-woocommerce.zip` via **Plugins > Add New > Upload Plugin** and activate **RemesitaPay**.
2. Go to **WooCommerce > Settings > Payments > RemesitaPay**.
3. Enter your **Business Unit ID**, **API Key**, **API Secret**, and **Webhook Secret** from your KYC-verified Remesita Business Developer portal.
4. Click **Save changes** and test connectivity using **Test Remesita API Connection**.

== Frequently Asked Questions ==

= What does RemesitaPay support? =
Customers can pay with Remesita Wallet (`REMWALLET`) and any enabled methods configured for your business unit (`ZELLE`, `SPEI`, `BIZUM`, `IBAN`, `SEIS`, `USDT`, `BITCOIN`, `PAYPAL`).

= Does it work with WooCommerce HPOS and Checkout Blocks? =
Yes. Version 2.0.0 declares compatibility with both `custom_order_tables` (HPOS) and `cart_checkout_blocks`.

= How are IPN webhooks secured? =
The plugin verifies HMAC-SHA256 signatures (`X-Remesita-Signature`) in Strict mode (using your API Secret automatically or an optional Webhook Secret override) with a 300-second replay window, and confirms payment status and amount server-to-server against `GET /rest/v1/operation/order/{reference}` before marking orders paid.

== Changelog ==

= 2.0.0 =
* Security: Added HMAC-SHA256 signature verification (`X-Remesita-Signature`) and server-to-server order/amount verification before completing IPN orders.
* Security: Masked `API Secret` and `Webhook Secret` admin inputs and escaped all order notes.
* SDK: Embedded official zero-dependency `remexfulap/remesita-sdk` with `wp_remote_request()` transport, automatic `401` token refresh, and `429 Retry-After` retries.
* Fix: Fixed undefined `$body['reference']` bug when persisting order references, fixed `process_refund()` HTTP 200/410 handling, stopped premature cart clearing, and fixed `do_ssl_check()` admin notice rendering.
* Compatibility: Added WooCommerce Checkout Blocks support, HPOS-safe meta storage, and restricted methods to active supported options.

= 1.0.0 =
* Initial release.
