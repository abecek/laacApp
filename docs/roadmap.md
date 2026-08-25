# Near-Term Roadmap

This roadmap records agreed future work rather than describing implemented behavior. Scope may still change after each
milestone's required inventory and design review.

## 10.2.3 — Character Highscores

Implemented a paginated level ranking on the public character eligibility boundary. It uses hidden experience and
stable character fields only as tie-breakers, supports driver-resolved vocation groups and 25/50/100-row pages, and
reads exclusively from the indexed application read model. The single-world UI exposes no redundant world selector
or URL parameter. Filtered and paginated variants remain noindex while the base localized route is canonical.

## 10.2.3.1 — TFS Character Profile Decoupling

Implemented explicit package contracts for character schema semantics and public vocation presentation. The generic
bulk reader no longer depends on the Nekiro implementation, and each resolved Nekiro driver receives a fresh,
profile-scoped schema, vocation catalog, public-vocation policy, and reader graph. This prevents one profile's cached
XML or aliases from leaking into another resolved driver while preserving the current single-world runtime behavior.

## 10.2.4 — Online Character Snapshots

Inventory the verified Nekiro online source, add its capability and database projection, then publish an atomic public
online list through the same source-availability and character-level staff policy. A failed source read must retain the
previous snapshot and expose its age rather than publishing an empty list.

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
