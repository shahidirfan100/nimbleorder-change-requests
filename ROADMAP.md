# NimbleOrder roadmap

## WordPress.org priorities for 12 December 2026

GitHub readme stable tag **1.0.3**. [Directory snapshot](https://wordpress.org/plugins/nimbleorder-change-requests/) **1.0.3**, fewer than 10 active installations.

Concentrate on one paid-order problem. Show how the merchant checks a proposed delivery correction before deciding whether to change the order.

### Alternatives a user might consider

| Directory listing | Documented workflow | Active installs |
| --- | --- | --- |
| [Listing](https://wordpress.org/plugins/orderedit-order-editor-for-woocommerce/) | OrderEdit supports customer order edits, including address corrections. | Fewer than 10 |
| [Listing](https://wordpress.org/plugins/cancel-order-request-woocommerce/) | PiWeb handles cancellation and refund requests with merchant involvement. | 1,000+ |

These are published descriptions and rounded install bands observed on the review date. They do not measure search position or comparative performance.

### Next two decisions

1. **First release check** — Run paid, expired, locked and already-dispatched examples on HPOS and legacy storage. Show the tracking warning separately from any real carrier status.
2. **Next milestone** — Exercise simultaneous decisions and an intervening order edit. Require one final decision, no silent overwrite and no change to payment totals. Verify cleanup against a mock erasure request.

### Listing experiment

- **Proposed short description** — Let WooCommerce customers request a delivery address correction after payment. Review the change before applying it.
- **First screenshot** — Use a fictitious apartment number. Show the customer request, the merchant comparison and the resulting private order note.
- **FAQ to answer** — Does approving a correction update a shipping label already issued?

Record the first 20 WordPress.org results for “WooCommerce change address after payment” in the same locale each week for eight weeks. Record absence as outside the first 20. Keep the slug fixed. Compare four weeks before and after the description change, log release dates and track the public install band. Treat 10+ active installs as a planning target, not a prediction. If visibility improves without a band change, observe five first-time users attempting the pictured task before adding features.
