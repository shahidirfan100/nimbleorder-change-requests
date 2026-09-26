# Privacy and security

## Data handled

For each request the plugin stores the WooCommerce order ID, customer email, request state, a snapshot of relevant existing address and phone values, proposed changed values, customer and merchant messages, timestamps, actor ID, and IDs of private order notes created for the audit trail. It does not store raw IP addresses, payment data, product data, or carrier credentials.

The request form is reachable only through a signed URL containing the WooCommerce order key. The signature is an HMAC based on the order ID, order key, and expiry, and the expiry cannot exceed the configured request window. The request page sends no-cache and no-index headers. Request records are private, hidden from the public REST API, and not publicly queryable.

Submission uses a nonce, validates paid status, age, configured status, lock state, order key, signature, and an open-request check. A short-lived rate limit is keyed by a one-way hash of the order ID and connection address. Admin decisions require the `manage_woocommerce` capability and a nonce. Address updates use WooCommerce order CRUD and a fixed field allowlist.

The plugin sends a receipt and decision email to the order's billing email address and a new-request notification to the WordPress site administrator. Email transmission is handled by the site's configured WooCommerce/WordPress mail transport. The plugin does not send data to an external API or include analytics or telemetry.

## Data retention and deletion

Request details and private order notes remain until the request is erased, the order or request is removed, or optional uninstall cleanup is enabled. The plugin registers WordPress personal-data exporter and eraser callbacks. Erasure removes the request records and private order notes created by those requests; WooCommerce's own tools handle the underlying order data.

Optional uninstall cleanup is disabled by default to preserve merchant audit records if the plugin is removed temporarily. If enabled, `uninstall.php` removes request records, associated notes, lock metadata through WooCommerce order CRUD, and plugin settings.

Suggested privacy-policy text is registered with WordPress and can be reviewed at **Settings → Privacy**. Store owners remain responsible for adopting accurate privacy disclosures for their full site and mail setup.

## Scope limits

The metadata warning searches order key names for common tracking and label fragments, and can be extended with `ocrw_tracking_meta_key_patterns`. It is a review reminder, not a carrier integration or a guarantee that all custom shipping metadata is detected. The plugin never changes or verifies external carrier labels or tracking records.
