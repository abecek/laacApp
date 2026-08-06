# LAAC TFS Game Driver

This package is the official TFS integration for LAAC. It intentionally depends on the complete LAAC application and
implements contracts owned by LAAC core; it is not a standalone database abstraction library.

The package registers the stable `tfs` driver key and keeps all TFS-specific account table names, compatible password
hashing, schema requirements, and SQL outside core. LAAC core owns request orchestration, neutral links, operation
journals, configuration policy, and reconciliation.

Supported account profiles are:

- `tfs-0.4`;
- `tfs-1.4.2`;
- `nekiro-1.5-8.6`;
- `tfs-1.6`.

Profiles are explicit because similar TFS schemas can assign different meaning and defaults to the same columns. The
driver refuses an unknown or `auto` profile instead of guessing before a write.

Account lookup and schema inspection use the read-only `game` connection. Provisioning and credential changes use the
separately authenticated `game_runtime` connection and local engine-database transactions. Callers must not invoke
these classes directly from HTTP/UI code; resolve capabilities through LAAC's application workflows.

See [Game account integration](../../../docs/game-account-integration.md) and
[Game driver development](../../../docs/game-driver-development.md).
