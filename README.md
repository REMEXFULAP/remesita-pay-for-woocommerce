<div align="center">

<img src="./assets/remesita-pay.png" alt="RemesitaPay for WooCommerce" height="56" />

# RemesitaPay for WooCommerce

**Accept payments in WooCommerce with Remesita Wallet, Zelle, SPEI, Bizum, SEPA/IBAN, USDT, Bitcoin & PayPal.**  
Powered by the official `remexfulap/remesita-sdk` · WooCommerce HPOS & Checkout Blocks ready · Hardened HMAC + server-verified IPNs.

<p>
  <strong>🇺🇸 <a href="./README.md">English</a></strong> · 🇪🇸 <a href="./README.es.md">Español</a>
</p>

[![CI](https://github.com/REMEXFULAP/remesita-pay-for-woocommerce/actions/workflows/ci.yml/badge.svg)](https://github.com/REMEXFULAP/remesita-pay-for-woocommerce/actions/workflows/ci.yml)
![WooCommerce](https://img.shields.io/badge/WooCommerce-6.5%20%E2%80%93%209.8%2B-7F54B3?style=flat-square)
![HPOS &amp; Blocks](https://img.shields.io/badge/HPOS%20%26%20Blocks-Compatible-29E3B5?style=flat-square)
![PHP](https://img.shields.io/badge/PHP-%3E%3D%207.4-777BB4?style=flat-square)
[![License: GPLv2+](https://img.shields.io/badge/License-GPLv2%2B-slate?style=flat-square)](./LICENSE)

</div>

---

## Key Features (v2.0.0)

- **Official Zero-Dependency PHP SDK Embedded**: Works immediately from a plugin ZIP upload without Composer, using `wp_remote_request()` transport with automatic token caching, `401` refresh, and `429 Retry-After` handling.
- **Hardened IPN Security**: Enforces HMAC-SHA256 `X-Remesita-Signature` validation (`t=<unix_ts>,v1=<hex>`) automatically using your `API Secret` (or an optional custom `Webhook Secret Override`), plus `300s` replay protection and server-to-server order confirmation (`GET /rest/v1/operation/order/{reference}`).
- **Modern WooCommerce Architecture**: Compatible with **High-Performance Order Storage (HPOS)** and **WooCommerce Checkout Blocks**, as well as Classic Checkout and My Account → Pay for Order.
- **Direct Refunds**: Trigger full or partial refunds from the WooCommerce order screen via `POST /rest/v1/payment/refund`.
- **Flexible Checkout Configuration**: Configure whether processing fees are absorbed by the merchant (`collector`) or payer (`payer`), and restrict allowed payment methods (`REMWALLET`, `ZELLE`, `SPEI`, `BIZUM`, `IBAN`, `SEIS`, `USDT`, `BITCOIN`, `PAYPAL`).
- **Connection Diagnostics**: Built-in **Test Remesita API Connection** button right inside WooCommerce payment settings.

---

## Requirements

- WordPress `>= 6.0`
- WooCommerce `>= 6.5` (tested up to `9.8`)
- PHP `>= 7.4` (`ext-json`)
- HTTPS enabled on production storefronts
- KYC-verified Remesita Business account with API credentials from [Remesita Business Developer Settings](https://remesita.com/business/developer)

---

## Installation

### Option A — Upload Plugin ZIP (Recommended)

1. Download `remesita-pay-for-woocommerce.zip` from [Releases](https://github.com/REMEXFULAP/remesita-pay-for-woocommerce/releases) *(or build it locally with `bash scripts/build-zip.sh`)*.
2. In WordPress Admin, go to **Plugins → Add New → Upload Plugin**.
3. Select the ZIP file, click **Install Now**, and activate **RemesitaPay**.

### Option B — Manual Installation

Copy the repository directory into `/wp-content/plugins/remesita-pay-for-woocommerce/` (excluding `tests/`, `scripts/`, and `.git`) and activate from **Plugins**.

---

## Configuration

1. Navigate to **WooCommerce → Settings → Payments → RemesitaPay**.
2. Enable **RemesitaPay** and configure:
   - **Business Unit ID** (`businessUnitId`)
   - **API Key** & **API Secret** (stored masked with one-click visibility toggles in WordPress admin)
   - **Webhook Secret Override (HMAC-SHA256)** *(optional)*: leave blank to verify `X-Remesita-Signature` automatically with your **API Secret**
   - **Webhook Signature Verification**: choose `Strict HMAC-SHA256 Required` *(recommended)* or `Transition Mode`
   - **IPN Endpoint Secret Token**: copy or regenerate the callback URL directly from the Webhook Security panel
   - **Processing Fees Assumed By**: `Merchant (collector)` or `Customer (payer)`
   - **Allowed Payment Methods**: select specific methods or leave empty to allow all enabled methods on your business
   - **Server-to-Server IPN Verification**: keep enabled so paid notifications are confirmed against Remesita API before fulfilling orders
3. Click **Save changes**, then click **Test Remesita API Connection** to verify authentication and KYC status.

---

## Screenshots

### 1. RemesitaPay at WooCommerce Checkout

![Checkout RemesitaPay](./assets/checkout-remesita.png)

### 2. Hosted RemesitaPay Checkout Screen

![RemesitaPay Hosted Gateway](./assets/redirect-gateway.png)

### 3. WordPress Admin Settings & Live Diagnostics

![RemesitaPay WordPress Admin Settings](./assets/admin-settings.png)

---

## Local Verification & Release Packaging

Run offline tests (no WordPress installation or live credentials required):

```bash
find . -name '*.php' -exec php -l {} +
php tests/run.php
```

Build a clean distributable WordPress plugin ZIP (`dist/remesita-pay-for-woocommerce.zip`):

```bash
bash scripts/build-zip.sh
```

---

## License

Licensed under [GPL-2.0+](./LICENSE).
