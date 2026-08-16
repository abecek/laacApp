# Near-Term Roadmap

This roadmap records agreed future work rather than describing implemented behavior. Scope may still change after each
milestone's required inventory and design review.

## 10.2.3 — Character Highscores

Build paginated level and experience rankings on the public character eligibility boundary. Filters and ordering must
remain internally server-scoped, deterministic, indexed, and independent from the game database. The single-world UI
must not expose a redundant world selector or URL parameter.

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
