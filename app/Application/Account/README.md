# Account Application

This context contains public registration and profile actions, authenticated and recovery-key email changes,
recovery-key generation and delayed rotation, security reports, notifications, DTOs, validation, and account activity
logging.

Both email-change authorization methods persist in `user_email_change_requests` and share one confirmation, token
revocation, history, notification, and security-report pipeline. Recovery keys remain reusable and authorize only a
pending request; the new mailbox must confirm before the account identity changes. A confirmed email change increments
the public authentication session version, immediately logs out the confirming account session, and expires every
other public session on its next request.

HTTP controllers and Livewire components must delegate these workflows to the application classes in this directory.
Real game-account provisioning remains behind the `GameAccountProvisionerInterface` boundary.
