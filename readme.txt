=== Woo Beyounger Payment ===
Contributors: carterchenrj
Tags: woocommerce, payment, beyoungerpay
Requires at least: 6.0
Tested up to: 6.6
Requires PHP: 7.4
Stable tag: 1.0.18
License: GPLv2 or later

BeyoungerPay hosted checkout and tokenized card payments for WooCommerce.

== Description ==

Shipment tracking synchronization: changes to `_wc_shipment_tracking_items` enqueue background jobs for BeyoungerPay orders. New and changed items are posted to `/gateway/service/shipment`; deleted items are retained in the payment system. There is no historical scan or manual order action. Deploy the gateway shipment endpoint and source-ID/version schema migration first.

The integration listens to WordPress post-meta and WooCommerce order-meta events, coalesces events within each request, and serializes work per order. It sends at most five changed items per job, with up to eight delayed retries (60 seconds, 180 seconds, 540 seconds, then increasing to a six-hour cap). Retries read the current order data. Background timing depends on the site's Action Scheduler/WP-Cron runner; this is asynchronous, not a guarantee of immediate delivery.

New payment attempts store their environment and merchant email on the order. Orders without a saved environment default to live for shipment synchronization, regardless of the current plugin environment setting. There is no automatic fallback to sandbox; a successful sync saves the chosen environment. Shipment status and delivery time are not inferred from tracking numbers. Errors are logged under `beyounger-shipment-sync` without credentials or complete payloads. Orders awaiting a payment transaction number resume when it is recorded.

The official Shipment Tracking formatter (`WC_Shipment_Tracking_Actions::get_instance()->get_tracking_items`) is used when available. Built-in carrier links must come from the formatter; unsupported versions log an error rather than inventing a URL. Custom carrier names receive a deterministic `custom_` code. Source tracking IDs must be present. Verify the installed Shipment Tracking/ShipStation version on a staging site; this repository does not include the paid extension.

This plugin adds a BeyoungerPay payment method to WooCommerce.

Implemented flows:

* Create payment transactions through BeyoungerPay direct payment API.
* Credit cards use Hosted Checkout by default. Select on-site payment to use the tokenized iframe.
* Show multiple BeyoungerPay payment methods at checkout.
* Supports both WooCommerce classic checkout and Checkout Blocks.
* Supports UTM whitelist visibility rules.
* Supports per-payment-method single-order amount limits.
* Supports per-payment-method daily successful payment limits.
* Returning customers with a paid order older than 30 days and no refunds bypass UTM restrictions.
* Verify asynchronous notifications with SHA-256 signatures.
* Update WooCommerce orders for paid, failed, refunding, refunded, complaint, chargeback, and chargeback_reverse states.
* Submit WooCommerce refunds to BeyoungerPay.
* Supports sandbox and live credentials.

Credit Card Payment Mode defaults to Redirect (Hosted Checkout) on new installs and upgrades. Customers enter card details at the returned pay_url. On-site mode uses an iframe and submits a card token. The signed allowed_card_brands extension applies to on-site mode. The hosted cashier controls card acceptance for redirects.

Live Host and Sandbox Host apply to transaction creation for all payment methods. Leave either blank to derive its HTTPS origin from the WordPress home URL. For shop.example.co.uk the defaults are https://cashier.example.co.uk and https://cashier-sandbox.example.co.uk. Set up DNS, TLS and payment routing before enabling checkout. Enter a trusted HTTPS origin without a path to override the default. Localhost and IP sites require an override. The plugin appends /gateway/payment/transaction. Refunds, iframe and shipment endpoints stay unchanged.

Domain matching uses a local ASCII snapshot of https://publicsuffix.org/list/public_suffix_list.dat (MPL 2.0).

== Installation ==

Customer IP fallback (1.0.16) requires no additional merchant settings. Valid public order IPs are retained. Empty or unusable IPs are resolved from the current payment request and saved before calling the payment API. Direct connections and direct Cloudflare edge connections are recognized automatically. No external "what is my IP" service is called; such services return the merchant server's outbound IP.

Cloudflare IPv4/IPv6 edge ranges are built in, checked against https://www.cloudflare.com/ips-v4/ and https://www.cloudflare.com/ips-v6/ on 2026-12-06. CF-Connecting-IP is accepted only when the immediate REMOTE_ADDR belongs to an official Cloudflare edge range. Cloudflare Pseudo IPv4 overwrite mode uses CF-Connecting-IPv6. Future Cloudflare range changes require an updated plugin. Workers must preserve the original client address.

There are no new settings, and previously saved trusted_proxy_ranges/trusted_proxy_header values are ignored. Unknown CDN/reverse proxies, Cloudflare Tunnel and extra internal proxy hops cannot be authenticated automatically. If fallback is needed and the request has unknown forwarding metadata, a private peer, or no usable public address, payment continues with an empty customer.ip. IP resolution alone never blocks a payment or adds a customer-facing error. Existing order IP data is only updated when a usable address is resolved; otherwise the stored value is preserved and is not sent as the customer IP. An optional debug log records that resolution was unavailable. The plugin rejects private/reserved addresses, SERVER_ADDR and known Cloudflare edge addresses. It does not blindly use X-Forwarded-For or X-Real-IP. A valid saved IP's historical provenance cannot be verified, and an unknown public proxy with no forwarding metadata is indistinguishable from a direct visitor. A hosting operator may need to restore visitor addresses correctly for unsupported proxy topologies; no additional merchant settings are required to continue payment. The upstream payment service still determines whether it accepts a transaction with an empty customer IP.

1. Copy the `woo-beyounger-payment` directory into `wp-content/plugins/`.
2. Activate "Woo Beyounger Payment" in WordPress admin.
3. Go to WooCommerce > Settings > Payments > BeyoungerPay.
4. Enter merchant email and the API key for the selected environment.
5. Enable the payment method.

== BeyoungerPay Settings ==

Notification URL:

`https://your-domain.com/wc-api/wc_gateway_beyounger/`

The plugin sends this URL automatically as `notify_url` when creating a transaction.

Browser callback URL:

The plugin sends the WooCommerce order payment URL as `callback_url`, with an order key and a Beyounger return marker. On return, paid orders go to the order received page. Pending orders show a confirmation screen that checks the local WooCommerce order status while waiting for the webhook. Failed orders can be retried from the original order payment page.

If the upstream browser redirect drops WooCommerce's order key but still returns a known Beyounger `order_id`, the plugin repairs the callback before WooCommerce renders the page. Credit card payments also work on the keyed order payment page. Each attempted transaction uses a distinct merchant reference; the cart remains available until the order is confirmed paid.

UTM visibility:

Preferred Channel methods require a matching UTM whitelist rule or an eligible returning customer. Standard Channel also allows other visitors; all other availability checks and amount limits still apply. Each payment method has its own Channel setting, defaulting to Preferred Channel. One source is configured per line:

Credit Card has two configurable brand lists: Supported Card Types (Preferred Customers), for CUSTOM_FD14=0/1, defaults to Visa, Mastercard, Discover and Amex; Supported Card Types (Standard Customers), for CUSTOM_FD14=2, defaults to Visa only. Each list must contain at least one brand. Classic and Blocks checkout display the selected brands using assets/visa.svg, assets/mastercard.svg, assets/discover.svg and assets/amex.svg.

The config API reads and updates supported_card_types_preferred and supported_card_types_standard as JSON arrays of lowercase brand identifiers: visa, mastercard, discover, amex. Empty arrays and unknown brands are rejected. Missing settings use the defaults above. The admin merchant website management screen supports both lists, channel_card, and all six successful_payment_limit_standard_{method} settings.

Config responses include plugin_version and supported_config_keys. Admin displays the reported version and disables unsupported fields with a plugin-update notice. An explicit capability list takes precedence. For legacy plugins without a list, admin uses returned fields plus source-verified capabilities: 1.0.7 supports amount ranges and original daily limits for the first five methods; 1.0.8 adds Card to crypto; 1.0.9/1.0.10 also support all six channel settings. This avoids disabling supported but never-saved settings omitted by legacy exports. New Standard Customers limits and card-type settings are not inferred for these old versions. Unknown versions rely on returned fields only. Admin submits changed fields only, rechecks capabilities and config_version before writing, and compares each requested value against both the update response and a subsequent GET. Equivalent decimal formats and card-brand ordering compare equal. Missing or different values produce a verification error instead of a success message. Legacy plugin versions may replace explicitly blank amount limits with defaults; version 1.0.11 preserves blank as unlimited.

In on-site mode the plugin sends allowed_card_brands as a comma-separated list to the hosted card form and the payment API. For requests containing this field, append "|allowed_card_brands=" followed by its exact value to the existing payment signature input before hashing. Deploy the gateway changes BEFORE this plugin: Merchant/Main verifies this signed policy, Misc/CardBrands supplies the same brand ranges and lengths to PHP and JavaScript, and Transaction/Main enforces both the stored token policy and the current payment policy. Legacy requests without this field retain their previous signature; allowed_card_brand=visa remains supported for older plugins. Card number length and Luhn checks are separate from brand permission checks.

`google`

`facebook`

`partner-*`

The plugin treats bare values as `utm_source` values and generates test links in the settings page. Advanced rules are still supported:

`utm_source=google&utm_campaign=spring`

Only matching UTM values are stored for checkout. A non-whitelisted UTM visit clears the stored UTM marker. Direct visits do not overwrite the stored marker. Returning customers are always allowed when they have a paid order older than 30 days and that qualifying order has no refunds.

Order traffic metadata:

When a BeyoungerPay transaction is created, the plugin stores the traffic context on the WooCommerce order as order meta only. It is not shown on the WP order screen by default:

* `_beyounger_traffic_source_type`: `returning_customer`, `utm_source`, `referer`, or `unknown`
* `_beyounger_traffic_source`: returning customer marker, UTM source value, referer host, or `unknown`
* `_beyounger_is_returning_customer`: `yes` or `no`
* `_beyounger_cus_fd14`: exact customer-type flag sent to BeyoungerPay (`1` for returning customer, `0` for new customer)
* `_beyounger_utm_source`, `_beyounger_utm_medium`, `_beyounger_utm_campaign`, `_beyounger_utm_term`, `_beyounger_utm_content`
* `_beyounger_utm`: JSON snapshot of captured UTM values
* `_beyounger_raw_utm`: JSON snapshot of all captured UTM values, including non-whitelisted sources
* `_beyounger_raw_utm_source`: raw `utm_source`, including non-whitelisted sources
* `_beyounger_has_referer`: `yes` or `no`
* `_beyounger_referer`: captured external referrer URL
* `_beyounger_referer_host`: captured external referrer host

The same traffic context is also sent to BeyoungerPay in the transaction `extra` field as a JSON string:

The top-level transaction parameter `CUSTOM_FD14` is also sent as `1` for a returning customer and `0` for a new customer. It uses the same returning-customer rule as the UTM gate: a paid order older than 30 days with no refund activity.

```json
{
  "plugin": {
    "name": "woo-beyounger-payment",
    "version": "1.0.8"
  },
  "wordpress": {
    "site_url": "https://merchant.example/",
    "order_id": "123"
  },
  "traffic": {
    "source_type": "utm_source",
    "source": "google",
    "is_returning_customer": false,
    "utm": {
      "utm_source": "google"
    },
    "raw_utm": {
      "utm_source": "google"
    },
    "referer": "https://example-referrer.com/page",
    "referer_host": "example-referrer.com"
  }
}
```

The `extra` field does not include card data or API keys.

Beyounger config sync APIs:

The plugin keeps the existing local WP settings behavior and also exposes signed REST APIs for Beyounger to pull or update non-secret plugin configuration.

Endpoints:

* `GET /wp-json/beyounger/v1/config`: pull current config
* `POST|PUT|PATCH /wp-json/beyounger/v1/config`: update config

Required headers:

* `X-Beyounger-Trade-Email`
* `X-Beyounger-Request-Time`
* `X-Beyounger-Nonce`
* `X-Beyounger-Sign`

Signature:

`sha256(secret + METHOD + ROUTE + request_time + nonce + trade_email + sha256(raw_body))`

The `secret` is the Config Sync Secret setting. If it is empty, the plugin falls back to the active environment API key. API keys and the sync secret are never returned by the config pull endpoint; only boolean flags such as `has_live_api_key` are returned.

The update endpoint only accepts non-secret business configuration such as BeyoungerPay enablement, UTM whitelist, payment method titles/descriptions, single-order amount ranges, and daily successful payment limits. It does not allow remote updates to API keys, Config Sync Secret, merchant email, callback base URL, or environment. Merchant email is only used from the signed request header to verify that the request targets the correct merchant site.

Example update body:

```json
{
  "config_version": 12,
  "updated_at": 1786617400,
  "config": {
    "enabled": "yes",
    "utm_whitelist": "google\nfacebook",
    "enabled_card": "yes",
    "max_order_amount_card": "500",
    "successful_payment_limit_card": "5000",
    "successful_payment_limit_standard_card": ""
  }
}
```

Daily successful payment limits:

Each BeyoungerPay method has its own single-order amount range. Credit Card, PayPal, Google Pay, Cash App, Apple Pay, and Card to crypto default to 0 to 500. When the current order total is outside a method's range, that method is hidden from checkout. Leave either the minimum or maximum amount empty to disable that side of the range for that payment method.

Each BeyoungerPay method has two independent daily successful payment limits, displayed next to each other in settings:

* Successful Payment Limit (Preferred Customers): CUSTOM_FD14=0/1, including whitelisted visitors and eligible returning customers. Existing configured limits are preserved; the default is 5000.
* Successful Payment Limit (Standard Customers): CUSTOM_FD14=2. The default is empty (no limit).

Totals use orders paid today in the site timezone with processing or completed status, grouped by the customer flag saved on the order. Legacy orders without a flag count toward Preferred Customers. Refunded amounts are subtracted. When a group's total exceeds its limit, that payment method is hidden and payment submission is rejected only for that group. The other group and other payment methods remain independent. A total equal to the limit still allows payment, and the current order amount is not added before checking. Leave either limit empty to disable that group's limit.

The signed config endpoints support the existing successful_payment_limit_{method} keys for Preferred Customers and the new successful_payment_limit_standard_{method} keys for Standard Customers. The method suffixes are card, paypal, google_pay, cash_app, apple_pay, and card_to_crypto. An empty string means no limit.

Card to crypto:

Card to crypto uses the Credit Card icon and redirects to the payment URL returned by BeyoungerPay. It does not display the hosted card form or submit card[token]. Transaction parameters are method_type=10, pay_method=C01, request_type=1, and 3ds_mode=1 by default.

It is disabled by default, with a single-order range of 0 to 500, a Preferred Customers daily successful payment limit of 5000, and no Standard Customers daily limit. It shares the existing credentials, environment, UTM and returning-customer rules, notification handling, and refund flow.

The signed config GET and POST/PUT/PATCH endpoints support these Card to crypto fields:

* enabled_card_to_crypto
* title_card_to_crypto
* description_card_to_crypto
* min_order_amount_card_to_crypto
* max_order_amount_card_to_crypto
* successful_payment_limit_card_to_crypto
* successful_payment_limit_standard_card_to_crypto

== Signature Reference ==

Payment:

`sha256(api_key + request_time + trade_email + order_id + pay_method + amount + currency)`

Notification:

`sha256(api_key + request_time + trade_email + transaction_no + status + pay_method + gateway_amount + gateway_currency)`

Refund:

`sha256(api_key + request_time + trade_email + transaction_no + amount)`

== Changelog ==

= 1.0.18 =

* Default credit cards to Hosted Checkout and retain optional iframe tokenization.
* Derive transaction hosts from the store domain and allow separate live and sandbox overrides.

= 1.0.16 =
* Based on 1.0.14; does not include the additional payment methods from 1.0.15.
* Resolve and save a public customer IP from the current payment request when the saved order IP is empty or unusable.
* Automatically recognize direct and Cloudflare edge connections without adding merchant settings; never blindly trust arbitrary forwarding headers.
* Reject private, reserved, known server and Cloudflare edge addresses as customer IPs. If no reliable IP is available, continue payment with an empty customer.ip, without blocking checkout or overwriting existing order IP data.

= 1.0.14 =
* Require a billing phone number when a BeyoungerPay payment method is selected in classic or block checkout.
* Stop BeyoungerPay payment attempts with a missing billing phone before calling the payment API.

= 1.0.13 =
* Load the hosted card form when Credit Card is selected in classic and Blocks checkout.
* Cache daily successful payment totals briefly and refresh them when orders or refunds change.
* Reduce repeated returning-customer lookups during checkout.

= 1.0.12 =
* Fix the failed-payment retry link so WooCommerce displays the order payment form.
* Support hosted credit card payments on the WooCommerce order payment page.
* Use distinct merchant references for retries and ignore stale failed notifications from earlier attempts.
* Show a confirmation screen while a returned payment awaits webhook confirmation.
* Keep the checkout cart until the related order is confirmed paid.

= 1.0.11 =
* Add separate Standard Customers limits and configurable Credit Card brands.
* Report supported_config_keys in config GET and update responses so admin can disable unsupported fields.
* Show the merchant plugin version in admin and verify returned configuration values after updates.
* Preserve explicitly blank amount limits as unlimited; apply defaults only to missing settings.
* Reject reused configuration versions and report settings persistence failures.

= 1.0.10 =
* Display the VISA icon only for Credit card visitors classified as CUSTOM_FD14=2.
* Restrict only CUSTOM_FD14=2 credit card payments to VISA with matching gateway support; preserve other visitors' supported brands.

= 1.0.9 =
* Add independent Preferred Channel and Standard Channel settings for all six payment methods.
* Preserve returning-customer (CUSTOM_FD14=1) and whitelist (CUSTOM_FD14=0) priority; use CUSTOM_FD14=2 only for Standard Channel fallback traffic.
* Support channel settings in signed configuration sync.

= 1.0.8 =
* Add Card to crypto with classic and Blocks checkout, independent settings and limits, refunds, and signed config read/update support.

= 1.0.7 =
* Send `CUSTOM_FD14=1` for returning customers and `CUSTOM_FD14=0` for new customers in every payment transaction.

= 1.0.6 =
* Keep merchant email out of config sync payloads and use it only for signed request verification.

= 1.0.5 =
* Remove the unnecessary config sync alias endpoint, keep only config pull/update APIs, and restrict remote updates to non-secret business settings.

= 1.0.4 =
* Add signed Beyounger config pull and update REST APIs.

= 1.0.3 =
* Preserve non-whitelisted UTM values in `raw_utm` for returning-customer traffic attribution.

= 1.0.2 =
* Send order traffic context to BeyoungerPay in the transaction `extra` field.

= 1.0.1 =
* Store BeyoungerPay order traffic metadata for returning customers, UTM sources, and external referrers.

= 1.0.0 =
* Initial release.
