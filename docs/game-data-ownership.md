# Game Data Ownership

TFS is authoritative for active game-account bans. The independent `account_bans` snapshot is local publication,
not an authorization to recreate a ban after an engine rollback. LAAC-origin bans additionally own a portal
`Banned` status through a guarded ownership token. Verified linked external bans create the same guarded portal
restriction, preserving any older independent block for restoration. See [Game Account Bans](bans.md).

Every integration field needs one authoritative writer. This matrix is the baseline for driver design; a concrete
engine profile may omit unsupported fields, but it must not silently reverse ownership.

| Data or operation | Authority | Flow and implementation status |
| --- | --- | --- |
| Portal identity, status, agreements, recovery key | LAAC `app` database | LAAC only |
| Character identity and game statistics | Game database | Driver read -> LAAC read model |
| Online state | Game server/database | Snapshot from TFS 1.5 downgrade by Nekiro (8.60) → atomic LAAC online projection |
| Character deaths | Game database | Global/per-victim snapshot -> local public history subject to visibility |
| Account name | LAAC workflow | Registration provisions the supported game profile synchronously |
| Account email | LAAC workflow | Confirmed changes update a linked profile with email capability |
| Account password | LAAC workflow | LAAC and engine hashes are derived during the live request; plaintext is never persisted |
| Character creation | LAAC runtime workflow | Profile-owned templates; TFS write followed by account snapshot |
| Character deletion | LAAC runtime workflow | Configurable quarantine, source blocking, scheduled purge and reconciliation |
| Premium entitlement | LAAC commerce workflow | Future synchronous, idempotent projection to the game account |
| Portal TOTP | LAAC `app` database | Portal authentication only |
| Game-client 2FA | Future capability | Requires compatible engine/client; independent of portal TOTP |
| Guild identity/ranks/membership/native invites | Game engine | Complete snapshot to LAAC; offline-founder creation is journaled |
| Guild short/full descriptions, avatar, recruitment | LAAC `app` database | Local edits/audit; not overwritten by source sync |
| Guild wars and recorded war kills | Game engine | Independent snapshot; observed scores follow source corrections |
| Offline guild membership and member/vice-leader assignment | Game engine | Versioned bridge command -> source acknowledgement -> LAAC refresh |
| Portal invitations and applications | LAAC `app` database | Consent/history; accepted membership requires source confirmation |
| Live guild changes, leadership, rank definitions and war writes | Game engine | Not exposed for mutation by LAAC |

Guild identity includes the source creation timestamp so a reused source ID does not inherit old portal metadata.
Missing-source rows retain historical local identity instead of being destructively removed. See [Guilds](guilds.md).

One ACID transaction cannot span independent LAAC and game databases. Each side must use its own local transaction.
Synchronous account writes therefore use a durable, idempotent operation record and reconciliation when the first
commit succeeds but the second fails. The first attempt happens during the request, but plaintext passwords never enter
RabbitMQ, cron payloads, operation rows, or logs. See [Game account integration](game-account-integration.md).

Read synchronization never writes back to the game database. Bulk, delta, and snapshot readers use a read-only game
account and publish only complete LAAC projections.

Character synchronization does not wait for account reconstruction. The read model retains `server_key` and
`external_account_id` even when no LAAC link exists, the reconstruction is pending/conflicting, or an administrative
account is excluded. Those states must not make an otherwise valid source row disappear or fail the sweep. Conversely,
storing the row does not grant ownership. Public visibility depends on source availability and character-level staff
privilege, not on account ownership, LAAC user state, or reconstruction status. The query returns only approved
character DTO fields and never exposes account or reconstruction metadata.

Online synchronization publishes membership and source visibility/staff flags independently from the bulk character
projection. Public lists join both datasets and apply both visibility boundaries; they do not derive ownership from
online presence. Names, professions, and levels retain their bulk-read provenance. Unknown/stale online observations
must not be presented as a current offline/online status on character profiles.

Skills and their exact progress are also game-owned. Bulk reads publish `game_character_skills` in the same app
transaction as character rows and checkpoints. Public ranking limits never truncate the imported dataset. Ordinary
characters remain eligible independently from account ownership; a missing skill observation is not a zero value.
Online synchronization does not refresh skills. See [Highscores](highscores.md).
