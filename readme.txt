=== Avatcado VAT Checks for WooCommerce ===
Tags: vat, gst, woocommerce, checkout
Requires at least: 7.1
Tested up to: 7.2
Requires PHP: 8.3
Stable tag: 0.1.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Check VAT and GST numbers at checkout. Keep orders moving when a registry is unavailable.

== Description ==

Support classic checkout and the Checkout block. Local syntax checks run without a key. Optional registration checks use your Avatcado account and can use its allowance. No automatic tax exemption or change to payment status is made.

Simulated, stale or mismatched results leave orders open for staff review. Only a completed negative result for the submitted number from its primary register can trigger the optional registration block.

== Installation ==

1. Activate WooCommerce 11.3 or later.
2. Upload the release ZIP in Plugins and activate it.
3. Choose WooCommerce, Settings, Integration, Avatcado. Enable local checks first.
4. For remote checks configure AVATCADO_WOOCOMMERCE_API_KEY on the server and update the store privacy notice.
5. For block checkout, confirm the Order information block is present before requiring the field.

== External services ==

Only remote mode sends supported VAT or GST numbers to https://api.avatcado.com on checkout submission or a staff recheck. It uses the merchant's server credential. Local checks and draft updates make no Avatcado requests. The number, outcome and UTC time are saved with the order. The plugin does not send billing names, addresses, cart items or payment information.

Review the service terms at https://www.avatcado.com/terms and the privacy policy at https://www.avatcado.com/privacy.

== Changelog ==

= 0.1.0 =
Initial candidate for classic checkout, the Checkout block and High-Performance Order Storage.
