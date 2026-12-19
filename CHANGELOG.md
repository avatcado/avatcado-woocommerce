# Changelog

## Unreleased

## 0.1.0

- Verify the bundled PHP SDK source and license. Its retry logic now rejects incomplete rate-limit responses and conflicting request IDs.
- Added optional VAT and GST checks to classic checkout and the Checkout block.
- Added local syntax validation and explicit remote registration checks through the official PHP SDK.
- Added order-level review status, staff rechecks, privacy export and erasure.
- Added offline tests for installation, checkout, outage handling and both storage modes.
- Route inconsistent or incomplete evidence to review. Reject partial HTTP responses and retain test mode for legacy keys.
