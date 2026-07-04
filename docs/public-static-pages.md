# Public Static Pages Foundation

This milestone adds public placeholder pages for `Server Rules` and `Support`. They are intentionally simple theme
views rendered through thin controllers and the existing theme resolver. Later Milestone 5.9/5.10 adds versioned
agreement storage for the registration checkbox and post-login account gate.

## Routes

- `server.rules` renders `/server-rules`.
- `support.index` renders `/support`.

Both pages are public and do not require authentication.

## Server Rules

The `Server Rules` page exists so registration and public navigation can link to a real route. Registration now stores
acceptance of the current Server Rules agreement version when that version exists in the app database.

Future consent management should support:

- modal viewing before a checkbox can be selected,
- richer required and optional agreement UI,
- language-aware agreement content,
- admin-managed agreement versions.

If a user refuses a required agreement in the future, normal account access should remain blocked until the requirement
is satisfied. The final implementation may use a dedicated restriction table, account status, or a separate post-login
gate state.

## Support

The `Support` page exists as a stable destination for future navigation and security notifications. It does not include
a ticket form yet.

Future support work should cover:

- ticket submission,
- support ticket admin handling,
- unauthorized password-change reports,
- configurable temporary account restrictions after security reports,
- clear login messaging when an account is temporarily restricted,
- optional game-server integration that can kick online characters from restricted accounts.

Security report flows must include abuse limits so players cannot misuse them to disrupt other accounts or gameplay.

## Not Implemented Yet

This milestone does not implement database-backed page content, a rich editor, modal agreement viewing, support tickets,
account restrictions, game database writes, or Filament admin resources.
