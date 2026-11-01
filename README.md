# NimbleOrder Change Requests for WooCommerce

![NimbleOrder Change Requests for WooCommerce](release-assets/wordpress-org/nimbleorder-logo.png)

Let customers request a delivery address or phone correction on an eligible paid order. A store manager reviews every request before WooCommerce order details change.

## What it does

- Adds expiring, signed request links to eligible customer order emails and My Account order views.
- Lets customers propose shipping address, phone, and message changes only.
- Keeps the existing order unchanged until a manager approves the request.
- Adds an approval queue under **WooCommerce → Order Change Requests** with old and proposed values, order status, shipping method, tracking or label metadata warnings, and an audit history.
- Sends customer and store email notifications when a request is submitted or decided.
- Adds private order notes and supports WordPress privacy export and erase tools.
- Uses WooCommerce order CRUD and declares HPOS compatibility.

The plugin never changes products, quantities, prices, coupons, totals, payment state, fulfillment status, carrier tracking, or shipping labels. The merchant must separately update or reprint any affected label.

## Requirements

- WordPress 6.5 or newer.
- PHP 7.4 or newer.
- WooCommerce 8.2 or newer.
- A paid WooCommerce order in a merchant-enabled status, within the request window, and not explicitly locked.

Completed, cancelled, refunded, and failed orders are always closed. Subscription renewal orders are excluded when WooCommerce Subscriptions identifies them.

## Install

1. In WordPress, go to **Plugins → Add New Plugin → Upload Plugin**.
2. Upload `nimbleorder-change-requests.zip` and select **Install Now**.
3. Activate the plugin.
4. Open **WooCommerce → Order Change Request Settings**.
5. Confirm the request window, eligible statuses, customer link locations, and uninstall data preference.

The default request window is seven days. Only paid Processing orders are enabled by default. No customer request is automatically approved.

## Review requests

1. Open **WooCommerce → Order Change Requests → Pending review**.
2. Select **Review** to compare the customer's current saved values with their proposed values.
3. Review the order status, shipping method, and any warning about metadata that may indicate a tracking, label, shipment, or carrier record.
4. Choose **Approve and update order**, **Reject**, or **Ask for clarification**.
5. If you approve, update or reprint the shipping label separately when needed.

Approval applies only the request's allowlisted shipping address fields and billing phone. If one of the proposed fields changed on the order after the request was submitted, approval is blocked and the request is moved to **Needs review**.

## Lock an order

Open the order in WooCommerce and select **Lock order change requests**, then save the order. Existing requests remain in the queue; the lock prevents customers from opening new requests for the order.

## Documentation

- [User guide](docs/USER-GUIDE.md)
- [Privacy and security](docs/PRIVACY-AND-SECURITY.md)
- [Marketplace listing draft](docs/MARKETPLACE-LISTING.md)
- [Validation report and release checklist](docs/VALIDATION-AND-RELEASE.md)
- [Changelog](CHANGELOG.md)

## Merchant customization

Tracking or fulfillment plugins often use their own metadata keys. To add key-name fragments to the review warning, use this filter in a site-specific plugin:

```php
add_filter(
	'ocrw_tracking_meta_key_patterns',
	function ( $patterns ) {
		$patterns[] = 'my_shipping_plugin_label';
		$patterns[] = 'my_carrier_tracking';
		return $patterns;
	}
);
```

The filter matches key names only. The queue never displays values from shipping metadata.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
