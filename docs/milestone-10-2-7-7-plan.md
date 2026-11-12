# 10.2.7.7 — Guild activity notifications

Status: planned; this document describes intended work, not currently implemented behavior.

## Agreed scope

Notify guild members in game and announce actions on the guild channel, retaining the existing personal-message
transport and separate named third-person channel templates. Cover:

- recruitment mode changes: Open, Invitation only, Closed;
- changes to who may send invitations;
- changes to minimum joining level and premium requirements;
- invitations: identify the inviting and invited characters;
- invitation acceptance: identify the joining character; the invitee accepts an invitation, not an officer;
- Open recruitment approval: identify the officer accepting the applicant;
- automatic succession caused by a permanent ban on the current leader;
- a request scheduling guild dissolution, including its scheduled execution time and actor.

## Succession and dissolution requirements

Leader bans also require source-confirmed engine guild refresh, not only notification delivery or a portal sync.
Capture the affected guild identity before disconnecting the banned leader, refresh it after confirmed ban
enforcement, and refresh again after an actual succession changes ownership/ranks. This must update in-game look
information, member/online counts and leadership state without disconnecting other guild members. A temporary ban
must not trigger succession. If no eligible successor exists, preserve the actual leader and report the attention
state rather than inventing a replacement. Retrying a failed read-side refresh must never reapply the ban.

The existing v2 succession command already invokes native refresh before acknowledgement; verify the separate
ban-enforcement path and scheduler handoff as well, rather than assuming that eventual succession covers both.

Succession messages must explain what is happening, not merely report an unexplained rank change. Distinguish
discovery/waiting from source-confirmed completion; name the previous and new leader on completion. If no eligible
successor exists, explain that administration/support intervention is needed. Do not expose private ban reasons,
internal portal account identifiers or credentials in game messages.

A dissolution request must say that the guild is **scheduled** to be dissolved and when, never that it has already
been deleted. Send the guild-channel announcement while the guild/channel still exists. Actual dissolution closes
the channel; do not recreate it merely to deliver a final announcement. Keep the existing final personal notices.

Create notification intent only after its owning state change commits. A rejected action must not announce success.
Use distinct event identities for scheduling, pending succession and confirmed succession. Repeated syncs, lifecycle
scans, bridge polling and reconciliation must not resend the same event or repeat any business mutation.

Keep custom in-game text outside portal i18n. Engine API calls stay behind the profile adapter. Missing channels
must not be reopened, and notification failure must not roll back or indefinitely block a confirmed business action.

## Decisions to finalize before implementation

- Offline recipients: proposed initial behavior is online-only delivery, without a next-login backlog.
- Additional events: cancellation of dissolution, invitation cancellation/rejection, and officer-review proposals.
- Actor selection for settings edited by an account with multiple authorized guild characters; administrative
  changes need an appropriate public attribution without disclosing internal admin account details.
- Whether description/avatar changes warrant optional announcements. Expiry and technical supersession should
  not automatically become guild-wide chat spam.

## Acceptance focus

Verify personal and third-person channel text, old/new setting values, correct actors, one broadcast per event,
offline actors, a missing channel, leader bans and correct in-game look/counts before and after succession,
permanent-ban succession with/without a candidate, a scheduled dissolution
countdown, retries and rollback before commit. Notification delivery must not kick or teleport guild members.
