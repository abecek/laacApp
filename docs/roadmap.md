# Near-Term Roadmap

This roadmap records agreed future work rather than describing implemented behavior. Scope may still change after each
milestone's required inventory and design review.

## 10.2.2 — Public Character UI

Build search, character pages, highscores, and online views only after the read model and atomic publication behavior
have been validated independently of public rendering. Public queries must combine source availability with account
eligibility so pending, conflicting, unlinked, and privileged identities are not exposed accidentally.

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
