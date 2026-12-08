# CB Frozen Delivery

WooCommerce plugin for local delivery of frozen products by the shop's own driver.

- Delivery only to configured postcodes (full codes, 4-digit prefixes, ranges, `15*` prefixes).
- Bookable delivery days and time ranges, with capacity per day and per slot, blocked dates,
  an order cutoff (N days before, at a time) and a booking horizon in weeks.
- A cart with a frozen product gets only this delivery method (inside the area) or shop pickup;
  carrier rates are removed. Outside the area, frozen products are sold in the shop only.
- Flat shipping price including VAT, optional free delivery from a cart subtotal.
- Customer emails: "delivery scheduled" on the first Processing status and a reminder
  (Action Scheduler) N days before the delivery at a set time. Both can be resent from the order.
- Admin: WooCommerce → Entrega congelados (deliveries per day, settings).

Requirements: PHP 8.1+, WooCommerce 8.0+ (HPOS compatible), classic checkout only.

## Data

Order meta (exposed in the WooCommerce REST API `meta_data`):

| Key | Value |
|---|---|
| `_cb_frozen_delivery_date` | Delivery date, `Y-m-d` |
| `_cb_frozen_delivery_slot` | Time range, `HH:MM-HH:MM` |
| `_cb_frozen_delivery_presence_confirmed` | ISO 8601 time the customer confirmed someone will be present |
| `_cb_frozen_delivery_scheduled_email_sent` | ISO 8601 time the "scheduled" email was sent |
| `_cb_frozen_delivery_reminder_sent` | ISO 8601 time the reminder was sent |

Shipping line: `method_id` = `cb_frozen_delivery`.
Bookings table `{prefix}cb_frozen_delivery_bookings` (`order_id`, `delivery_date`, `slot`, `active`, `updated_at`);
cancelled, failed, refunded and trashed orders free their place. Settings: option `cb_frozen_delivery_settings`.

## Tests

```
composer global require phpunit/phpunit   # or use any PHPUnit 10+
phpunit
```
