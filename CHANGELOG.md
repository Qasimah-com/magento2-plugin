# Changelog

All notable changes to this module are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the module follows
[Semantic Versioning](https://semver.org/).

## [Unreleased]

## [0.1.0] - 2026-09-25

### Added

- Payment method `qasimha` on the Magento 2.4.4+ checkout: places the order as pending payment,
  creates the hosted checkout session through the Qasimha PHP SDK and redirects the shopper.
- Return and cancel routes that confirm the outcome with `GET /merchant/orders/{id}` before the
  order is invoiced; the return URL parameters are never trusted.
- Webhook endpoint `qasimha/webhook` with HMAC verification over the raw body, de-duplication on
  the event id, and the same confirmation rule as the return route.
- Fulfilment on the first shipment (or on invoice for orders with nothing to ship), refund from the
  credit memo, and cancellation of unpaid orders through the API.
- Instalment widget on the product and cart pages and the payment-method card at checkout,
  loaded with the publishable key only.
- Arabic and English copy, encrypted key storage, `var/log/qasimha.log` debug channel.
