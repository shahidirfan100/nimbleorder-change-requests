# User guide

## What the plugin does

Shahid Irfan Order Change Requests for WooCommerce lets a customer send a proposed correction to a paid order's shipping address or phone. A store manager checks the request and decides what to do. The order stays as it is until approval.

The customer cannot change products, quantities, prices, coupons, totals, payment information, refunds, or fulfillment status. The plugin does not contact a shipping carrier or change a label or tracking record.

## Install and configure

1. Upload and activate the plugin ZIP from **Plugins → Add New Plugin → Upload Plugin**.
2. Open **WooCommerce → Order Change Request Settings**.
3. Choose how many days after order placement a customer can send a request. The value must be between 1 and 30 days. The default is 7 days.
4. Select the order statuses customers may request a change from. By default, only **Processing** is selected. Orders still need to be paid.
5. Choose whether links appear in customer order emails and My Account order pages.
6. Decide whether plugin data should be removed when the plugin is deleted. This is off by default so merchants can keep request history through a reinstall.
7. Save changes.

Completed, Cancelled, Refunded, and Failed orders are always closed, even if a status is enabled elsewhere. A per-order lock also prevents new requests.

## Customer experience

Eligible customer emails and My Account order views show a **Request delivery correction** link. Guest links are signed and expire at the end of the configured request window. The customer can propose:

- Shipping name, company, address, city, state or province, postcode, and country.
- Billing phone number.
- An optional message to the store.

Country and state values are checked against WooCommerce's configured shipping countries and state lists. Postcodes are checked using WooCommerce's country-aware validator. The form confirms that the customer is sending a request, not directly editing the order.

Only one unanswered request can be open for an order. While a request is open, the customer sees a message asking them to reply to the store if they need to add context.

## Review and decide

1. Open **WooCommerce → Order Change Requests → Pending review**.
2. Select **Review** beside a request.
3. Compare each current value with the customer's proposal.
4. Review the order status and shipping method.
5. Read the warning if matching label, shipment, carrier, dispatch, fulfillment, or tracking metadata is present.
6. Approve, reject, or ask the customer for clarification.

Approving changes the requested fields through WooCommerce's order CRUD API and adds a private order note. If a requested field has changed on the order since submission, approval is blocked and the request moves to **Needs review**. Review the latest order details before asking the customer to submit again.

Ask for clarification requires a message. The plugin emails the customer and keeps the request open until the merchant follows up. The customer can reply to the store email; the plugin does not collect a second message through a public form.

## Update shipping labels

The tracking evidence warning looks for non-empty order metadata keys that contain common terms such as `tracking`, `label`, `shipment`, `waybill`, `carrier`, `dispatch`, or `fulfil`. It shows matching key names only, never their values. This is a warning signal, not proof that a carrier label exists.

After approval, open the shipping or label tool used by the store and update or reprint the label when required. The plugin never claims to update an external shipping record.

To detect custom metadata keys, add their distinguishing key fragments using the `ocrw_tracking_meta_key_patterns` filter. See the example in the project [README](../README.md#merchant-customization).

## Lock an order

Open the WooCommerce order editor, select **Lock order change requests**, and save the order. Customers cannot start a new request while the lock is on. Existing requests remain visible for merchant review.

## Emails and audit history

- On submission, the customer receives a receipt and the site administrator receives a link to the review queue.
- On approval, rejection, or clarification, the customer receives a decision email.
- Submission and decisions are recorded in a private request record and a private WooCommerce order note.
- The approval message tells the customer that the merchant must update any shipping label separately.

The plugin uses WooCommerce mail delivery and the site administrator address. It does not make external API calls or use analytics.

## Privacy and data retention

Request records contain the old and proposed delivery values, phone, customer message, email, request state, decision messages, and audit notes. The signed link uses the WooCommerce order key plus an HMAC that expires with the request window. A short-lived transient rate limit uses a one-way hash of the connection address; the raw address is not saved by the plugin.

WordPress **Tools → Export Personal Data** and **Tools → Erase Personal Data** include request records and plugin-created private order notes. WooCommerce remains responsible for the main order's customer details under its own privacy tools.

When **Delete saved requests, request notes, and request locks when the plugin is deleted** is enabled, deleting the plugin removes its request records, order notes created by those records, lock metadata through WooCommerce order CRUD, and settings. When it is disabled, records stay in the database for a later reinstall.

## Troubleshooting

**The customer has no request link.** Check that the order is paid, its status is enabled, it is within the configured request window, it is not locked, and there is no unanswered request. Completed, cancelled, refunded, failed, and supported subscription renewal orders are closed.

**The request page says the link is unavailable.** The link may have expired, the order may no longer be eligible, or the store may have changed the request-window settings. The customer should open the latest order email or contact the store.

**The proposed postcode or state is rejected.** Confirm the selected country and the value format WooCommerce expects for that country. The plugin validates against WooCommerce locale data and does not accept arbitrary state codes for countries with a defined state list.

**The merchant cannot approve the request.** The order may have become ineligible, may be locked, or a proposed field may have changed since the request was submitted. The detail page explains that no update was applied.

**No email arrived.** WordPress mail delivery depends on the store's configured mail transport. Check WooCommerce email settings, site mail logs, and the customer's spam folder.
