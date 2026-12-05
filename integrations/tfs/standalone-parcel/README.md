# Standalone Item Shop parcel delivery

This GlobalEvent uses the ordinary postal service in **TFS 1.5 downgrade by Nekiro (8.60)** and **TFS 0.4 rev. 3777**. It works with the stock engine and datapack APIs. Run one authoritative TFS process per world. LAAC needs a linked game account, its normal character reads, the shop scheduler and a writable connection to the two plugin tables in the game database.

| Offer | Online recipient | Offline recipient |
| --- | --- | --- |
| Single item offer with 1–9 units of the same item, optional Action ID | One parcel in the selected town depot and an in-game message | One parcel in the selected town depot |
| Bundles, repeated offers, Premium Time, outfits, addons and mounts | Use the native Game Bridge where advertised | Use the native Game Bridge where advertised |

The pilot reserves one of the ten parcel slots for its address label and uses the same nine-unit limit for stackable and non-stackable offers. LAAC applies the usual town and character-level rules. Depot IDs must be in the range 1–99 for this profile.

## Install

1. Run `bin/artisan migrate` and `bin/artisan settings:sync-defaults` in LAAC. In the **game** database, run [install.sql](install.sql) as the schema owner. The SQL can be run again. Both tables must use InnoDB. The LAAC game runtime user needs `SELECT` on both tables and `INSERT` on `laac_parcel_deliveries`. The TFS user needs `SELECT` and `UPDATE` on the delivery table, and `INSERT` and `UPDATE` on the consumer table, alongside its normal game permissions.
2. Copy [laac_parcel.lua](laac_parcel.lua) to `data/globalevents/scripts/laac_parcel.lua` under TFS. Set `serverKey` to LAAC's game server key. Set `mailboxPosition` to an ordinary working mailbox on a tile inaccessible to players. The stock mailbox routes the parcel according to its label. The mailbox can be in a different town from the recipient. Keep both database and LAAC clocks synchronized.
3. Register the script once in `data/globalevents/globalevents.xml` and restart TFS.

   ```xml
   <globalevent name="LaacParcel" interval="2000" script="laac_parcel.lua" />
   ```

4. In **System Settings → Item Shop → Delivery → Delivery backend**, select **Standalone parcel GlobalEvent**. Configure the default depot and enable the shop. Under **System Status → Features → Item Shop**, run **Test Item Shop connection** to check the heartbeat. Checkout requires a heartbeat within 30 seconds. The usual `shop:process-orders` schedule submits and settles purchases even when the storefront is closed.
5. Test a low-value item with a linked character, check its depot in the configured town and match the order ID in **Shop Orders**. Switching the backend affects new purchases. Keep the previous consumer running until its outstanding orders finish.

### TFS 0.4 rev. 3777

Use the same install SQL and LAAC settings. For the GlobalEvent, copy [laac_parcel_04.lua](laac_parcel_04.lua)
to `data/globalevents/scripts/`, set its `serverKey` and `worldId`, and keep `allowClones=false`.
Register `<globalevent name="LaacParcel" interval="2000" event="script" value="laac_parcel_04.lua" />`.
This script uses the native mail function and requires no mailbox tile. Give the TFS consumer SELECT on
accounts, players and `player_depotitems` in addition to the queue grants. A confirmed delivery requires a
stamped parcel and matching claim label inside the correct town's serialized depot.

## Recovery

The LAAC order ID is also the primary key in `laac_parcel_deliveries`. Keep the source rows and include them in game backups. Lua claims a delivery before calling the mailbox. It verifies the current player ID and account ID, then adds a unique marker to the address label. It checks for that label in the saved, stamped parcel in the recipient's depot locker. For an online character it explicitly saves the player before checking. LAAC checks the receipt against the original order before settling points.

| Result | Operator action |
| --- | --- |
| Queued during downtime | Restore the consumer or scheduler. Processing continues under the original ID. |
| Refused before handoff | LAAC releases the reservation. Check the recipient, town or item configuration before a new purchase. |
| Interrupted after a claim | After 60 seconds the consumer checks the saved depot. A matching parcel confirms delivery. An inconclusive result goes to review and the points stay reserved. |
| Delivery under review | Open **Shop Orders**, record the order ID and result code, and inspect the same source row, claim and game evidence. A player may already have moved the parcel. An empty depot alone cannot establish that delivery failed. |

If independent evidence resolves an ambiguous delivery, the game database operator can mark the **same reviewed row** as `delivered` or `refused`, recording the reason in `result_code`. LAAC will settle it on the next pass. Preserve its identity, claim and payload. Resetting the row to `queued`, deleting it, or manually adjusting the point balance can duplicate delivery or settlement.

## Acceptance checks on a disposable world

Use a separate game database and a test shop balance. Buy a stack of three items with an Action ID. Repeat with the recipient offline, already online, and logging in while the purchase is queued. For each order check one stamped parcel in the selected depot, its contents and Action ID, one wallet capture, and the delivery notification for an online recipient. Run the processor again and verify the counts.

To exercise recovery, interrupt the test copy of the GlobalEvent immediately before the mailbox move for one order, and immediately after an offline mailbox move for another. Restart TFS and allow the 60-second claim grace period to elapse. The first order must retain its reservation for review. The second must settle from the saved parcel without creating a second one.
