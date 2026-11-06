# Near-Term Roadmap

This roadmap separates the delivered baseline from upcoming work. Future scope can change after schema inventory
and design review. The application targets one game world; multi-world is outside the current roadmap.

## Delivered Baseline

### 10.2.3 — Character Highscores

The public character eligibility boundary also governs the paginated level ranking. It uses hidden experience and
stable character fields only as tie-breakers, supports driver-resolved vocation groups and 25/50/100-row pages, and
reads exclusively from the indexed application read model. The single-world UI exposes no redundant world selector
or URL parameter. Filtered and paginated variants remain noindex while the base localized route is canonical.

### 10.2.3.1 — TFS Character Profile Decoupling

Explicit package contracts define character schema semantics and public vocation presentation. The generic
bulk reader no longer depends on the Nekiro implementation, and each resolved Nekiro driver receives a fresh,
profile-scoped schema, vocation catalog, public-vocation policy, and reader graph. This prevents one profile's cached
XML or aliases from leaking into another resolved driver while preserving the current single-world runtime behavior.
Nekiro implementations live under `packages/laac/tfs-game-driver/src/Profiles/Nekiro`.

### 10.2.3.2 — Project Architecture Graph Report

The checked-in Graphify report records a point-in-time map of source and documentation relationships, with generated
Filament assets excluded. It is an analysis artifact, not a live specification; source code and maintained reference
documentation take precedence when the report diverges after later edits.

## Upcoming Work

### 10.2.4 — Online Character Snapshots

Inventory the verified Nekiro online source, add its capability and database projection, then publish an atomic public
online list through the same source-availability and character-level staff policy. A failed source read must retain the
previous snapshot and expose its age rather than publishing an empty list.

The core already has contracts, DTOs, orchestration, a command, and schedule configuration. The Nekiro online reader,
database projection, and public page remain to be implemented. Include dry-run support, bounded pagination, freshness
handling, and tests that distinguish a successful empty snapshot from a failed source read.

### 10.2.5 — Character Death History

Inventory the Nekiro death and killer schema, then synchronize a local death-history read model. Publish recent deaths
on character profiles and a paginated global list, with retention and character visibility rules. Public requests must
not query the game database.

### 10.2.6 — Guild Read Model and Public Catalog

Inventory guilds, ranks, leaders, and membership, then publish a local read-only guild catalog and detail pages.
Character profiles can display public guild membership. Guild creation and membership management require separate
write workflows and are outside this milestone.

### Proposed 10.2.7 — Ban Data Inventory and Read Model

Inspect account, character, and IP ban semantics before defining a neutral read model. Public publication and the
fields it exposes require a separate scope decision; a public ban list is not yet an agreed implementation contract.

## Future Infrastructure Research — Object Storage

Evaluate Amazon S3 alternatives for two independent deployment needs:

- durable media-file storage used by the LAAC media library;
- protected database-backup storage, which may require a different provider, bucket, credentials, retention policy,
  and access boundary than public media.

The comparison should cover S3-compatible Laravel integration, hosted and self-hosted options, pricing and egress,
durability, regions, encryption, versioning, lifecycle/retention rules, object locking or immutability for backups,
backup restore procedures, and the operational cost of running the service.

Research starting point:
[Amazon S3 alternatives](https://www.digitalocean.com/resources/articles/amazon-s3-alternatives).
