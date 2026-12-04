# Game Driver Development

A community game driver is a Composer package built specifically for LAAC. It may require the complete
`laac/account-maker` application and implements interfaces owned by LAAC core; it is not intended to be a standalone
generic library.

The [bundled TFS driver](../packages/laac/tfs-game-driver/composer.json) declares its Laravel service provider
through Composer package discovery. Its `dev-main` constraint tracks LAAC in the same source tree. A released external driver should
target a stable compatible LAAC release, for example:

```json
{
    "require": {
        "laac/account-maker": "^10.0"
    }
}
```

## Registration

Implement `GameDriverInterface`, return a descriptor containing the real lowercase Composer package name, and register
a fixed driver key in a package service provider:

```php
$registry->register('community-engine', fn (string $profile): GameDriverInterface =>
    app(CommunityEngineFactory::class)->create($profile));
```

Do not read a class name from `.env`, instantiate arbitrary classes, or replace an existing registry key. Laravel
package discovery may load the service provider; LAAC still owns selection through `GAME_DRIVER=community-engine`.

Driver keys and profiles are public operational identifiers, so keep them stable. Profiles distinguish known schema
families within a driver; they are not a substitute for schema validation.

For a TFS customization, prefer registering a profile through `TfsProfileRegistry` instead of forking or replacing
the `tfs` driver key. Custom professions using the existing XML/storage semantics require only the private vocation
catalog and optional aliases. Custom skills or schema mappings use profile contracts and may be distributed in a
small Composer extension. See [Highscores](highscores.md#custom-ots-extensions) for a complete composition example.

Drivers register public ranking metadata with `GameHighscoreRegistry`; catalog reads must not open source connections.
`GameCharacterData::skills` contains optional `GameCharacterSkillData` entries with a safe key, non-negative value,
and optional exact integer progress string. Null means unobserved; an empty list explicitly clears previous skills.
Emit only supported keys, keep reads batched, and never require account reconstruction to publish ordinary characters.

## Implementing Capabilities

Every capability in the descriptor must have its matching interface, and implemented capability interfaces must be
declared. The core contract validator rejects either mismatch.

For standalone shop parcels, declare `GameDriverCapability::StandaloneParcelDelivery` and implement
`StandaloneParcelProviderInterface`. The profile supplies a transport that checks consumer readiness, defines
parcel quantity and town limits, and exchanges an immutable delivery request for a verified receipt. Shop checkout
and settlement use that contract. Orders retain their original world, driver, profile and delivery backend.

Readers must:

- query only through the configured `game` connection;
- use a read-only game-database account for read capabilities;
- return LAAC canonical DTOs rather than engine models or arrays;
- enforce the requested batch limit;
- order data deterministically;
- treat cursors as opaque continuation state and keep them bounded;
- throw `GameDriverOperationException` with a safe category/message for expected operational failures;
- never expose SQL, credentials, hosts, source rows, or raw database exceptions in user-facing results.

A bulk cursor may use a stable keyset. Delta support requires a source field that changes for both inserts and updates,
plus deterministic tie-breaking. `MAX(id)` alone is not a delta mechanism because it misses updates and deletions.

Online synchronization is a complete snapshot. A failed snapshot must never replace the previously published one.

## Schema Inspection

Schema inspectors validate required tables, columns, types, indexes, and engine-specific invariants before enabling a
profile. Return a bounded semantic fingerprint derived from schema metadata, not a database dump. Validation output
must not include credentials, hostnames, SQL text, or user records.

Core never contains TFS table or column names. All engine-specific SQL and mapping stays in the driver package.

## Projection Ownership

Drivers read and map; LAAC core owns application read models, staging tables, publication, checkpoints, and public query
services. This prevents driver packages from coupling pages to engine schemas and lets one read model serve multiple
engines.

Account interfaces live under `App\Domain\GameAccount\Contracts`; their request and result types remain in
`App\Domain\GameAccount`.

A driver that declares `accounts.read.bulk` implements
`GameAccountBulkReaderInterface` and returns bounded pages of `GameAccountImportRecordData` through the read-only
`game` connection. Use a stable keyset over the engine's account key rather than an offset, because the sweep runs
against a live game database. Report the contact address exactly as the engine stores it and use `null` when it is
blank: normalization, duplicate detection, and every eligibility rule belong to core. The privilege flag is
neutral — the driver profile decides which engine column and threshold mean "administrative or technical", so core
never learns engine column names. Never select credential columns during enumeration.

The optional `GameAccountMigrationLookupInterface` supports one-time operator linking. Return at most two matches
from the read-only game connection so core can reject ambiguity. This contract never changes engine credentials.

Account write capabilities follow the same boundary through the core-owned account DTOs and interfaces. Implementations
must use only `game_runtime`, keep transactions local to the engine database, make updates replay-safe, and return safe
failure categories. Account-create implementations must reject pre-existing rows; core's trusted journal owns
registration resumption so a driver cannot accidentally claim a legacy account. Core also owns the LAAC transaction,
neutral link, operation journal, and reconciliation. Do not add writes under a read capability or retain submitted
plaintext after the method returns. See
[Game account integration](game-account-integration.md).

Drivers that support `GAME_ACCOUNTS_CHARACTERS_ACCOUNTS_BLOCK_UNVERIFIED_LOGIN=true` must declare
`accounts.login.block_pending_email_verification` and implement
`PendingGameLoginBlockInterface`. When
`GameAccountProvisioningRequest::credentialState` is `pending_email_verification`, the provisioner must ignore the
submitted password for the external credential and store a value that the engine can never derive from any login
password. Random-but-valid password hashes are not sufficient for this contract: the representation must be outside
the engine verifier's accepted output space. The normal password-update capability later replaces that value after
LAAC verifies the mailbox and current password. Drivers must test both the impossible provisional representation and
the successful transition to the native active hash.

## Contract Tests

Extend `Tests\Contracts\GameDriver\GameDriverContractTestCase` and return the package driver. The shared suite checks
descriptor/API compatibility, capability-interface agreement, bounded terminal batches, and schema-result safety.
Package-specific tests must additionally cover each supported schema fixture, mapping edge cases, pagination, deletion
semantics, and safe failure classification.

The [TFS account integration test](../tests/Feature/TfsGameDriverAccountIntegrationTest.php) runs the shared suite
against an isolated game database. Run the normal LAAC quality suite before publishing a driver.
