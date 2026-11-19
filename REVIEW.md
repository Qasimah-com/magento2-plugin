# Magento Marketplace technical review checklist

How `Qasimha_Payment` 1.0.0 meets each item of the Marketplace technical review and the
security requirements every Qasimha package meets (`../../SECURITY.md`). Verification commands are in the README's
Development section; results as of 2026-09-25 are at the end.

## Package

| Item | How it is met |
|---|---|
| `composer.json` | `name` `qasimha/module-payment`, `type` `magento2-module`, `version` 1.0.0 (the Marketplace requires it; Packagist would not), `license` MIT, PSR-4 autoload `Qasimha\Payment\` with `registration.php` in `files`. Requires `php`, `ext-json` and `qasimha/php-sdk`; the Magento framework is supplied by the installation. |
| `registration.php` / `etc/module.xml` | Standard registration; `sequence` on Magento_Sales, Magento_Payment, Magento_Checkout, Magento_Catalog, Magento_Csp. No `setup_version`; schema is declarative. |
| Declarative schema | `etc/db_schema.xml` + `etc/db_schema_whitelist.json` for `qasimha_webhook_event` (primary key on the event id, index on the order reference). No InstallSchema/UpgradeSchema. |
| Distribution | Tests, dev tooling, this file and the PHPCS/PHPUnit configuration are `export-ignore`d in `.gitattributes`. The SDK path repository in `composer.json` is for development inside this repository. Neither package is on Packagist yet; until it is, merchants install both through path repositories (README, "Install"). A Marketplace release resolves `qasimha/php-sdk` from Packagist. |

## Coding standard (MEQP2 / Magento2 ruleset)

| Item | How it is met |
|---|---|
| `magento/magento-coding-standard` (Magento2) | `phpcs.xml.dist` runs the full Magento2 ruleset over PHP, phtml, XML, HTML templates and JS. Result: **0 errors, 0 warnings**. |
| Documented exclusions | `view/frontend/web/js/qasimha-widget.js` (the built, minified widget bundle from `../../widget/dist`, linted at its source with ESLint); `vendor/`, `dev/` (the `php -l` runner), `.phpunit.cache/`; `Generic.Files.LineLength` for `view/frontend/layout/checkout_index_index.xml` only, where the jsLayout nesting depth Magento requires puts one string value past 120 characters and whitespace inside the value is not allowed. |
| No `ObjectManager` direct use | Every class takes its dependencies through the constructor; `Qasimha\Payment\Model\Webhook\EventProcessorFactory` and `StoreOrderFactory` are Magento-generated factories. Immutable value objects (`OrderSnapshot`, `OrderLine`, `Party`, `Address`, `ProcessingResult`) are instantiated with `new`, as the technical guidelines allow for data transfer objects. |
| No `final`, no static helpers | Classes are open for plugins; the only static calls are to SDK utilities (`Qasimha\Config::maskKey`, `Qasimha\Util\Uuid::v4`). |
| Templates | `$block` and `$escaper` only; every dynamic value goes through `escapeHtmlAttr`; the one `@noEscape` output is HTML built by `SecureHtmlRenderer`. The Knockout template uses `text` and `attr` bindings, never `html`. |
| Reserved words | The return route is `qasimha/checkout/return`; PHP reserves `return`, so the action class is `Controller\Checkout\ReturnAction`, which Magento's action list resolves for that URL. |

## Security

| Item | How it is met |
|---|---|
| Secrets at rest | `sandbox_api_key`, `production_api_key` and `webhook_secret` use `Magento\Config\Model\Config\Backend\Encrypted` and `type="obscure"`; `Model\Config` decrypts only when a client is built. The environment/key prefix pair is validated by the SDK. |
| CSRF | The webhook controller implements `CsrfAwareActionInterface` + `HttpPostActionInterface` and is authenticated by the HMAC signature over the raw body (`$request->getContent()`), both `sha256=` and `t=,v1=` formats, 5-minute tolerance, constant-time comparison, secret rotation. Admin settings go through Magento's system configuration form with its form key. The return and cancel routes are `GET`, change nothing on the strength of their parameters, and require the per-order random token issued at session creation (`hash_equals`). |
| ACL | `etc/acl.xml` declares `Qasimha_Payment::config` under `Magento_Payment::payment`; the settings group lives in the `payment` section and inherits that resource. No admin controllers are added. |
| Trust boundary | Both the return route and the webhook re-read the order with `orders()->get()` and apply `Model\Outcome\OrderOutcomeRule`: only `Confirmed` with the same reference and the same grand total to the halala marks the order paid. |
| Replay | `qasimha_webhook_event` primary key on `X-Qasimha-Event-Id`; a redelivery answers 200 without being applied. |
| Browser code | The widget bundle holds only the publishable key, uses Shadow DOM and DOM APIs, no `innerHTML`, no storage, no cookies. Inline configuration is emitted through `SecureHtmlRenderer` so it works under Magento CSP; `etc/csp_whitelist.xml` adds `connect-src` for `api.qasimha.com` and `api-uat.qasimha.com` only. |
| Logging | `Logger\Log` accepts scalars only, so a model or a request body cannot be logged; keys are masked; shopper data never reaches the log. Informational entries require the debug switch. |
| PCI | No card data anywhere; the store remains in SAQ-A scope. |
| Uniform decline | One neutral decline sentence, in `Controller\Checkout\Messages::declined()`, for every refusal; the reason stays in the admin comment. |
| Currency display | Shopper-facing amounts are rendered by the widget with the riyal symbol to the left of the number; admin comments use `Order::formatPriceTxt()`. The module prints no currency code or word beside an amount. |

## Tests

| Suite | Scope |
|---|---|
| `Test/Unit/Model/Request/SessionRequestBuilderTest` | A 3-line order with tax, shipping, item and shipping discount; both basket identities; fractional quantity; unit price that does not multiply back; store credit and surcharge residuals; virtual orders; SDK acceptance of the built request. |
| `Test/Unit/Model/Request/PhoneNormalizerTest` | Saudi local, international and malformed numbers. |
| `Test/Unit/Model/Outcome/OrderOutcomeRuleTest` | Every status, name and integer forms, halala comparison, reference mismatch. |
| `Test/Unit/Model/Webhook/EventProcessorTest` | The contract vectors (`contract/fixtures/webhook-signature.json`, both formats, rotated secret), tampered and missing signature, tolerance, duplicate delivery, unknown order, id mismatch, total mismatch, paid/reversed/voided/declined outcomes, invalid body, missing secret. |
| `Test/Unit/Model/Url/ReturnUrlBuilderTest` | Merchant URL triple, encoding, store-code base paths, refused bases. |
| `Test/Unit/FixturesInSyncTest` | The local vector file is byte-identical to the contract snapshot. |

End-to-end run against the sandbox on a disposable store: **not yet recorded**. The module has
not yet been installed on a Magento store; the screenshot set the review asks for is to be added
under `dev/` before submission.

## Results (2026-09-25, `composer:2.7`, PHP 8.3.12)

```
composer test : OK (62 tests, 146 assertions)
composer cs   : 0 errors, 0 warnings (Magento2 ruleset, magento/magento-coding-standard 41)
composer lint : php -l: 70 files checked, 0 with errors
composer validate --no-check-publish : valid (warnings: version field present, which the
                Marketplace requires; unbound "*" constraint on qasimha/php-sdk, pinned at release)
```
