# Contributing

Use PHP 8.3 through 8.5 and Composer 2. Install cURL, DOM, GD, mbstring, mysqli, PDO SQLite, SimpleXML, SQLite3, XML, XMLWriter, ZIP and the unzip command. Tests use synthetic inputs. They require no API key or running web server.

## Build and verify

Composer normally resolves the PHP SDK from Packagist. To review a different source, set `AVATCADO_PHP_REVISION` to the reviewed lowercase 40-character commit in the official PHP SDK repository. Alternatively set `AVATCADO_PHP_ZIP` and `AVATCADO_PHP_SHA256` together to use a verified local release archive. Supply only one source. These overrides affect a disposable Composer manifest.

The plugin verifies the PHP SDK 0.1.0 source and license from `519dbdee7219a458f4f90e21184d4c2ef8ff1c06`. Start in a fresh checkout when switching revisions. Composer can reuse an older installation with the same version. Both packaging and verification check the installed SDK source and license.

To review a new SDK, run the command below from each of the official source and verified distribution roots. The digests must match. Review any changes, update the pin in `scripts/package.php` and repeat the offline checkout tests before accepting the update.

```sh
find LICENSE src -type f | LC_ALL=C sort | xargs shasum -a 256 | shasum -a 256
```

```sh
sh scripts/download.sh 7.2 11.4.1 build-archives
sh scripts/check.sh 7.2 11.4.1 build-archives build
```

Both output paths must be new. Downloading development packages requires access to the package hosts. The consumer verifies pinned WordPress, WooCommerce and SQLite integration digests before extraction. It runs with outbound WordPress HTTP calls intercepted, external mail disabled, scheduled tasks disabled and a synthetic credential.

The check runs PHPUnit, PHPStan, coding standards and the offline example. It writes `build/avatcado-woocommerce-0.1.0.zip`, verifies its contents, rejects a damaged copy, extracts it into a fresh shop outside the checkout and executes the required consumer phases. The temporary shop is disposable. Set `TMPDIR` to a dedicated scratch directory when managing its lifetime.

Once dependencies are present you can work offline.

```sh
vendor/bin/phpunit
vendor/bin/phpstan analyse --no-progress
vendor/bin/phpcs
php examples/checkout.php
sh scripts/verify.sh 7.2 11.4.1 build-archives build-local
```

Write a failing test before changing a setting or checkout decision. Exercise classic order creation, block checkout, draft updates, both order storage modes, unexpected response content, incomplete registrations, permission failures and erasure. Include a negative installation test for packaging changes.

## Platform conventions

The block implementation uses the [additional checkout fields API](https://developer.woocommerce.com/docs/block-development/extensible-blocks/cart-and-checkout-blocks/additional-checkout-fields/) with an order-only field. The [classic checkout filter](https://developer.woocommerce.com/docs/code-snippets/customising-checkout-fields/) adds a field under billing. Both paths use [WooCommerce order CRUD for HPOS](https://developer.woocommerce.com/docs/features/orders/high-performance-order-storage/recipe-book/). Keep remote decisions on final submission or authorized staff recheck.

Update the two tested WordPress and WooCommerce series according to the [version support policy](https://developer.woocommerce.com/docs/contribution/contributing/version-support-policy/). When refreshing the pinned archives verify the complete file lists against WordPress's core and plugin checksum services. Install the new artifacts in disposable stores before editing compatibility headers.

## Release and compatibility

Use semantic versioning. Announce breaking changes in a minor release before 1.0 or a major release afterwards. Include migration instructions for saved options, order fields and settings. Preserve historical order data unless an authorized erasure is requested.

The plugin packages the SDK under a private namespace to avoid class collisions. Keep the SDK license with its scoped source. Public CI uploads verified candidates only. A separate protected check must approve the exact ZIP digest, source revision and staging revision before release. Install and repeat the checks on the final distributed ZIP. Stop promotion on failure.

For a proposed listing, follow the [WordPress directory guidelines](https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/), [Woo Marketplace requirements](https://developer.woocommerce.com/docs/woo-marketplace/submitting-your-product/) and current Quality Insights tests. Complete and verify any marketplace review separately.

## WordPress.org submission build

The directory derives `avatcado-vat-checks-for-woocommerce` from the plugin name. Confirm the proposed slug before submission. The directory package uses that folder and translation domain. The default GitHub package keeps its existing folder. Activate only one distribution on a store.

Both builds first check the complete SDK source and license, including the cURL implementation. The directory build then uses the plugin’s restricted WordPress transport in place of cURL and parses URLs through WordPress. It escapes exception messages separately from request IDs, response codes and retry metadata. Review the adapter in `scripts/wordpress/adapt.php` on every SDK update.

The offline suite installs both ZIPs in separate stores. The release matrix job attaches each tested ZIP to its own versioned CI artifact. Keep the directory candidate from the wordpress-org subfolder separate from the direct download. Compare its SHA-256 with the independent protected check before any directory submission. Run the official [Plugin Check](https://wordpress.org/plugins/plugin-check/) in new-submission mode on the exact directory build and repeat the checkout tests before submitting.

For a reproducibility check, build a second copy in a fresh directory and compare it byte for byte with the versioned directory candidate. Filename changes do not authorize a new build. A verified direct download does not approve the directory package.

```sh
export TZ=UTC
directory=$(mktemp -d)
archive="$directory/avatcado-vat-checks-for-woocommerce.zip"
php scripts/package.php build "$archive" --wordpress-org
php scripts/package.php verify "$archive" --wordpress-org
```
