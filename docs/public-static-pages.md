# Public Static Pages Foundation

This milestone adds public placeholder pages for `Server Rules` and `Support`. They are intentionally simple theme
views rendered through thin controllers and the existing theme resolver.

## Routes

- `server.rules` renders `/server-rules`.
- `support.index` renders `/support`.

Both pages are public and do not require authentication.

## Server Rules

The `Server Rules` page exists so registration and public navigation can link to a real route. The current registration
checkbox only validates that the user accepted the current rules. It does not yet persist consent versions.

Future consent management should support:

- versioned agreements,
- required and optional agreements,
- modal viewing before a checkbox can be selected,
- storing the exact agreement version accepted by each user,
- a post-login gate that checks whether required agreements are accepted in their latest active versions.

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

This milestone does not implement database-backed page content, a rich editor, consent version storage, modal agreement
viewing, support tickets, account restrictions, game database writes, or Filament admin resources.
