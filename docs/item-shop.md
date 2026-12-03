# Item Shop

The Item Shop lets players spend points from their LAAC account on game deliveries. Administrators grant and adjust
points with a reason in the Point ledger. The balance and purchase history are available in My Account. The shop
is closed by default. The admin sidebar displays Item Shop above Support when the storefront is enabled.
System Settings controls the storefront, guest browsing, point currency name, depot town and
processing schedule. Guests can browse when Public catalog is enabled. Purchases require a verified LAAC account
and an active linked game account. Character-targeted offers also require an eligible recipient character.

## Catalog and purchases

In **Item Shop → Products**, create an item, bundle, Premium Time, mount, outfit or addon offer. Set a SKU, point
price, sale state and optional description. Each item includes a quantity. A bundle also defines the game container
that holds its contents. An optional Action ID for each item is the operator's responsibility and uses the target
engine's native attribute behavior. Use PNG, WebP, GIF or JPEG. Item art typically fits 32 × 32 px and cosmetic art
64 × 64 px. The catalog preserves image proportions.

Use **Sort order** to arrange offers in the storefront and the admin product grid. Lower values appear first.
Leaving the field blank assigns the highest sort order plus 10, starting at 10 for an empty catalog.
Offers with the same value appear in order of creation.

Hidden products are omitted from the catalog. Paused products remain visible and cannot be purchased. A promotion
uses a separate price and a start-inclusive, end-exclusive UTC interval. The storefront displays an optional
promotion description while the promotion is in effect.

A buyer confirms an offer, quantity and, for character-targeted offers, a recipient in the purchase dialog.
The order retains the accepted contents, price and destination. TFS places items in stamped parcels in the configured
town depot. Bundles are packed into the configured container inside each parcel. Premium applies directly to the
linked game account and adds days to the later of the current expiry or the source server time. After the grant
commits, TFS refreshes premium and sends a message to every online character on that account. The confirmed expiry
updates the linked account's Premium status in My Account as soon as LAAC processes the delivery receipt.
Mounts, outfits and addons apply to the selected character, and already-owned unlocks are refused. An addon
requires the base outfit.

## Catalog archives

Export a product or the catalog as a ZIP with a versioned `catalog.json` manifest and an `images/` directory.
The PHP runtime must have the ZIP extension enabled.
The import dialog previews which SKUs will be created or updated before the operator applies the changes. Archives
contain catalog data, sort order and images. Balances, purchases and delivery history are separate records.

## Delivery and recovery

Install the native engine operations and `011-item-shop-delivery.diff` for the active TFS profile. Include
`shop_delivery.lua` in the bridge deployment and set `allow_shop_delivery = true` in `bridge-settings.lua`.
The bridge advertises each supported delivery capability after checking native support and transactional storage.
Mounts require a mount-capable engine and loaded mount definitions. Stock TFS 1.5 downgrade by Nekiro (8.60)
does not advertise mount delivery.

The `shop:process-orders` scheduler command queues pending orders and dispatches confirmation mail. The regular
GameBridge worker delivers commands and reads source receipts. Closing the storefront stops new purchases.
Pending orders and mail are processed while the storefront is closed. **System Status → Features → Item Shop**
shows the last completed processing pass and the age of the oldest outstanding order. With the shop enabled,
super admins can run **Test Item Shop connection** to check the TFS acknowledgement and advertised delivery types.

Checkout reserves points. The TFS delivery transaction writes the result together with the game change. A successful
source result captures points and queues the confirmation email. The parcel delivery sends an in-game message to
an online recipient. On definitive failure, the reservation is released. An uncertain bridge result keeps the
original request and reservation while LAAC reconciles it. A confirmed retryable error lets an authorized
administrator retry the same delivery. Email failures are retried separately from deliveries.

| Permission | Access |
| --- | --- |
| `shop.products.manage` | Edit offers and transfer catalog archives |
| `shop.orders.view` | Read orders and point history |
| `shop.orders.retry` | Queue another attempt after a confirmed retryable failure |
| `shop.points.adjust` | Apply an audited point adjustment |
