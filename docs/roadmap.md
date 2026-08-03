# Near-Term Roadmap

This roadmap records agreed future work rather than describing implemented behavior. Scope may still change after each
milestone's required inventory and design review.

## 9.9.1 — Game Driver Core

Define the LAAC-owned driver interfaces, capability contracts, canonical DTOs, registry, Null/Fake drivers, and shared
contract tests for LAAC-dependent community packages. Add transport-neutral bulk, delta, and snapshot application
boundaries plus their manual commands. No concrete TFS SQL belongs in this milestone.

## 10.0 — Read-Only TFS Driver

Implement one TFS driver family with explicit profiles for the inventoried TFS 1.4.2, Nekiro 1.5/8.6, and TFS 1.6
schemas. Validate schema fingerprints, synchronize character bulk and online snapshots into LAAC read models, and keep
the game database account read-only. The generic delta path is available to drivers, while unmodified TFS profiles
remain bulk-only where their schemas provide no reliable change cursor.

## 10.1 — Runtime Game Accounts

Replace the temporary `tfs_account_id` boundary with generic account links and idempotent operation records. Provision
accounts and synchronize supported email/password changes synchronously, using local transactions in each database and
reconciliation for failures between commits. Plaintext credentials never enter a queue or durable operation payload.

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
