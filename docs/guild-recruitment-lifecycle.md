# Guild recruitment lifecycle

Portal invitations and applications are durable LAAC records, not native TFS `guild_invites` rows. The game remains
authoritative for membership. A portal request is marked accepted only after its own bridge command succeeds and
the expected membership is published locally. Observing membership in a sync never invents an accepted request.

## States and reasons

- `pending`: an actionable invitation or application, subject to ownership, recruitment and expiry checks.
- `officer_review`: a member's invitation proposal, not yet an invitation the recipient can accept.
- `processing`: immutable consent was issued to the bridge; reconciliation must determine its outcome.
- `accepted`, `rejected`, `cancelled`, `expired`: terminal history with its original meaning.
- `superseded`: **No longer applicable**. A system observation invalidated an unprocessed grant.

Superseded rows retain their message, sender attribution, original expiry, target account snapshot and history.
`active_key` is released, `decided_at` records closure, and `superseded_reason`, `superseded_from_state`,
`superseded_by_guild_id` and the captured `superseded_guild_name` explain what happened. System closure does not
invent a cancelling character, rejecting officer or accepting user. A later rename/deletion of the destination
guild does not erase the captured name. Already terminal records are not rewritten.
In public recruitment history, the captured destination name links to its current guild page when that source
incarnation remains available and the public guild module is enabled; otherwise it remains plain text.

| Reason | Meaning |
| --- | --- |
| `joined_guild` | Confirmed/published membership makes other unprocessed grants obsolete. |
| `already_member` | TFS explicitly rejected admission because the character already had a guild. |
| `ownership_changed` | The known target TFS account no longer matches; new consent is required. |
| `character_deletion` | An active deletion intent or completed deletion tombstone blocks participation. |
| `guild_unavailable` | A complete guild publication or bridge result invalidated the referenced guild identity. |

Expired unprocessed grants retain `expired`, rather than being relabelled superseded. User-facing reason/status
and closure dates are translated in EN/PL/BR on My Account, private recruitment and admin listings. Recipient
history excludes superseded proposals that never passed officer review. Guild officers/admins retain that history.

## Functional case matrix

| Case | Result |
| --- | --- |
| Two different inviters target the same character/guild | One live record; the second request cannot overwrite its sender/message. |
| Invitation and application target the same character/guild | One live record, regardless of kind; there is no implicit acceptance/conversion. |
| Candidate fails current source level/premium when sending | Reject invitation/application, including officer-review proposals, without recording a grant. |
| Source requirements cannot be verified | Reject submission safely; do not assume premium or use a stale local level. |
| Recipient accepts one of several invitations | Its grant becomes accepted; other pending/review grants become superseded. |
| Officer accepts one of several applications | The same retirement rule applies to other invitations and applications. |
| Two guilds attempt admission | A shared target reservation blocks the second local intent; TFS also locks/checks membership. |
| New cross-guild invitation/application arrives during processing | It is rejected until the reserved operation is resolved. |
| Known nonterminal rejection, e.g. target online | The chosen grant returns to pending if unexpired; other grants stay unchanged. |
| Delivery timeout or missing acknowledgement | Keep processing and the reservation. Do not close siblings or create a replacement command. |
| Source success followed by local sync/audit failure | Retain the known source result; retry local publication/finalization without source replay. |
| TFS reports already-member | The chosen grant and its unprocessed siblings are retired, not repeatedly returned to pending. |
| TFS reports changed ownership | Retire the old unprocessed consent, with a source-linked system audit. |
| TFS reports changed guild identity | Retire grants for that guild only, not unrelated guilds. |
| Character joins outside LAAC | A successful complete guild snapshot retires observed old grants; none is marked accepted. |
| Character subsequently leaves/is kicked | Old superseded grants stay terminal; fresh invitations/applications may be created. |
| Recruitment changes to Closed | Block acceptance/new recruitment; existing unprocessed grants remain pending for reopening. |
| Referenced guild disappears/is recreated | A complete publication retires old grants; a new source incarnation does not inherit consent. |
| Character changes TFS accounts | Known old-account grants are retired; a new owner does not inherit old applications/private history. |
| Character deletion is requested/completed | Retire unprocessed grants; cancelling deletion does not resurrect them. |
| Another character on the same account has invitations | Unaffected: retirement is per character and full server/driver/profile scope. |
| Request expires while the bridge operates | A confirmed source success remains accepted; expiry alone never resolves an uncertain operation. |

## Coordination and recovery

`GuildRecruitmentLocks` orders relevant local guild locks by ID, then locks the target character before request
mutation. Creation/admission/retirement share target coordination; unique `active_key` and the shared reservation
remain independent database protections. Known membership is also checked before issuing another local admission.

The winning accepted state, sibling retirement, their system audits, reservation release and local bridge
finalization commit in one app transaction. Failure rolls them back together. Repeated acknowledgements/finalization
do not duplicate closure history. `processing` rows are never bulk-cancelled: every such row needs its own source
result, including legacy competing intents. While any unresolved operation reserves a character, observation-based
retirement of that character's other grants is deferred.

Before reading TFS, the guild synchronizer captures visible per-character request-ID cutoffs. Retirement only uses
grants included in that observation boundary. A request created during the source read is not cancelled using an
older snapshot; a later fresh observation can resolve it. Invalid/truncated/failed snapshots retire nothing.
Snapshot publication and its retirement/audit commit together. Guild-war snapshots do not establish membership
facts and do not trigger this reconciliation. Dry runs perform no retirement.

The existing five-minute `game:guilds:expire-requests` task also reconciles current local observations, including
account changes and deletion guards published outside the guild sync. It performs no TFS writes. Successful guild
syncs reconcile immediately; accepted portal admissions finalize immediately when their acknowledgement is available.
Public module enablement is independent from this maintenance. The command's reported expired count describes its
bounded expiry batch, not the separate system-retirement events; inspect Guild Operations for those events.

New grants capture `target_account_id` under the target lock. Legacy rows remain nullable: the migration does not
invent their original owner from a present-day snapshot. Legacy applications still require their original portal
owner; legacy invitations retain the existing current-owner claim flow. Old-account application history is not
transferred to a new portal owner. Missing character rows alone do not prove deletion; use a durable deletion intent
or tombstone. After a restore, inspect unresolved bridge operations instead of deleting reservations/resetting states.

External join-and-leave events wholly between snapshots cannot be reconstructed by a snapshot reader. The system
uses observed facts, not guessed historical join times. Direct DB edits or writers bypassing portal locks require
operator coordination. Restoring a guild/character does not automatically revive terminal consent.

Native TFS invitations are separate: the installed join procedure deletes all native invites for the joining
character atomically with membership/acknowledgement, leaving other characters' rows intact. Command replay reads
the old result and does not repeat deletion of newer native data. LAAC retains portal history instead of deleting it.

## Operations and tests

Keep Scheduler and the bridge reconciler running. Application setup follows [deployment](deployment.md);
source handlers follow the [bridge installation guide](../integrations/tfs/README.md).

Tests include:

- `GuildRecruitmentClosurePolicyTest`: eligible states, expiry priority, no processing/terminal rewriting.
- `GuildRecruitmentLifecycleTest`: winner/sibling kind-state matrix, rival intents, duplication, rejection/timeout,
  local rollback/retry, snapshot cutoffs, external membership, departure, ownership, deletion, scope and visible history.
- `GuildAdmissionBridgeTest`: selected-officer authority, Closed, immutable attempts and projection-only recovery.
- `GameBridgeMariaDbTest`: real procedure transactions, rival-guild already-member rejection, native invitation purge
  and replay without deleting newer data, in disposable schemas only.

For manual checks, use two guilds, two characters on one account and separate inviting officers. Exercise both an
accepted invitation and an accepted application; verify only the winner is accepted, sibling reasons/dates are
visible, other characters are unaffected, and a fresh invitation is required after leaving. Repeat with an offline
consumer and failed local publication; no premature closure or replacement command should occur.
