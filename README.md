# Avatcado VAT Checks for WooCommerce

<img src="https://www.avatcado.com/logo-512.png" width="64" height="64" alt="" />

[![CI](https://github.com/avatcado/avatcado-woocommerce/actions/workflows/ci.yml/badge.svg)](https://github.com/avatcado/avatcado-woocommerce/actions/workflows/ci.yml)
![WooCommerce](https://img.shields.io/badge/WooCommerce-11.3%20%7C%2011.4-7f54b3)
[![License](https://img.shields.io/badge/license-GPL--2.0--or--later-blue)](LICENSE)

Add a VAT or GST number to classic checkout or the Checkout block. Start with local syntax checks. Enable registration checks when you need them. Let shoppers finish an order during an outage and give staff a way to retry from the order screen.

For local testing, [build a plugin ZIP](CONTRIBUTING.md). Check [GitHub releases](https://github.com/avatcado/avatcado-woocommerce/releases) for published versions. WordPress.org and Woo Marketplace listings require separate approval.

## Install on a test store

1. Confirm your site meets the [tested requirements](#tested-requirements). Back up the store and use a test site first.
2. Upload the packaged `avatcado-woocommerce-0.1.0.zip` under **Plugins → Add Plugin → Upload Plugin**. To package a local build, follow the [build instructions](CONTRIBUTING.md). The release ZIP includes a private copy of the official [PHP SDK](https://github.com/avatcado/avatcado-php). A source checkout needs a build first.
3. Activate the plugin. Open **WooCommerce → Settings → Integration → Avatcado** or use **Settings** on the plugin row.
4. Choose **Check format on this site**, leave the number optional and save. Local checks need no account or credential.
5. Check the checkout page. The classic form places the field with billing details. In the block editor, make sure **Order information** is present in Checkout. Check express payment paths, guest checkout and mobile before requiring the field.

Try `DE111111111` for a recognized format, `de 111-111.111` for normalization and `DE123` for a correction message. An empty optional field still permits checkout. A recognized format alone says nothing about an active registration.

## Configure registration checks

Set `AVATCADO_WOOCOMMERCE_API_KEY` as a server environment variable. Alternatively, define the same constant in `wp-config.php` before WordPress loads, using a secret provisioned by your host.

```php
$credential = getenv('STORE_VAT_SERVICE_KEY');
if (is_string($credential) && $credential !== '') {
    define('AVATCADO_WOOCOMMERCE_API_KEY', $credential);
}
unset($credential);
```

The constant takes precedence. Give each store its own credential. The integration screen shows whether a live key, test key or no usable key is configured. This checks key syntax locally and preserves the mode of legacy Vatly keys. No credential is stored in plugin options or shown to the shopper.

Update the store privacy notice, then choose **Send numbers to Avatcado for registration checks**. This sends supported numbers to Avatcado and uses the merchant's API allowance. A test key uses simulated responses. Test results are marked for staff and can never reject a registration. Before switching to a live key, confirm your production configuration and review policy.

| Setting | Default | Effect |
| --- | --- | --- |
| Checkout VAT field | Off | Choose local syntax checks or explicitly enable registration checks. |
| Who must enter a number? | Optional | Required applies to every shopper. Use only if your entire checkout requires a business identifier. |
| When no active registration is found | Manual review | Optionally ask the shopper to correct the number after a fresh, completed negative response. |

No changes are made to tax rates, exemptions, totals, payment status or fulfillment. Apply your existing order and tax review procedures independently.

## Work with orders

Find **Avatcado VAT check** below billing details on the order page. The result includes a UTC timestamp. Use **Order actions → Recheck VAT registration** after service resumes or after correcting the credential. A retry is available to staff who can edit that order when the saved number is supported and remote mode is enabled. It replaces the prior result without changing the order total. An edit through the native additional field service clears the previous result.

| Outcome | Shopper experience | Staff action |
| --- | --- | --- |
| Missing optional number | Continue without a lookup | None |
| Malformed number | Correct the field | No lookup for local failures |
| Unsupported prefix | Continue | Check manually |
| Valid local format | Continue | Verify separately if needed |
| Active registration | Continue | Follow the store's normal review |
| No active registration | Continue or correct, per settings | Review when accepted |
| Stale, fallback or unknown result | Continue | Check the source or retry later |
| Registry outage, timeout or rate limit | Continue | Recheck when available |
| Access or configuration issue | Continue | Check the server credential |
| Simulated response | Continue | Use a live check before relying on the result |

Registration decisions require the expected primary source, matching number and country, and consistent freshness information. A current cached answer from the primary source can qualify. A mismatch goes to review. A Swiss UID may be recorded with Liechtenstein as its country. Missing public company details alone do not indicate a negative registration.

The plugin checks on final submission and explicit recheck. Updating the cart, editing a checkout draft and saving plugin settings do not consume requests. A shopper submitting again can cause another lookup. Apply the store's checkout rate limits.

## Data handling

The plugin uses the native order field `avatcado/vat-number`. It saves the normalized number, check status and UTC time on the order. The field is hidden from the standard block order confirmation. Store staff and extensions with order access can read it. Review custom templates and integrations before rollout.

Only a supported VAT or GST number is sent to `https://api.avatcado.com/v1/validate`. Authentication uses a server-side header. The plugin never includes shopper names, addresses, cart items or payment details in that request. It uses WordPress's HTTPS client, a two-second timeout, no redirects and no automatic retries. Keep keys, query strings and HTTP headers out of monitoring logs. Read the [service terms](https://www.avatcado.com/terms) and [privacy policy](https://www.avatcado.com/privacy).

The plugin participates in WooCommerce order export and personal data erasure while active. Removing it deletes its settings and leaves order history intact. Apply store retention policies before removal if these records must be erased.

## Tested requirements

| Component | Tested versions |
| --- | --- |
| WordPress | 7.1.5 and 7.2 |
| WooCommerce | 11.3.2 and 11.4.1 |
| PHP | 8.3, 8.4 and 8.5 |
| Storage | High-Performance Order Storage and classic order storage |
| Checkout | Native Checkout block Store API and classic checkout |

Use current upstream security patches. Automated checks install WordPress in disposable offline stores with SQLite as a test database. Use [WooCommerce's hosting recommendations](https://woocommerce.com/document/update-php-wordpress/) for production. Verify your actual theme, database, payment gateways and checkout customizations before launch.

## Development

The [offline example](examples/checkout.php) covers optional, malformed, unsupported, simulated and unavailable results. The [installed consumer](scripts/consumer.php) exercises both WooCommerce checkout paths, an outage, order review, staff permissions and erasure with synthetic inputs. See [contributing](CONTRIBUTING.md), [changes](CHANGELOG.md) and [security reporting](SECURITY.md).

## License

The plugin uses [GPL-2.0-or-later](LICENSE). The ZIP includes a private copy of the [Avatcado PHP SDK](https://github.com/avatcado/avatcado-php), distributed under the MIT license. Its copyright and license are in `sdk-license.txt`.
