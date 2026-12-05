# Item Shop

The Item Shop lets players spend points from their LAAC account on game deliveries. Administrators grant and adjust
points with a reason in the Point ledger. Players can buy points when [Stripe Checkout](stripe-point-payments.md)
is enabled. My Account shows the balance and separate histories for shop orders and point purchases. The shop
is closed by default. The admin sidebar displays Item Shop above Support when the storefront is enabled.
System Settings controls the storefront, guest browsing, point currency name, depot town and
processing schedule. Guests can browse when Public catalog is enabled. Purchases require a verified LAAC account
and an active linked game account. Character-targeted offers also require an eligible recipient character.

## Catalog and purchases

In **Item Shop → Shop Products**, create an item, bundle, Premium Time, mount, outfit or addon offer. Set a SKU, point
price, sale state and optional description. Each item includes a quantity. A bundle also defines the game container
that holds its contents. An optional Action ID for each item is the operator's responsibility and uses the target
engine's native attribute behavior. Use PNG, WebP, GIF or JPEG. Item art typically fits 32 × 32 px and cosmetic art
64 × 64 px. The catalog preserves image proportions. Outfit, addon and mount offers can use a shared image or
separate female and male previews. When separate previews are used, the storefront shows both available variants.
The purchase dialog shows the selected character's variant and uses the shared image as a fallback.
Media Library images used by an offer, its items or cosmetic previews are protected from deletion, including images
used by paused and hidden offers. The library lists the products that use the image.

Use **Sort order** to arrange offers in the storefront and the admin product grid. Lower values appear first.
Leaving the field blank assigns the highest sort order plus 10, starting at 10 for an empty catalog.
Offers with the same value appear in order of creation.

Hidden products are omitted from the catalog. Paused products remain visible and cannot be purchased. A promotion
uses a separate price and a start-inclusive, end-exclusive UTC interval. The storefront displays an optional
promotion description while the promotion is in effect.

A buyer confirms an offer, quantity and, for character-targeted offers, a recipient in the purchase dialog.
The order retains the accepted contents, price and destination. TFS places items in stamped parcels in the selected
town depot. Bundles are packed into the configured container inside each parcel. Premium applies directly to the
linked game account and adds days to the later of the current expiry or the source server time. After the grant
commits, TFS refreshes premium and sends a message to every online character on that account. The confirmed expiry
updates the linked account's Premium status in My Account as soon as LAAC processes the delivery receipt.
Outfit and addon offers specify both **Female outfit LookType ID** and **Male outfit LookType ID**. An addon
also specifies the first addon, the second addon, or both. TFS uses the selected character's current sex at
delivery to choose the LookType, and grants an addon only if the character owns that base outfit. Mount offers
use one **Game mount ID**. TFS refuses already-owned unlocks and LAAC releases the reserved points.
Single-ID outfit and addon offers need both LookTypes before they can be sold. Pending orders retain the data
confirmed by the buyer.

## Catalog archives

Export a product or the catalog as a ZIP with a versioned `catalog.json` manifest and an `images/` directory.
The PHP runtime must have the ZIP extension enabled.
The import dialog previews which SKUs will be created or updated before the operator applies the changes. Archives
contain catalog data, sort order and images, including both cosmetic previews. Outfit and addon definitions store `female_look_type` and
`male_look_type`. An archived offer that has only one LookType imports as hidden until both are configured.
Balances, purchases and delivery history are separate records.

## Delivery and recovery

Under **System Settings → Item Shop → Delivery**, set **Default delivery town ID**
(`ITEM_SHOP_DELIVERY_DEFAULT_TOWN_ID`). It is required while the shop is enabled. With **Use the recipient’s home
town** enabled, LAAC reads the selected character's home town from TFS. Characters whose towns appear in the
comma-separated **Excluded town IDs** list receive their parcels at the default depot. The default town cannot be
excluded. The purchase dialog shows the depot after character selection.

**Minimum character level** defaults to 1 and applies to items and bundles. For a higher minimum, LAAC reads the
current level from TFS and confirms it at checkout. An unresolved town, a changed destination or an ineligible
recipient blocks checkout before points are reserved. The accepted town ID is used for processing and retries.
Re-enter any value previously configured under the old delivery town key under the new key.


**Delivery backend** is selected for each new purchase and recorded on the order. The
[standalone parcel GlobalEvent](../integrations/tfs/standalone-parcel/README.md) delivers single-item offers to
online and offline characters on TFS 1.5 downgrade by Nekiro (8.60) and TFS 0.4 rev. 3777 without a native patch. Its installation guide
lists the supported quantities, permissions, heartbeat check and recovery procedure.

### Game Bridge delivery (default)

For TFS 0.4 rev. 3777 follow the [stock profile installation](../integrations/tfs/stock-profiles.md). Install the matching SQL before starting the patched engine. For the 1.x profiles, install the native engine operations, then apply `011-item-shop-delivery.diff` and `012-outfit-look-types.diff`
in order for the active TFS profile.
Include `shop_delivery.lua` in the bridge deployment and set
`allow_shop_delivery = true` in `bridge-settings.lua`.
The bridge advertises each supported delivery capability after checking native support and transactional storage.
Mounts require a mount-capable engine and loaded mount definitions. Stock TFS 1.5 downgrade by Nekiro (8.60)
does not advertise mount delivery.

The `shop:process-orders` scheduler command queues pending orders and dispatches confirmation mail. The regular
GameBridge worker delivers commands and reads source receipts. Closing the storefront stops new purchases.
Pending orders and mail are processed while the storefront is closed. **System Status → Features → Item Shop**
shows the last completed processing pass and the age of the oldest outstanding order. With the shop enabled,
super admins can run **Test Item Shop connection** to check the TFS acknowledgement and advertised delivery types.

Checkout reserves points. The TFS delivery transaction writes the result together with the game change. A successful
source result captures points and queues the confirmation email. After delivery commits, TFS notifies the online
recipient about a parcel, outfit, addon or mount. Premium Time notifies every online character on the account.
Premium cosmetics are granted to the character even without an active premium subscription. The engine's outfit and
mount rules continue to require Premium Time to use cosmetics marked as premium in the game data.
A fresh Game Bridge heartbeat is required to place a new order. The storefront displays an outage notice under
the shop balance when it cannot read the enabled bridge's capabilities. Point pack checkout is independent of TFS.

An accepted order without a bridge command waits for the bridge to recover. When a command has already been
queued, an uncertain result keeps the original request and point reservation while LAAC reconciles it. A delivery
command expires 24 hours after creation. If TFS confirms expiry without applying the delivery, or rejects a
delivery because the depot is full, the order shows **Delivery requires attention** and retains the reservation.
An authorized administrator can retry from **Item Shop → Shop Orders**.

Other confirmed rejections release the reservation. When an addon is refused because the selected character lacks
the base outfit, the purchase history explains the requirement and confirms that the points are available again.
Email failures are retried separately from deliveries.

| Permission | Access |
| --- | --- |
| `shop.products.manage` | Edit offers and transfer catalog archives |
| `shop.orders.view` | Read orders and point history |
| `shop.orders.retry` | Queue another attempt after a confirmed retryable failure |
| `shop.points.adjust` | Apply an audited point adjustment |

## Payment gateway integrations

The point pack catalog, accepted price snapshot, purchase history and wallet settlement are shared by all gateways.
Each purchase keeps the gateway, environment, amount and currency used when the buyer accepted the offer.
Enabled providers that accept a pack's quoted currency and amount appear together on its card. Existing purchases continue
to use their original gateway and environment when new sales are switched off or country restrictions change.

To add a provider, implement `PointPaymentGateway` and tag the adapter with that contract in the service container.
The adapter opens or recovers checkout idempotently and verifies provider state before returning a
`PointPaymentSnapshot`. Return an approved hosted checkout URL from the provider. Keep provider credentials, webhook
verification and receipt processing in that provider's integration. Webhook handlers record verified events
under the provider and environment, then use a provider-specific receipt job to associate them with purchases.
Use `ProcessPointPaymentJob` with a local purchase ID for reconciliation. The shared job resolves the gateway
from the saved purchase. Schedule incomplete purchases according to the provider's recovery needs.
Reference IDs are scoped by provider and environment, so two providers can use the same external ID.
Expose optional gateway country restrictions through the gateway's `item-shop.payments.<gateway>.countries` setting.
An empty list allows all profile countries.
