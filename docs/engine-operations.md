# Durable engine operations and bank escrow

## What are engine operations, and why do we need them?

Engine operations let a trusted Lua script ask the running game server to perform a specific action and keep a
permanent record of its outcome. The important promise is not simply "change something in the database". It is:
**sending the same request again must not charge the player or return the same money a second time.**

LAAC is the web application outside the game server. TFS is the engine running the game. They can lose their
connection or restart independently. If LAAC does not receive a response, it cannot assume that nothing happened
inside TFS. That uncertainty matters especially when an action moves money.

### The bridge delivers; the engine operation executes

These mechanisms have different jobs:

- The **game bridge** carries requests from LAAC to TFS and brings back their results. Think of it as a mailbox
  checked by a Lua GlobalEvent. Its job is communication and delivery.
- **Engine operations** are a native extension inside TFS. A Lua script calls the extension to execute an allowed
  operation and obtain a stored result. Its job is controlled execution and protection against duplicate effects.

Engine operations are **not another queue or GlobalEvent**. They extend the engine's Lua API. A bridge handler can
use that API, but another trusted TFS script can use it directly without LAAC or the bridge. Callers cannot send
arbitrary SQL or executable code: the engine only recognizes explicitly implemented operation handlers.

### Example: bidding on a house

Suppose a character has **1,000 gold** in the bank and places a **200 gold** bid. The auction flow is:

1. LAAC checks whether the player is allowed to bid on this house.
2. The bridge delivers the request to the running TFS server.
3. A Lua handler asks the engine to reserve 200 gold, using a unique request ID.
4. The engine reduces the available balance to 800 gold and records both the reservation and its result.
5. LAAC receives confirmation and treats the bid as accepted, rather than announcing success before TFS confirms it.

The reserved 200 gold is held aside: the player cannot spend it, but it has not yet been finally spent on the house.
If another player outbids them, a release operation returns that reservation to the bank. If they win, a capture
operation marks the reservation as spent. Capture does **not** debit another 200 gold from the remaining balance.

This holding mechanism is often called **escrow**. It is useful whenever funds need to be secured now but the final
outcome will be decided later. House eligibility, auction rules and ownership transfer remain separate business rules;
reserving funds alone does not award a house.

### What if the response is lost?

Imagine TFS reserved the money successfully, but its reply never reached LAAC. LAAC retries the request with the
**same ID and the same parameters**. The engine finds the stored result and effectively answers:

> I already completed this request. Here is the recorded result; I will not take the money again.

The record is stored in the game database, so restarting TFS does not erase it. Reusing that ID with a different
amount is refused as a conflict, not treated as a new bid. A genuinely new operation needs a new request ID.

The extension also addresses a TFS-specific problem: a logged-in character's bank balance exists in engine memory
as well as in the database. Updating only the database could be undone by a later character save. The extension
therefore saves the bank change, reservation and result together in the normal character-save transaction.
An unconfirmed refund stays unavailable to spend until its saved result is confirmed.

An uncertain response is not a reason to invent a second debit or a compensating refund. The caller checks the
recorded outcome and retries the original request. The technical sections below explain the possible states and
recovery behavior.

### When is the patch required for Houses?

The Houses module distinguishes `read` and `read_write` modes:

- **`read`:** LAAC reads house data from TFS. This mode does not require the engine-operations patch, its SQL
  tables or a bridge consumer for house purchases. TFS remains responsible for housing gameplay operations.
- **`read_write`:** LAAC-managed auctions require the engine-operations patch and its SQL tables for durable bank
  reservations and settlement. Compatible house bridge handlers and safe ownership settlement are also required;
  installing the bank patch alone is not sufficient to enable purchases.

Disabling public house pages does not remove the need to reconcile pending operations or settle held funds.

### What is available now?

The optional [native extension](../integrations/tfs/patches/engine-operations/README.md) currently supplies bank
reserve, release and capture handlers through a common operation/result API. The
[house extension](../integrations/tfs/patches/house-auctions/README.md) uses this API for primary auctions and
player sales, including Buy Now. Native TFS rent remains authoritative.

The API name is deliberately broader than banking. Future handlers can reuse request identity and recorded results,
but each new action needs its own validation, persistence and failure handling. The extension does not automatically
make item delivery, house ownership or several different systems one atomic transaction. It is not a public network
endpoint and does not replace permissions or business rules.

### Future example: delivering shop orders to the game

Suppose a player buys an item bundle while their character is offline. The shop needs to deliver the items once,
even if TFS restarts or the delivery confirmation is lost. This is a possible future use of engine operations,
not an implemented shop or item-delivery feature, and it need not be tied to LAAC.

The intended flow would be:

1. The shop verifies payment and records a delivery containing the order identity, exact recipient and item bundle.
2. A trusted integration delivers that request to TFS, retaining the same request ID when retrying it.
3. A native handler checks the character/account identity, supported item definitions and delivery destination.
4. It places the bundle in an inbox or another profile-supported delivery container and persists the delivery result
   together with the items.
5. The shop marks the order delivered only after TFS confirms the saved result.

If TFS delivered the items but its answer never reached the shop, repeating the request must return the recorded
confirmation rather than create a second bundle. This must work for online and offline characters and after restart.

**The order's business identity matters as well as the request ID.** Several notifications about the same payment
must not create separate deliveries just because each notification has a different ID. The delivery record should
uniquely identify the order, or an order line when partial delivery is supported. The recipient and bundle must be
fixed for that delivery; retrying with different contents or a different recipient is a conflict, not another shipment.

Failures such as a deleted/reassigned character, unknown item ID or unavailable delivery container must not produce
a false success. An uncertain result must be reconciled before shipping replacements; lack of an answer does not
prove that the first bundle was never delivered.

This requires a **new C++ handler and appropriate persistence support**, not only a Lua wrapper around `addItem()`.
The way inbox/depot items are saved must be checked for each engine so that items and their delivery receipt really
share a safe commit boundary. The existing bank handlers do not provide that guarantee for arbitrary items.
Lua or an external application supplies the request and business authorization; the native handler implements safe
execution. The common operation/result API can remain the entry point. Payment verification and the shop itself
remain outside this extension.

## Scope and trust boundary

- Engine variants: TFS 1.4.2, TFS 1.5 downgrade by Nekiro (8.60), and TFS 1.6.
- No TFS 1.8 patch or LAAC driver profile is provided.
- One TFS process owns a game database; clones are rejected. Call only on the game dispatcher thread.
- The extension does not replace the bridge or portal authorization. A trusted caller must enforce ownership,
  bans, feature flags, limits and the business purpose of the reservation before invoking it.
- There is no SQL/callback/file-name execution argument and no generic "credit arbitrary gold" handler.
- Existing unrelated bank scripts are not converted to durable operations. Independent SQL bank writes, stale
  offline Player objects, concurrent engine instances and partial database restores are outside this contract.

## Lua API

All arguments and payload values are strings. IDs use `A-Z`, `a-z`, `0-9`, `_`, `-`, with 1–64 characters.
Request IDs are globally unique and never reused, including after an auction or reservation ends. Character/account
IDs are canonical positive decimal uint32 strings; amounts are positive decimal strings up to `9223372036854775807`.
Leading zeroes, signs, whitespace, exponents, fractions, numeric Lua values, unknown fields and nested tables fail
validation. Request identity includes the operation name and the complete canonical payload, not only the ID.
The base bank adapter accepts at most 16 fields. The house extension raises this bounded transport ceiling to 32
fields; it does not change handler schemas. House operations require exactly 17 fields, so adding an unknown field
still fails. Each key/value is limited to 128 bytes and must be a nonempty string without embedded NUL bytes.

```lua
assert(type(Game.executeOperation) == 'function', 'Durable engine operations are not installed')
assert(type(Game.getOperationResult) == 'function', 'Durable result lookup is not installed')

local result = Game.executeOperation('example_reserve_001', 'bank.reserve.v1', {
    playerId = '123',
    accountId = '45',
    reservationId = 'example_escrow_001',
    amount = '50000'
})

local receipt = Game.getOperationResult('example_reserve_001')
```

Operations target a GUID, not a runtime creature ID. The account ID is a required guard against reassignment.
The engine uses the actual online Player when present; otherwise it loads a temporary offline Player and saves
through the same native transaction path. `allowClones=true` and characters with native `save=0` are refused.

| Handler | Required payload fields | Effect |
| --- | --- | --- |
| `bank.reserve.v1` | `playerId`, `accountId`, `reservationId`, `amount` | Removes available funds and creates held escrow. |
| `bank.release.v1` | `playerId`, `accountId`, `reservationId` | Returns that held escrow to its original character. |
| `bank.capture.v1` | `playerId`, `accountId`, `reservationId` | Marks held escrow spent, without a second debit. |

Release/capture accept no caller-supplied amount. They resolve it from the original reservation and verify its
character/account owner. A different request cannot reuse an existing reservation ID, release it twice, or capture
it after release. The separate house extension implements explicit `house.reserve.v1` increases for its own
reservation/auction identity; generic `bank.reserve.v1` never silently increases an existing reservation.
Seller payments and guild-bank funding are not implemented by this extension. The house extension uses
a separate reservation type for private resale listing fees. Its reserve and capture operations verify the
source house identity. Its release and refund operations verify the original payer and fee reservation.
See [private house listing fees](houses.md#private-house-listing-fee).

The return value is `{ state = '...', code = '...', data = { ... } }`. Applied bank receipts include string
`amount`, `balance` and `reservationId` fields. `balance` is the historical balance immediately after preparation,
not a live balance query. Replaying an old receipt never sets the player's balance back to that historical value.

| State | Meaning and caller behavior |
| --- | --- |
| `applied` | A durable receipt confirms the transaction. Do not debit or credit again. |
| `rejected` | A durable business rejection; retrying the same ID returns that rejection even if circumstances improve. |
| `pending` | Save/commit is unconfirmed. Retry the identical request; never invent a compensating refund. |
| `error` | Invalid/unsupported/conflicting request or prerequisite/read failure; this response is not a new receipt. |
| `unknown` | Result lookup could not establish the state. It is not a rejection or evidence that no debit happened. |
| `missing` | Lookup observed no receipt or online pending instance. Replay the original request to resolve it. |

`missing` is not proof that an earlier operation was rejected: it can be observed after a restart before the
original request is delivered again. Errors such as `database_unavailable` must not cause callers to discard an
earlier uncertain result. A new ID is appropriate only for a genuinely new business attempt, not a transport retry.

Important codes include `insufficient_funds`, `reservation_exists`, `reservation_missing`, `reservation_closed`,
`reservation_owner_mismatch`, `balance_overflow`, `request_conflict`, `player_operation_pending`,
`account_mismatch`, `player_save_disabled`, `clones_unsupported` and `save_unconfirmed`.
`storage_unavailable_or_nontransactional` refuses execution when the engine cannot confirm that native players,
receipts and escrow are all backed by InnoDB; no projected balance is changed by that refusal.

## Why player saving participates

Native `setBankBalance()` changes memory. A later player save writes that memory to `players.balance`; an unrelated
SQL-only debit would be overwritten. Instead of trying to repair those two writes afterwards, this extension:

1. Validates and prepares a change against the actual current Player balance.
2. Attaches one pending operation to that Player instance and projects its balance in memory.
3. Persists the reservation, immutable receipt and normal player data in **one native save transaction**.
4. Clears the pending evidence only after a confirmed commit.

Every subsequent save of that same instance also includes the pending operation until commit is confirmed. Normal
gameplay changes made after an unconfirmed save remain in the current balance; receipt replay does not overwrite
them. A different durable operation for that character is refused while its predecessor remains pending.
An unconfirmed bank operation also reserves its escrow ID against competing operations from other characters
(`reservation_operation_pending`), even if the original SQL transaction has not committed yet.

An unconfirmed release is withheld from the native bank getter, so the player cannot spend that projected refund
before it is durable. Ordinary bank setters preserve this withheld portion while changing the available balance.
The setter returns failure on uint64 overflow (the Lua setter propagates that boolean). No disconnect or blanket
gameplay freeze is introduced. Custom C++ bank integrations must use these accessors, not write the raw field.
Result lookup or identical replay can also confirm an earlier uncertain COMMIT and release withheld credit;
it verifies the complete session intent/result and never restores a historical balance.

If a transaction rolls back, the online projected balance and pending operation stay together for a later save.
If COMMIT succeeded but its acknowledgement was lost, a later save recognizes the existing receipt and does not
apply escrow a second time. A crash loses both unsaved memory and its pending intent; committed balance/escrow/
receipt survive together. The durable caller then retries the same request against the reloaded source state.
An offline temporary Player can be discarded after an unconfirmed save: the same replay rule applies.

The design therefore uses the existing player-save transaction as the atomic boundary instead of a separate bank
revision column. It does not pretend that independent SQL bank writers or stale native Player snapshots are safe.
Do not bypass this boundary with an asynchronous player-save customization without porting and retesting it.

## Database disconnects and transaction safeguards

The patch disables query retries while a transaction is active. Legacy variants also disable the MySQL client's
automatic reconnect during that transaction. A dropped connection must not resume the remaining statements in
autocommit mode. Nested transactions are rejected; a failed `begin()` does not leave an RAII object owning another
transaction's lock. An unsuccessful COMMIT gets a best-effort non-retrying rollback, not a false success.

Preparation/result reads and the complete player save, including its initial `save` flag read, run under these
guards. Existing non-transactional database calls elsewhere in the engine retain their prior retry behavior.
Queries are synchronous: no active SQL call is preempted by an application time budget. This is a low-frequency
financial API, not a per-tick banking service. Full character saves may be expensive for item-heavy characters;
measure on the actual server before enabling high-volume consumers.

## Persistence and recovery

`engine_operations` stores immutable requests/results. `engine_bank_reservations` stores escrow ownership, amount,
state, type and the last changing operation. Generic bank operations own type `bank` and house auctions own
`house_auction`. Each handler checks its own type when changing an existing reservation. A character's total held
funds includes every type with state `held`. Data uses deterministic length-prefixed string fields, not JSON; native
encoding avoids Lua number rounding and field-order differences. Do not edit its contents manually.

The tables deliberately have no cascading player FK. Never prune receipts or reuse reservation IDs: doing so would
remove replay protection. LAAC's character deletion flow checks house ownership, active listings and unresolved
house reservations. Each feature that introduces another reservation type owns its deletion policy.

Back up and restore native players, reservations and receipts together. Restoring only LAAC, only the player table,
or only the journal can invalidate business assumptions; stop consumers and reconcile before resuming. Reserve,
release and capture are individually atomic. The resale handler explicitly includes the two balances, ownership,
transferred items and receipt in its source transaction. Any other business handler must define which records
participate in its own operation.

## Extension points and source entry points

The following files are embedded in the [distributed diffs](../integrations/tfs/patches/README.md) and created under
the engine's `src/` directory by `git apply`; they are not standalone LAAC repository sources:

- `src/engineoperations.h`: request/result and session intent types.
- `src/operationlua.inc`: bounded, string-only Lua C-API adapter.
- `src/operationruntime.inc`: dispatcher, handler registry, receipt replay, online/offline selection and persistence.
- `src/operationpolicy.h`: canonical identity, validation and bank math.
- Shipped patches hook `EngineOperations::persist()` and `committed()` into `IOLoginData::savePlayer()` and harden
  `Database`/`DBTransaction` for the relevant version.

New player-scoped operations register validation, preparation and persistence handlers without adding a new Lua
binding. Preparation must only stage reversible session state; all durable effects belong to the save transaction.
Do not add world mutations or callbacks to transactional persistence. Generic request/result dispatch does not imply
that arbitrary operations can safely be made transactional. Guild-bank or world-scoped handlers may need a different
native persistence boundary while preserving the same public request/result shape.

The bridge for TFS 1.5 downgrade by Nekiro (8.60) defines optional wrappers in `engine.lua`. Business bridge
handlers do not call the new API yet. No bootstrap change, new GlobalEvent or heartbeat advertisement is needed
to install the native prerequisite alone.

## Live acceptance checklist

Use a disposable funded character/account and unique request/reservation IDs, not a public talkaction.

1. Reserve funds online; inspect available balance, escrow and receipt. Replay exactly; no second debit.
2. Release; verify one refund. Replay release; then try capture with a different ID: `reservation_closed`.
3. Reserve another amount and capture it; verify no additional debit and no later release.
4. Repeat offline; log in and check the persisted balance. Log out, save and restart after online operations.
5. Reuse a request ID with different parameters and an escrow ID with a new request; verify rejection/conflict.
6. Check insufficient funds, wrong account, save-disabled character, malformed strings and amount limits.
7. On an isolated server, inject failure before receipt insertion, after balance UPDATE and at COMMIT. Retry the
   identical request and verify one financial effect. Test both committed and rolled-back unknown-COMMIT outcomes.
8. Confirm an ordinary later player save finishes pending work without resetting subsequent legitimate bank changes.
9. Test the actual compiled binary with the existing bridge/guild scripts and native banking/market scripts.

The distributed sanitized boundary tests and MariaDB playback cover deterministic recovery paths, but do not replace
full version-specific compilation or actual connection-loss/client tests. Do not describe this as production-accepted
until those operator checks pass.
