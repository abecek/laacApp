# Admin Foundation

Milestone 6.0 adds the first Filament admin panel foundation. It intentionally does not add business CRUD resources,
role-management screens, public-user management, support ticket administration, settings UI, uploads, rich editors,
admin 2FA, recovery-key administration, or any game database access.

## Panel Path

The admin panel path comes from `ADMIN_PANEL_PATH` through `config/admin.php` and
`App\Application\Admin\AdminPanelPath`.

Default URLs:

- `/admin/login`
- `/admin/dashboard`

Example custom path:

```dotenv
ADMIN_PANEL_PATH=secretAdmin
```

Custom URLs:

- `/secretAdmin/login`
- `/secretAdmin/dashboard`

The path resolver trims whitespace, removes leading and trailing slashes, falls back to `admin` for empty values, and
accepts only a single path segment containing letters, numbers, underscores, or dashes. A hidden admin path is only a
convenience and obscurity layer. Real access control comes from the admin guard, admin status, and ACL checks.

Filament also registers the panel root, such as `/admin` or `/secretAdmin`. LAAC treats the dashboard URL as
`/{ADMIN_PANEL_PATH}/dashboard` and leaves the root redirect behavior to Filament.

## Authentication Boundary

The admin panel uses the `admin` guard and the `admin_users` provider. Admin identities are stored in `admin_users`
through `App\Models\AdminUser`; public users remain in `users` and cannot authenticate into the admin panel.

`AdminUser` implements Filament's `FilamentUser` contract. Access to the admin panel requires:

- the Filament panel ID to be `admin`,
- `status = active`,
- the `admin.access` permission, or the `super_admin` role which grants all permissions.

Disabled and deleted admin identities are denied even if they still have roles attached.

## ACL Foundation

Milestone 6.0 adds custom ACL tables in the application database:

- `admin_roles`
- `admin_permissions`
- `admin_role_admin_user`
- `admin_permission_admin_role`

The initial stable role key is:

- `super_admin`

The initial stable permission keys are:

- `admin.access`
- `admin.dashboard.view`

`super_admin` bypasses granular permission checks in application helpers and receives all currently seeded
permissions. Future milestones should keep permission names explicit, for example:

- `system.status.view`
- `admin.users.view`
- `content.posts.view`

There is no role or permission management UI yet.

## First Admin Seeder

The first admin is created only when explicit seed environment values are present:

```dotenv
ADMIN_SEED_NICKNAME=
ADMIN_SEED_EMAIL=
ADMIN_SEED_PASSWORD=
```

Run:

```bash
bin/seed AdminRoleSeeder,AdminPermissionSeeder,AdminUserSeeder
```

The seeders are idempotent. Existing roles and permissions are updated by key, role-permission assignments are not
duplicated, and an existing admin user's password is not reset by rerunning the seeder.

Milestone 6.0.1 also adds a direct CLI command for creating an admin user:

```bash
bin/admin-user-create \
  --nickname=RootAdmin \
  --email=root-admin@example.com
```

If `--role` is omitted, the command creates a `super_admin`. If `--password` is omitted, the command uses a hidden
password prompt. For non-interactive local automation, pass all required values explicitly:

```bash
bin/admin-user-create \
  --nickname=RootAdmin \
  --email=root-admin@example.com \
  --password='ChangeMe123!'
```

To create an admin with another existing role:

```bash
bin/admin-user-create \
  --nickname=LimitedAdmin \
  --email=limited-admin@example.com \
  --role=limited_admin
```

The command creates only `admin_users` records in the app database. It validates the same creation rules as the backend
admin validator, seeds the ACL foundation before assigning the role, rejects missing explicit roles, and does not touch
public users or the game database.

## Login Events And Logs

Successful admin logins are stored in `admin_users_login_events`. Public login events remain in
`users_login_events`.

Admin security activity is logged to `storage/logs/admin.log` through the `admin` logging channel. The logger records
admin login success and admin access denials. It does not log passwords, tokens, 2FA secrets, or raw email addresses;
email values are hashed before being written to the admin log.

Filament's login page includes backend rate limiting. Milestone 6.0 documents `ADMIN_LOGIN_MAX_ATTEMPTS` and
`ADMIN_LOGIN_DECAY_SECONDS` for future configuration work, but it does not replace Filament's built-in login page.

## Deferred Work

Milestone 6.0 does not implement:

- admin CRUD resources,
- admin role management UI,
- public user management,
- support ticket administration,
- game database or TFS administration,
- settings UI,
- uploads,
- rich text editing,
- email template editing,
- admin 2FA,
- recovery-key management,
- business dashboard widgets.
