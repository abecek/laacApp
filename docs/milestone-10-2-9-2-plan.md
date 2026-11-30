# 10.2.9.2 — Runtime Guild Creation

Make guild creation available to online and offline founders when the configured TFS profile supports the
guild creation capability and `GUILDS_WARS_ADVANCED_GUILD_WRITE_BACKEND=bridge`. Keep the existing offline creation flow in
legacy mode. See the [current creation flow](guilds.md) and [guild runtime integration](guild-runtime.md).

## Implementation

- [x] Add a versioned guild creation command to the bridge. Require the matching capability and a fresh
  heartbeat in runtime mode. Report missing capabilities before accepting a creation request.
- [x] Preserve the current eligibility, name validation and uniqueness, rate limits, and account leadership cap.
  Recheck source account ownership and guild membership before creation. Commit the guild, default ranks,
  founder membership, and durable creation evidence in one source transaction.
- [x] Refresh the guild and founder membership in TFS memory. Show success in LAAC after TFS confirms the
  refresh and LAAC publishes the new guild. Preserve the short and full descriptions. Send the online founder a
  private system message.
- [x] Reconcile crashes and timeouts using the original command and source evidence. If the source commit is
  already confirmed, retry the pending memory refresh or LAAC publication from that evidence.

## Acceptance checks

- [ ] Create a guild with the founder online and verify their guild, leader rank and guild chat in the same session.
- [ ] Create with an offline founder in runtime mode and verify membership on their next login. In legacy mode,
  verify that an online founder still receives the logout requirement.
- [ ] Verify rejection for stale bridge capability, duplicate name, ineligible founder and concurrent creation
  or admission attempts. Retry after a confirmed source commit with a missing runtime acknowledgement and
  verify exactly one guild, rank set and founder membership.
