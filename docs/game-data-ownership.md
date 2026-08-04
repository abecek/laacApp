# Game Data Ownership

Every integration field needs one authoritative writer. This matrix is the baseline for driver design; a concrete
engine profile may omit unsupported fields, but it must not silently reverse ownership.

| Data or operation | Authority | Planned flow |
| --- | --- | --- |
| Portal identity, status, agreements, recovery key | LAAC `app` database | LAAC only |
| Character identity and game statistics | Game database | Driver read -> LAAC read model |
| Online state | Game server/database | Driver snapshot -> LAAC read model |
| Account name | LAAC workflow | Future coordinated write to app and supported game profile |
| Account email | LAAC workflow | Future coordinated write only when the game profile supports email |
| Account password | LAAC workflow | Hash for LAAC and engine during the live request; never persist plaintext |
| Character creation/deletion | LAAC workflow | Explicit future capability; configurable deletion quarantine |
| Premium entitlement | LAAC commerce workflow | Future synchronous, idempotent projection to the game account |
| Portal TOTP | LAAC `app` database | Portal authentication only |
| Game-client 2FA | Future capability | Requires compatible engine/client; independent of portal TOTP |
| Guild membership changed in game | Game engine | Read to LAAC unless a profile explicitly allows writes |

One ACID transaction cannot span independent LAAC and game databases. Each side must use its own local transaction.
Future synchronous account writes therefore need a durable, idempotent operation record and reconciliation when the
first commit succeeds but the second fails. The first attempt can happen during the request, but plaintext passwords
must never enter RabbitMQ, cron payloads, operation rows, or logs.

Read synchronization never writes back to the game database. Bulk, delta, and snapshot readers use a read-only game
account and publish only complete LAAC projections.
