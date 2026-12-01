# 10.2.8.1 — Primary House Auctions & Runtime Settlement

## Boundary and prerequisites

This stage completes the purchase part of the original 10.2.8 scope after the read-only catalog release.
Player resale/Buy Now and guild-house lifecycle remain 10.2.9; billing, premium-loss repossession and permanent-ban
protection periods remain 10.2.10. Read mode needs neither bridge nor native operations. Native house handlers
support TFS 1.5 downgrade by Nekiro (8.60), TFS 1.4.2, and TFS 1.6. LAAC supplies the house reader and bridge for the
downgrade profile. Ownership contracts
must support character or guild ownership without assuming the
same meaning for `houses.owner` in every engine. No TFS 1.8 profile is included.

## Delivery sequence

1. Test and implement validated auction configuration, example JSON sqm/town pricing, exact integer amounts and
   immutable terms. Include duration, level/premium requirements, bid increments, optional bounded anti-sniping,
   character/account limits and shared/separate guild-house limits.
2. Persist auctions, offers, held-capacity reservations and financial intents separately from synchronized houses.
   Serialize competing bids per house and account. The first source-confirmed bid starts the auction.
3. Use durable bank operations for reserve/release and increased own bids; accept no bid before source confirmation.
   Preserve operation IDs and payloads across timeouts, crashes and replays. Outstanding refunds remain tracked.
4. Extend native operations with a primary purchase handler: map existence, live/source owner checks, final eligibility,
   escrow capture, persisted owner and receipt must be reconciled safely. A standalone capture followed by
   `House:setOwner()` is not an atomic purchase. Deliver operator-applied diffs, not private engine modifications.
5. Add allowlisted Lua handlers through the existing bridge and engine wrappers. Apply ownership in runtime without
   disconnecting players. Advertise capabilities only when the native API and required source schema are installed.
6. Add scheduled closing and recovery. Deadlines remain authoritative during outages. Uncertain outcomes never
   justify a fresh debit, invented refund or premature local success. Revalidate the actual source owner and bidder.
7. Add responsive bidding UI, account bids/refunds and permission-controlled admin auction/history/cancellation views.
   Preserve both original primary price and current acquisition price; imported unknown prices stay unknown.
8. Document complete installation and the native buy/sell/startup-auction/rent handoff. Validate mode changes with
   outstanding money; disabling new writes must not stop financial reconciliation.

## Required acceptance coverage

- Rules and pricing: global/town rates, malformed JSON/settings, integer overflow, frozen running-auction terms.
- Eligibility: verified/unbanned linked account, owned eligible character, premium/level, character deletion,
  character/account house limits and highest-bid capacity reservations.
- Money/concurrency: insufficient balance, competing bids, own-bid increase, outbid refund, duplicate delivery,
  same request ID with changed payload, response loss after commit, independent LAAC/TFS restarts.
- Settlement: both online/offline player states, source owner changed, stale map row, expired bid command,
  winner no longer eligible, unknown capture/ownership result and delayed acknowledgement.
- Operations: unavailable bridge, persisted recovery after mode/page disablement, no double native rent/auctions,
  audited cancellation/refunds, mobile layout and PL/BR labels.

Implementation is complete only when a source-confirmed purchase and recovery preserve both money and ownership;
the existing bank extension alone is not sufficient. Standard profile-specific item relocation remains the rule
for later resale; transferring all house contents to a buyer is not part of the design.
