# Qasimha for Magento 2

New to Qasimha? Start with [Getting started](../../docs/getting-started.md). [Installation](../../docs/installation.md)
compares every package, and [Configuration](../../docs/configuration.md) explains keys and environments.

Pay in instalments with Qasimha on Magento Open Source and Adobe Commerce 2.4.4 or newer
(PHP 8.1–8.4). The module places the order, sends the shopper to the Qasimha hosted checkout,
confirms the outcome with the Qasimha API before the order is invoiced, and keeps the order in
step with Qasimha through webhooks, fulfilment, refunds and cancellations. It is built on the
[Qasimha PHP SDK](../../sdks/php) and never calls the API directly.

Contents: [Minimum setup](#minimum-setup) · [Install](#install) · [Configure](#configure) · [How it works](#how-it-works) ·
[Order totals](#order-totals) · [Widget](#widget) · [Admin operations](#admin-operations) ·
[Webhooks](#webhooks) · [Logging](#logging) · [Security notes](#security-notes) ·
[Development](#development) · [Support](#support)

## Minimum setup

These four steps are all that is **Required** to take a first payment in the sandbox. The level
of every other setting is in the settings table below; the labels (Required, Conditional,
Recommended, Optional) are defined in [Integration requirements](../../docs/integration-requirements.md).

1. Magento Open Source or Adobe Commerce 2.4.4 or later, order currency `SAR`, served over HTTPS.
2. Create a secret key (`sk_test_…`) with the `orders:write` scope in the sandbox Merchant Portal,
   **Settings → API Keys**.
3. [Install](#install) the module.
4. In **Stores → Configuration → Sales → Payment Methods → Qasimha - Pay in instalments**, set
   *Enabled* to *Yes*, paste the key into *Sandbox API key*, save, and flush the cache.
   *Environment* is already *Sandbox*. By default the method is offered to billing addresses in
   Saudi Arabia only.

| You can skip this for a first payment | Required |
|---|---|
| Register the webhook and save the webhook secret | **Recommended**: do it before go-live. Without it, an order whose shopper closes the browser before returning stays `pending_payment` |
| Publishable key | **Conditional**: required only if you show the instalment widget |
| Titles, descriptions, order-total limits, country restriction, widget switches, debug log, sort order | **Optional** |

## Install

The module (`qasimha/module-payment`) and the SDK (`qasimha/php-sdk`) are **not yet on Packagist
or the Adobe Commerce Marketplace**, so `composer require qasimha/module-payment` on its own fails.
Install both from your copy of this repository through Composer path repositories.

1. Put your copy of this repository on the Magento server, for example in
   `/opt/qasimha-integrations`.
2. In the Magento root `composer.json`, add two path repositories. `symlink: false` makes Composer
   copy the files into `vendor/`, so later changes to the repository copy do not reach the store
   until you update.

   ```json
   "repositories": [
       {
           "type": "path",
           "url": "/opt/qasimha-integrations/sdks/php",
           "options": { "symlink": false, "versions": { "qasimha/php-sdk": "0.1.0" } }
       },
       {
           "type": "path",
           "url": "/opt/qasimha-integrations/plugins/magento2",
           "options": { "symlink": false }
       }
   ]
   ```

   Keep the repositories already in the file (Magento's own); add these two to the array.
3. From the Magento root:

   ```bash
   composer require qasimha/module-payment:1.0.0
   bin/magento module:enable Qasimha_Payment
   bin/magento setup:upgrade
   bin/magento setup:di:compile
   bin/magento setup:static-content:deploy en_US ar_SA
   bin/magento cache:flush
   ```

`setup:upgrade` creates one table, `qasimha_webhook_event`, which remembers processed webhook
deliveries.

To update later, replace the repository copy and run `composer update qasimha/module-payment
qasimha/php-sdk`, then the `bin/magento` commands above.

## Configure

Settings are in **Stores → Configuration → Sales → Payment Methods → Qasimha - Pay in
instalments**. They can be set per website and store view.

| Field | Required | Default | Notes |
|---|---|---|---|
| Enabled | **Required** | No | Set it to *Yes*. |
| Environment | **Required** (default *Sandbox*) | Sandbox | *Sandbox* or *Production*. Selects which API key below is used; a key that does not match the environment is refused. Change it only to go live. |
| Sandbox API key (sk_test_...) | **Conditional**: required when *Environment* is *Sandbox* | Empty | Secret key, scope `orders:write`. Encrypted with Magento's encryption key; shown obscured after save. Visible when *Environment* is *Sandbox*. |
| Production API key (sk_live_...) | **Conditional**: required when *Environment* is *Production* | Empty | Secret key. Same handling. Visible when *Environment* is *Production*. |
| Webhook secret | **Recommended** | Empty | `whsec_…` of the webhook endpoint you registered. Encrypted at rest; verifies every delivery. Empty: payments still work; webhook deliveries are answered `500`. |
| Publishable key (pk_...) | **Conditional**: required when you show the instalment widget | Empty | `pk_test_…` / `pk_live_…`, loaded by the on-site widget. Never a secret key. Empty: no widget. |
| Webhook URL | Read-only, nothing to enter | `https://<store>/qasimha/webhook` | The URL to register with Qasimha. |
| Title (English, Arabic) | **Optional** | "Pay in instalments with Qasimha" and its Arabic translation | Shown at checkout; the Arabic title is used on Arabic store views. |
| Description (English, Arabic) | **Optional** | Empty (default text) | Shown at checkout. Empty uses the default text. |
| Minimum / Maximum order total | **Optional** | Empty | Bounds for offering the method and the widget. Empty lets Qasimha decide from your plans. |
| Payment from applicable countries / specific countries | **Optional** | Specific countries: Saudi Arabia | Billing country restriction. |
| Show instalment widget on product page / cart page | **Optional** | Yes | Instalment badge under the price and under the cart totals. Needs the publishable key. |
| Debug log | **Optional** | No | Writes call outcomes to `var/log/qasimha.log`. |
| Sort order | **Optional** | 10 | Position among the payment methods. |

The method is offered for SAR orders only, and only once a key exists for the selected environment.

### Environments and keys

| Keys | Environment | API host |
|---|---|---|
| `sk_test_…` / `pk_test_…` | Sandbox (no real money) | `https://api-uat.qasimha.com` |
| `sk_live_…` / `pk_live_…` | Production | `https://api.qasimha.com` |

The SDK picks the host from the key; there is no host setting. Get the keys in the Qasimha
Merchant Portal for that environment: **Settings → API Keys** (create a *secret* key with the
`orders:write` scope, and a *publishable* key if you show the widget; a new key is shown once). See [Configuration](../../docs/configuration.md) for
the portal of each environment.

### Webhook

**Recommended.** Payments work without it; it confirms an order when the shopper closes the browser
before returning.

Copy the read-only *Webhook URL* (`https://<store>/qasimha/webhook`), register it in the Merchant
Portal, **Settings → Webhooks**, and paste the signing secret (`whsec_…`, shown once) into
*Webhook secret*. See [Webhooks](#webhooks).

### Return URLs

Nothing to configure. For each payment the module sends Qasimha its own return URLs,
`https://<store>/qasimha/checkout/return` and `https://<store>/qasimha/checkout/cancel`, with the
order increment id and a one-time token. The store must be on HTTPS; the API refuses `http`
return URLs except on `localhost`.

### Switching to production

Steps are **Required** unless marked.

1. In the production Merchant Portal create an `sk_live_` secret key (and a `pk_live_` publishable
   key if you show the widget).
2. Set *Environment* to *Production*, enter *Production API key* and *Publishable key*.
3. (Recommended) Register the webhook URL in the production Merchant Portal and replace *Webhook secret* with
   the production `whsec_…` secret.
4. Save and flush the cache (`bin/magento cache:flush`).
5. (Recommended) Place one small real order, ship it, refund it with an online credit memo, and check the order
   comments and `var/log/qasimha.log`.

## How it works

1. **Place order.** The shopper picks Qasimha and places the order. The order is saved in
   `pending_payment`, the confirmation email is held back, and the browser is sent to
   `qasimha/checkout/start`.
2. **Session.** `Start` builds a `CreateSessionRequest` from the order (lines with SKU, quantity,
   unit price and row total; tax, shipping and discount; consumer; shipping and billing address)
   with `merchantUrl` pointing at `qasimha/checkout/return` and `qasimha/checkout/cancel`, each
   carrying the order increment id and a random token. The Qasimha order id and the hosted
   checkout URL are stored on the order payment and the shopper is redirected.
   - `DuplicateOrderReferenceException` → the existing checkout URL is reused.
   - `OrderDeclinedException` → the order is cancelled with an admin comment; the shopper sees the
     one decline line, without a reason, and the cart is restored.
   - any other failure → the order is cancelled with the error in a comment; neutral message; cart
     restored.
3. **Return.** `qasimha/checkout/return` reads its own `order` and `token` parameters, ignores
   whatever the hosted page appended, loads the order, reads it back with
   `orders()->get()` and applies one rule: **only `Confirmed`, with the same reference and the
   same grand total to the halala, marks the order paid** (capture transaction, paid invoice,
   `processing`, order and invoice emails). Anything else restores the cart and shows a neutral
   message; a `Declined`/`Expired`/`Cancelled`/`Voided` order is cancelled.
4. **Cancel.** `qasimha/checkout/cancel` applies the same read first; if the order is still open
   at Qasimha it is cancelled through the API and in the store.
5. **Webhook.** `POST qasimha/webhook` verifies the signature over the raw body, de-duplicates on
   the event id, finds the order by reference, re-reads it from the API and applies the same
   rule. `order.reversed`/`order.refunded` adds a comment with the refunded amount;
   `order.voided`/`order.expired`/`order.declined` cancels an unpaid order.
6. **Fulfilment.** The first shipment calls `orders()->fulfill()` with the order total and the
   shipment's first tracking number, once. Orders with nothing to ship are fulfilled when their
   invoice is paid.
7. **Refund.** A credit memo with "Refund" (online) calls `orders()->refund()` first; the credit
   memo is created only when the API accepts. A refusal such as `AMOUNT_EXCEEDED` is shown to the
   admin as Qasimha worded it.
8. **Cancel from admin.** Cancelling or voiding an unpaid order calls `orders()->cancel()` when the
   Qasimha order is still open; a Qasimha order that already ended is left alone and never
   blocks the store.

## Order totals

The API enforces two identities to the halala: `item.totalAmount = quantity × unitPrice −
item.discountAmount` and `totalAmount = Σ item.totalAmount + taxAmount + shippingAmount −
discountAmount`. The module maps Magento's totals so both hold and `totalAmount` is the order's
grand total:

- unit price and row total are the order's amounts excluding tax; a line whose quantity is
  fractional, or whose unit price does not multiply back to its row total, is sent as one unit at
  the row total;
- item discounts stay on the items; the order-level discount is the remainder (the shipping
  discount);
- anything the store charged beyond the lines, tax, shipping and discount (store credit, gift
  cards, surcharges from other extensions) is folded into the order discount when negative and
  into shipping when positive, so the amount financed is exactly the amount charged.

## Widget

Product and cart pages load the bundled `qasimha-widget.js` with `window.qasimhaWidgetConfig =
{ publicKey, lang, country: 'SA' }` and render `<qasimha-widget type="summary" amount="…">`. The
checkout method card renders `<qasimha-widget type="card-snippet">` with the configured title and
description. The widget speaks to the API host directly (`connect-src` is whitelisted through
`etc/csp_whitelist.xml`), renders the riyal symbol to the left of every amount, and never computes
an instalment itself. Language follows the store view locale (`ar_*` → Arabic, otherwise English).

The amount on a product page is the displayed final price; on configurable products it does not
follow option changes until the page reloads.

## Admin operations

The order view shows the Qasimha order id, status, fulfilment time and refunded amount under
Payment Information. Every state change made by the module leaves a comment in the order's
status history naming the Qasimha order id, so it can be followed into the Merchant Portal.

A refund started from the Qasimha Merchant Portal reaches the store as `order.reversed`; the
module records it in a comment and leaves the credit memo to the admin (offline refund).

## Webhooks

Register `https://<store>/qasimha/webhook` with Qasimha and paste the secret into the settings.
Deliveries carry `X-Qasimha-Signature`, `X-Qasimha-Timestamp`, `X-Qasimha-Event` and
`X-Qasimha-Event-Id`. Both signature formats (`sha256=` and `t=,v1=`) are verified over the raw
request body with a 5-minute tolerance; there is no unsigned path. Responses:

| Status | Meaning |
|---|---|
| 200 | processed, duplicate, or nothing to do (`{"outcome": …}`) |
| 400 | bad signature, stale timestamp, or a body that is not an event |
| 500 | the module is not configured (no key or secret) |

The endpoint is a POST route exempt from the form key (`CsrfAwareActionInterface`), because the
signature is its authentication.

## Logging

`var/log/qasimha.log` (Monolog channel `qasimha`). Warnings and errors are always written;
informational entries (session created, order confirmed, webhook processed, SDK call
outcomes) only when *Debug log* is on. Entries carry order references, Qasimha order ids, API
codes and request ids. API keys, the webhook secret, request bodies and shopper data are never
logged; keys appear masked (`sk_live_…AbCd`) in the one message that names one.

## Security notes

- The secret keys and the webhook secret are stored with `Magento\Config\Model\Config\Backend\Encrypted`
  and decrypted only when a client is built.
- The store order is never changed on the strength of a URL parameter or a webhook body; both
  routes read the order from the API with the secret key first.
- The return token is compared in constant time; a request without a valid token is sent to the
  cart.
- The webhook is de-duplicated on `X-Qasimha-Event-Id` through a primary key.
- The browser only ever sees the publishable key.
- No card data is handled anywhere: the store stays in PCI DSS SAQ-A scope.
- Report vulnerabilities privately to Qasimha Integration Support (customercare@qasimha.com, see `../../SECURITY.md`);
  do not open a public issue.

## Development

PHP and Composer are not required on the host; everything runs in the `composer` image. From this
directory:

```bash
# install dev dependencies (the SDK comes from ../../sdks/php through a path repository)
docker run --rm -v "$PWD/../..":/work -w /work/plugins/magento2 composer:2.7 composer install

docker run --rm -v "$PWD/../..":/work -w /work/plugins/magento2 composer:2.7 composer test   # PHPUnit 10
docker run --rm -v "$PWD/../..":/work -w /work/plugins/magento2 composer:2.7 composer cs     # PHPCS, Magento2 standard
docker run --rm -v "$PWD/../..":/work -w /work/plugins/magento2 composer:2.7 composer lint   # php -l on every file
```

`composer:2.7` is the last image on PHP 8.3, the newest PHP Magento 2.4 supports; on the newer
`composer:2` image (PHP 8.5) add `--ignore-platform-req=php` to `composer install`.

The unit tests cover the framework-independent core without a Magento installation:
`Model/Request/SessionRequestBuilder` (order → request mapping and both basket identities),
`Model/Outcome/OrderOutcomeRule` (the paid rule), `Model/Webhook/EventProcessor` (signature
vectors from `contract/fixtures/webhook-signature.json`, de-duplication, every outcome) and
`Model/Url/ReturnUrlBuilder`. Magento is reached only through interfaces and thin adapters
(`Model/Order/*`, `Model/Webhook/Db*`, `Api*`, `Magento*`).

## Support

Merchant Portal → Settings → API Keys to create and revoke keys. For integration questions,
contact your Qasimha integration contact with the order reference and the `requestId` from
`var/log/qasimha.log`.
