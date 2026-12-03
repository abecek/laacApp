# Stripe point payments

LAAC sells one-time point packs through hosted Stripe Checkout. Checkout accepts card payments in the currency in the quoted pack price.
The point currency name displayed in LAAC is configured separately under **Item Shop → Catalog**.
A player needs a verified LAAC account to buy points. The existing Item Shop uses those points for game orders.

## Configure a sandbox

1. Open a [Stripe Sandbox](https://dashboard.stripe.com/sandboxes) and go to **API keys**. Copy **Secret key**
   (`sk_test_`) or a restricted sandbox key (`rk_test_`) into LAAC's **Sandbox Secret key** field.
   Hosted Stripe Checkout does not need the **Publishable key** (`pk_test_`).
2. On a public testing installation, add a webhook destination in Stripe Workbench at
   `https://portal.example.org/api/stripe/point-payments/sandbox`. Select events on your account and use snapshot
   events. Copy the signing secret beginning with `whsec_` from that destination. Use the CLI below when the
   installation is reachable only from your workstation.
3. In LAAC **System Settings → Item Shop**, enable the **Item Shop** catalog. Open **Payments → Stripe**. Fill in
   **Sandbox Secret key** and **Sandbox webhook signing secret**, choose **Sandbox**, and enable **Point purchases**.
   The settings editor encrypts saved keys using `SETTINGS_ENCRYPTION_KEY`. See [Application settings](settings.md) for key
   setup. Alternatively, provision credentials in the deployment environment with the keys listed below.
4. In **Item Shop → Point Packs**, add a name in the default language, a point count, a default currency and a
   default price. Mark it **Available for purchase**. Lower sort-order values are displayed first, with ties
   ordered by creation.
5. Sign in to LAAC with a verified player account. Choose the purchase button in **My Account** or **Item Shop**.
   The label uses the configured currency name, for example **Buy Ducats**. Select a pack and use test card
   `4242 4242 4242 4242` with a future expiry and a three-digit CVC. Check the currency purchase history as the
   player and **Item Shop → Point Payments** as an administrator. The chart separates
   Sandbox and Live transactions. See [Stripe test cards](https://docs.stripe.com/testing) for 3D Secure and failures.

### Allowed countries

Under **System Settings → Item Shop → Payments → Stripe**, choose one or more **Allowed countries** to accept
new Stripe payments only from accounts with those countries in their profile. An empty selection allows every
account country, including accounts without a country. The restriction applies in both Sandbox and Live.
Existing purchases remain visible and continue to be reconciled.

### Pack translations and regional prices

The pack form displays one translation tab per enabled public language. Additional names and descriptions are
optional. A missing translation falls back to the configured public fallback language and then the pack’s primary
text. Checkout includes the name and description displayed by LAAC when the purchase is started.

In **Regional prices**, choose one or more countries, a currency and a fixed price. Each country can appear once
per pack. LAAC uses the profile country to select a price and falls back to the default price when the country is
missing or has no match. The portal language and the Stripe purchase currency are independent.

Each price and currency are set by the administrator. LAAC passes the selected amount and currency to Stripe as a
fixed quote and disables Stripe Adaptive Pricing for these sessions. Choose currencies supported by your Stripe
account and test them in your Sandbox before publishing the pack.
See [Stripe supported currencies](https://docs.stripe.com/currencies).

### Webhook events

Subscribe both destinations to these event types:

- `checkout.session.completed`, `checkout.session.expired`
- `checkout.session.async_payment_succeeded`, `checkout.session.async_payment_failed`
- `payment_intent.succeeded`, `payment_intent.payment_failed`
- `charge.refunded`, `refund.created`, `refund.updated`, `refund.failed`
- `charge.dispute.created`, `charge.dispute.updated`, `charge.dispute.closed`,
  `charge.dispute.funds_withdrawn`, `charge.dispute.funds_reinstated`

### Forward webhooks to local development

`bin/up` prepares the official Stripe CLI image for Docker. From the LAAC checkout, run:

```bash
bin/stripe listen
```

At the hidden prompt, enter the Stripe Sandbox secret key from the same sandbox configured in LAAC. The command
forwards snapshot events to `https://laac.test/api/stripe/point-payments/sandbox` over the project’s Docker network
and trusts the local development CA. For non-interactive use, set `STRIPE_API_KEY` in the calling environment.

Copy the `whsec_` value printed by the listener to **Sandbox webhook signing secret** in LAAC. A Workbench
destination has its own signing secret. Keep the listener, LAAC scheduler and queue worker running. Use
`bin/stripe version` to check the pinned CLI version.

Sandbox payments normally appear in payment history and statistics while leaving the shop balance unchanged.
To test spending sandbox points, enable **Credit points in Sandbox** under
**System Settings → Item Shop → Payments → Stripe** on a dedicated test installation with a separate LAAC database
and a test game backend. The setting is off by default and applies to new Checkout sessions. Enabling it blocks
new Live Stripe payments. Once LAAC creates a Sandbox purchase configured to credit the wallet, the database blocks
new Live wallet purchases even if that purchase expires without a payment. Use a separate database for real balances.

## Enable Live and switch modes

Activate the live Stripe account and configure card payments in Stripe. In LAAC, open **System Settings → Item Shop →
Payments → Stripe** to enter the live credentials. Register the live webhook destination at
`https://portal.example.org/api/stripe/point-payments/live` with the same event types. Paste the Stripe **Secret key** (`sk_live_`
or `rk_live_`) into **Live Secret key** and the destination's `whsec_` value into **Live webhook signing secret**.
Verify the live packs and change **Stripe mode** to **Live**. If using a restricted
key, allow creation and retrieval of Checkout Sessions and reads of Payment Intents, Charges, Refunds and Disputes.
Adjust destination and permissions to match the Stripe account that owns the sessions.

Live and Sandbox use independent credentials and webhook routes. Changing the mode affects new purchases. Keep the
previous mode's webhook and credentials active to settle outstanding payments, refunds and disputes. Disabling
**Point purchases** closes checkout while leaving the history, webhook endpoints and recovery jobs available.

| Environment key | Purpose |
| --- | --- |
| `ITEM_SHOP_PAYMENTS_STRIPE_ENABLED` | Open Checkout when Item Shop is enabled and the chosen mode has credentials |
| `ITEM_SHOP_PAYMENTS_STRIPE_MODE` | `sandbox` or `live` for new payments |
| `ITEM_SHOP_PAYMENTS_STRIPE_SANDBOX_API_KEY` | Sandbox Stripe secret key |
| `ITEM_SHOP_PAYMENTS_STRIPE_SANDBOX_WEBHOOK_SECRET` | Sandbox Stripe webhook signing secret |
| `ITEM_SHOP_PAYMENTS_STRIPE_LIVE_API_KEY` | Live Stripe secret key |
| `ITEM_SHOP_PAYMENTS_STRIPE_LIVE_WEBHOOK_SECRET` | Live Stripe webhook signing secret |
| `ITEM_SHOP_PAYMENTS_STRIPE_RECONCILIATION_SCHEDULE` | Stripe-only cron for pending purchases and webhook receipts, every minute by default |
| `ITEM_SHOP_PAYMENTS_STRIPE_SANDBOX_WALLET` | Initial value for **Credit points in Sandbox** on a dedicated test database |

## Operations and refunds

In **System Status → Features → Item Shop → Stripe**, a super admin can run **Test Stripe connection** when
the Item Shop and Stripe are enabled. The test checks the selected mode's API key, read access to Checkout Sessions,
and the presence and format of the webhook signing secret. It creates no session, payment or wallet entry.
Verify webhook delivery separately with the sandbox listener or Stripe Workbench.

**Point Payments** shows the purchase ID, account, pack, payment gateway, mode, amount and state. Filter by
**Payment gateway** to see transactions from a specific provider. Each transaction has a timeline
with safe event identifiers, reconciliation results, and administrator actions. Operational failures are written to
`storage/logs/stripe.log`. Keep the purchase ID or Stripe request ID when investigating a failure. The chart counts gross
credited points in UTC and separates modes. Player and admin histories use the same local transaction ID.

A signed webhook persists a receipt before acknowledging it. The queue checks the Checkout Session in Stripe and
books the credit once in the point ledger. Use `php artisan shop:reconcile-stripe-payments` to queue due work,
or use **Reconcile with Stripe** on a specific payment. If the event destination was unavailable, resend Stripe events
from Workbench. The return page also checks an owned, pending Checkout Session directly with Stripe. It shows
**Awaiting payment confirmation** while the payment is still open and **Checkout not started** if a session has yet
to be created.

Stripe collects the full quoted price for each pack. [Monetary refunds](https://docs.stripe.com/refunds) are issued in
Stripe. The operator can refund part of the charge by entering a smaller amount there. LAAC puts the resulting
payment in review. **Apply partial refund to points** records a review note and applies the cumulative proportional
debit, rounded down to whole points. The existing points remain spendable while the refund awaits review. LAAC holds
new shop orders if the approved debit exceeds the available balance.

LAAC reverses the remaining pack points for a confirmed full refund or lost dispute. The lost-dispute path currently
uses the full pack even when Stripe disputed only part of the amount. An open dispute pauses new shop orders.
If the available balance cannot cover a full reversal, existing reservations remain intact and new orders are held.
After restoring sufficient available points, use **Reconcile with Stripe** to finish the full reversal.

If Stripe changes a lost dispute to won after LAAC has reversed the points, the payment enters review with a
shop hold. Use **Reconcile with Stripe** if the new outcome is not yet visible. In **Point Payments**, choose
**Restore points after won dispute** and enter a review note. LAAC verifies the original payment and the latest
dispute outcome with Stripe. It restores the points for the paid portion, keeps any confirmed monetary refund
deducted, and clears that payment's hold. The transaction timeline records the administrator and the note.

| Permission | Access |
| --- | --- |
| `shop.point_packs.manage` | Create and edit point packs |
| `shop.point_payments.view` | Read payments, event timelines and aggregate statistics |
| `shop.point_payments.reconcile` | Recheck Stripe, approve partial reversals and restore points after a confirmed dispute win with payments view access |
