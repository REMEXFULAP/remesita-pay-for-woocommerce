<div align="center">

<img src="./assets/remesita-pay.png" alt="RemesitaPay para WooCommerce" height="56" />

# RemesitaPay para WooCommerce

**Acepta pagos en WooCommerce con Wallet de Remesita, Zelle, SPEI, Bizum, SEPA/IBAN, USDT, Bitcoin y PayPal.**  
Impulsado por el SDK oficial `remexfulap/remesita-sdk` · Compatible con HPOS y Checkout Blocks · Webhooks HMAC verificados.

<p>
  🇺🇸 <a href="./README.md">English</a> · <strong>🇪🇸 <a href="./README.es.md">Español</a></strong>
</p>

[![CI](https://github.com/REMEXFULAP/remesita-pay-for-woocommerce/actions/workflows/ci.yml/badge.svg)](https://github.com/REMEXFULAP/remesita-pay-for-woocommerce/actions/workflows/ci.yml)
![WooCommerce](https://img.shields.io/badge/WooCommerce-6.5%20%E2%80%93%209.8%2B-7F54B3?style=flat-square)
![HPOS &amp; Blocks](https://img.shields.io/badge/HPOS%20y%20Blocks-Compatible-29E3B5?style=flat-square)
![PHP](https://img.shields.io/badge/PHP-%3E%3D%207.4-777BB4?style=flat-square)
[![License: GPLv2+](https://img.shields.io/badge/Licencia-GPLv2%2B-slate?style=flat-square)](./LICENSE)

</div>

---

## Novedades y Características (v2.0.0)

- **SDK Oficial PHP Embebido sin Dependencias**: Funciona al subir el archivo `.zip` en WordPress sin necesidad de Composer, usando transporte `wp_remote_request()` con autenticación automática, renovación ante `401` y backoff en `429 Retry-After`.
- **Seguridad Endurecida en IPN / Webhooks**: Valida firma HMAC-SHA256 (`X-Remesita-Signature`, `t=<unix_ts>,v1=<hex>`) usando automáticamente tu `API Secret` (o un `Webhook Secret Override` personalizado), con ventana anti-replay de `300s` y confirmación servidor a servidor (`GET /rest/v1/operation/order/{reference}`).
- **Arquitectura Moderna de WooCommerce**: Compatible con **High-Performance Order Storage (HPOS)**, **Checkout Blocks** de WooCommerce, Checkout Clásico y Mi Cuenta → Pagar pedido.
- **Reembolsos Directos**: Ejecuta reembolsos totales o parciales desde la administración del pedido mediante `POST /rest/v1/payment/refund`.
- **Configuración Flexible**: Define quién asume la comisión (`collector` o `payer`) y restringe los métodos permitidos (`REMWALLET`, `ZELLE`, `SPEI`, `BIZUM`, `IBAN`, `SEIS`, `USDT`, `BITCOIN`, `PAYPAL`).
- **Diagnóstico de Conexión**: Incluye el botón **Test Remesita API Connection** en los ajustes para verificar credenciales y estado KYC al instante.

---

## Requisitos

- WordPress `>= 6.0`
- WooCommerce `>= 6.5` (probado hasta `9.8`)
- PHP `>= 7.4` (`ext-json`)
- HTTPS activo en producción
- Cuenta Remesita Business con **verificación KYC** y credenciales API desde [Configuración de Desarrollador](https://remesita.com/business/developer)

---

## Instalación

### Opción A — Subir archivo ZIP (Recomendado)

1. Descarga `remesita-pay-for-woocommerce.zip` desde [Releases](https://github.com/REMEXFULAP/remesita-pay-for-woocommerce/releases) *(o genéralo localmente con `bash scripts/build-zip.sh`)*.
2. En el panel de WordPress, ve a **Plugins → Añadir nuevo → Subir plugin**.
3. Selecciona el `.zip`, haz clic en **Instalar ahora** y activa **RemesitaPay**.

### Opción B — Instalación Manual

Copia el contenido del plugin a `/wp-content/plugins/remesita-pay-for-woocommerce/` (sin `tests/`, `scripts/` ni `.git`) y actívalo en **Plugins**.

---

## Configuración

1. Ve a **WooCommerce → Ajustes → Pagos → RemesitaPay**.
2. Activa **RemesitaPay** y completa:
   - **Business Unit ID** (`businessUnitId`)
   - **API Key** y **API Secret** (campos enmascarados con botón para mostrar/ocultar)
   - **Webhook Secret Override (HMAC-SHA256)** *(opcional)*: déjalo en blanco para verificar `X-Remesita-Signature` automáticamente con tu **API Secret**
   - **Webhook Signature Verification**: elige entre `Strict HMAC-SHA256 Required` *(recomendado)* o `Transition Mode`
   - **IPN Endpoint Secret Token**: copia o regenera la URL de callback directamente desde el panel de seguridad Webhook
   - **Processing Fees Assumed By**: Comercio (`collector`) o Cliente (`payer`)
   - **Allowed Payment Methods**: elige métodos específicos o déjalo vacío para habilitar todos los disponibles en tu negocio
   - **Server-to-Server IPN Verification**: mantén activa esta opción para confirmar cada pago directamente contra la API antes de acreditar órdenes
3. Haz clic en **Guardar cambios** y luego en **Test Remesita API Connection** para confirmar conectividad y estado KYC.

---

## Capturas de Pantalla

### 1. Opción RemesitaPay en el Checkout de WooCommerce

![Checkout RemesitaPay](./assets/checkout-remesita.png)

### 2. Pantalla de Pago Alojada en RemesitaPay

![Pasarela Alojada RemesitaPay](./assets/redirect-gateway.png)

### 3. Ajustes en WordPress Admin y Diagnóstico en Vivo

![Ajustes de RemesitaPay en WordPress Admin](./assets/admin-settings.png)

---

## Pruebas Locales y Empaquetado

Ejecuta las pruebas unitarias sin necesidad de WordPress ni credenciales reales:

```bash
find . -name '*.php' -exec php -l {} +
php tests/run.php
```

Genera un `.zip` limpio listo para instalar en WordPress (`dist/remesita-pay-for-woocommerce.zip`):

```bash
bash scripts/build-zip.sh
```

---

## Licencia

Distribuido bajo licencia [GPL-2.0+](./LICENSE).
