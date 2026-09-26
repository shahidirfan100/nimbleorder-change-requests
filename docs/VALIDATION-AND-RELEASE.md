# Validation and release report

Validation completed on 2026-09-26. The results below apply to the source and packaged plugin in this delivery.

## Checks passed

| Check | Result | Environment and evidence |
|---|---|---|
| PHP syntax | PASS | All 8 plugin PHP files passed `php -l` on PHP 8.5.8. |
| JavaScript syntax | PASS | `assets/js/request-form.js` passed `node --check` on Node 24.13.0. |
| WordPress PHP coding standards | PASS | The Plugin Check plugin's bundled PHPCS passed the `WordPress-Extra` and `WordPress-Docs` standards on the delivered PHP source. |
| PHP 7.4 runtime on final ZIP | PASS | The final install ZIP activated in WordPress Playground on PHP 7.4, WordPress 6.9.5, WooCommerce 10.8.1; all 28 runtime assertions passed with `WP_DEBUG` enabled. |
| WooCommerce 9.x runtime | PASS | WordPress Playground, PHP 7.4, WordPress 6.9.5, WooCommerce 9.9.7; activation and 28 runtime assertions passed. |
| Current runtime and HPOS | PASS | WordPress Playground, PHP 8.3, WordPress 7.0.2, WooCommerce 10.9.1; HPOS was confirmed active and all 32 runtime assertions passed with `WP_DEBUG` enabled. |
| Latest runtime and HPOS on final ZIP | PASS | The final install ZIP activated in WordPress Playground on PHP 8.3, WordPress 7.1.2, WooCommerce 11.1.2; HPOS was explicitly enabled and all 32 runtime assertions passed with `WP_DEBUG` enabled. |
| Guest request submission | PASS | Signed guest POST with a valid nonce created one pending request, stored the message and proposal, and left the paid order and payment values unchanged. Both outbound email calls were captured locally; delivery was not attempted. |
| Merchant approval | PASS | Authenticated POST with a valid nonce applied only the proposed delivery address and recorded the approved audit action. |
| Merchant rejection | PASS | Authenticated POST with a valid nonce recorded rejection and preserved the existing order address. |
| Merchant clarification | PASS | Authenticated POST with a valid nonce kept the request open, recorded the merchant message, and preserved the order address. |
| Release media | PASS | WordPress.org icons, banners, and three screenshots have the standard filenames and expected banner/icon dimensions. WooCommerce listing media has separate banner and screenshot files. |
| Package boundaries and checksums | PASS | The install ZIP, WordPress.org `assets/` ZIP, and WooCommerce media ZIP have the expected top-level paths and contents; all three match `SHA256SUMS.txt`. |

The runtime assertions cover plugin activation, private request storage, paid-order eligibility, address/state/postcode validation, signed-link expiry and tamper rejection, duplicate blocking, no edit on submission, WooCommerce CRUD approval behavior, sanitized phone persistence, unchanged totals and transaction IDs, stale-value protection, order locks and closed statuses, tracking-key warnings, and privacy export/erasure. Both current-stack runs confirmed HPOS storage. WooCommerce 11.1.2 normalizes the test phone to digits; an enabled On hold status still fails the paid-order check because WooCommerce does not mark that status paid.

## Not run

- The full WordPress Plugin Check scan did not complete. Its UI returned HTTP 400 because PHP_CodeSniffer's report writer requested an exclusive file lock that the Playground virtual filesystem does not support. The standalone `WordPress-Extra` and `WordPress-Docs` checks above did pass against the delivered source.
- WordPress.org SVN submission.
- WooCommerce Quality Insights Toolkit (QIT) API, end-to-end, activation, security, PHPCompatibility, malware, and validation suites. These are required parts of the Woo Marketplace submission process and must be run through an approved vendor account.
- Live email delivery through a store's configured mail provider.
- A live browser test with a production theme or a real customer account.
- MySQL/MariaDB, legacy WordPress-post order storage, and HPOS compatibility-sync mode.
- The declared minimum WordPress 6.5 and WooCommerce 8.2 versions. The tested pairs are WordPress 6.9.5 with WooCommerce 9.9.7 and 10.8.1, WordPress 7.0.2 with WooCommerce 10.9.1, and WordPress 7.1.2 with WooCommerce 11.1.2.

The plugin declares HPOS compatibility and its runtime tests used WooCommerce CRUD with HPOS active. That does not substitute for the unrun legacy-storage or MySQL/MariaDB checks.

## Before submission

1. Run WordPress Plugin Check against the final ZIP and address any findings.
2. Submit the ZIP and testing instructions through an approved Woo Marketplace vendor account, then pass the required QIT suites and reviewer process.
3. Test the declared minimum versions if support for WordPress 6.5 and WooCommerce 8.2 is retained.
4. Test outbound email and the guest form in a staging store using the intended theme and configured mail transport.
5. If publishing to WordPress.org, upload the separate top-level `assets/` media directory beside `trunk`; do not put it inside the plugin ZIP.

See the official [Woo Marketplace submission checklist](https://developer.woocommerce.com/docs/woo-marketplace/submitting-your-product) and [WordPress.org plugin asset guide](https://developer.wordpress.org/plugins/wordpress-org/plugin-assets/) for submission requirements and asset placement.

