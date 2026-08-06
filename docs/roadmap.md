# Near-Term Roadmap

This roadmap records agreed future work rather than describing implemented behavior. Scope may still change after each
milestone's required inventory and design review.

## 10.1 — Existing Game-Account Reconstruction

Import pre-existing engine accounts into a neutral pending-import table without creating active LAAC identities. A
bounded queue sends one-time reconstruction links in batches. The player chooses a new password through that link;
only then does LAAC create `users`, overwrite the linked engine password synchronously, and activate the neutral link.
The command supports explicit exclusions for technical and administrative account IDs, names, and emails. A protected
admin grid shows imported accounts that have not completed reconstruction.

## 10.2 — Character Read Models and TFS Mapping

Extend the official TFS driver with explicit character mappings for the inventoried schemas, starting with
`nekiro-1.5-8.6`. Publish characters, standard/custom skills, equipped items, and online snapshots into LAAC-owned read
models through staging tables. Bulk repairs drift; bounded delta runs use a reliable composite cursor where available.
Both modes log counts and execution time while keeping source queries light enough for the live game database.

## 10.2.1 — Public Character UI

Build search, character pages, highscores, and online views only after the read model and atomic publication behavior
have been validated independently of public rendering.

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
