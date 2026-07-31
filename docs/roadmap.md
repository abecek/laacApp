# Near-Term Roadmap

This roadmap records agreed future work rather than describing implemented behavior. Scope may still change after each
milestone's required inventory and design review.

## 9.8.1 — Public-User Two-Factor Authentication

Admin authenticator-app MFA is implemented independently through Filament. Public-user MFA remains a separate
application flow because public authentication does not use Filament and will eventually coexist with game-engine
capabilities that must not be treated as LAAC TOTP state.

Planned delivery:

- define an independent public feature switch and required/optional rollout policy;
- reuse only provider-neutral TOTP, storage, and lifecycle rules proven by the admin implementation;
- add public enrollment, challenge, recovery codes, reset policy, and localized UI;
- keep portal TOTP independent from any game-engine `accounts.secret` capability;
- preserve public/admin guard isolation when either identity enters or leaves an MFA challenge.

The public reset and support policy requires an explicit design decision before implementation.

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
