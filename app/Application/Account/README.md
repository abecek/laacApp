# Account Application

This context contains public registration and profile actions, recovery-key generation and delayed rotation, emergency
email change, recovery-key security reports, notifications, DTOs, validation, and account activity logging.

HTTP controllers and Livewire components must delegate these workflows to the application classes in this directory.
Real game-account provisioning remains behind the `GameAccountProvisionerInterface` boundary.
