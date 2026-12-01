# Application settings

Open **System → System Settings** in Filament. Each field explains its purpose and shows its source
next to its label. Editing a field stages a database override. The field's **⋯** menu
offers applicable actions for saving the `.env` value to the database, inheriting
from `.env`, or restoring the LAAC default. Restoring a different default over a
deployment value stages a database override. A saved secret can be restored to its
inherited state without exposing either value. A source action previews the new
value and source until you select **Save settings** or **Undo source change**.
Sections start collapsed. Open a section by selecting its heading. Each section includes the
related schedules, rate limits and retention controls for its feature.

Runtime settings use a database override first, followed by an explicit value
from `.env` and the versioned LAAC default. A deployment-only field saves a
draft that takes effect after the operator applies the candidate environment file.
Rebuild the Laravel deployment configuration cache after editing `.env`.

The database and CSV use the catalog key. For some settings, the environment
keeps an existing name. For example, the bridge command lifetime uses
`INTEGRATIONS_GAME_BRIDGE_COMMAND_TTL_TIME` in the database and CSV and
`GAME_BRIDGE_COMMAND_TTL_TIME` in `.env`. The tooltip beside the field label
shows the environment name.

Fields labelled **_SIZE** accept whole values such as 256KiB, 4MiB or 4MB. Unit matching is
case-insensitive, and a bare number means bytes. Decimal units use 1000 and binary units
use 1024, so 100KB is 100,000 bytes and 100KiB is 102,400 bytes. Each field has its own
range. LAAC stores the exact size in the largest whole unit and enforces the limit in bytes.

Selects use the choices available for the current draft. For public language defaults or guild war
defaults, change the corresponding list in the same form before choosing a default. Multiple selections
keep the stored list format for CSV and deployment files. Recovery lookup choices show key IDs. Save a
key ring draft to add its IDs to the selector. When rotating keys, keep the current key in the ring while
adding the new one, then select the new ID before preparing the deployment file.

## Environment coverage and deployment drafts

The catalog covers the active assignments and optional examples in `.env.example`.
Fields start with their effective deployment value or LAAC default. Adding a
field does not save a database override. Select **Save .env value to database**
from its source menu to include a configured value in a subsequent CSV export.
For encrypted fields the server copies and encrypts the value without sending it
to the browser.

Deployment fields appear beside the features they configure. For example, **Integrations → Turnstile**
includes the verification URL, and **Support → Attachments** includes storage for ticket attachments.
**Databases**, **Infrastructure** and **System** group settings for shared services.

Deployment-only fields show the active environment value below the saved draft
when the two differ and the value can be displayed. Managing drafts requires
`settings.deployment`. Editing encrypted drafts also requires `settings.secrets`.
The shield marks critical settings that can affect access, security, essential
workflows, live game writes or permanent data removal. Its tooltip explains the
badge. The note under each field describes the effect of changing it and also
appears in save and import reviews.

From the deployment shell, write a new private candidate file to a protected
directory you control:

    php artisan settings:deployment:prepare /secure/path/laac.env.candidate

Review the candidate and apply it with the environment-specific deployment
workflow. The command replaces draft keys in the candidate and preserves the
other assignments and their variable references. It checks dotenv syntax and
the exact values of the changed assignments. The deployment must still verify
its connectivity, settings and service health and rebuild or restart the
affected services. The existing environment file is the fallback until the
operator applies the candidate. Removing a draft changes the next candidate;
restore the earlier deployment file to revert a value already applied.

## Encrypted settings key

For each environment, generate a separate 32-byte key with:

    php artisan settings:key:generate

For local Docker use, run the same command through bin/artisan. Put the
output in SETTINGS_ENCRYPTION_KEY in the environment's .env. The command
prints a candidate key and does not write to the environment or rotate existing
values. The production setup script generates and preserves the key automatically.

Back up the key separately from the database and restore the original key with
the database if it contains encrypted settings. LAAC uses this key for encrypted
runtime overrides and deployment drafts. Each ciphertext belongs to its original
setting key. Store the key securely and avoid sharing command output, logs or
captured terminal sessions.

The password field shows one asterisk per character for readable secrets from
`.env` or the database. The mask is a placeholder. Enter a new value to replace
the saved secret. Unconfigured fields stay empty. The read-only
`SETTINGS_ENCRYPTION_KEY` field shows a fixed `**` when configured because the
panel only receives its presence. An unreadable encrypted override also shows
`**` so the administrator can still recover or replace it.

## Save, import and export

Use **Export CSV** to download database overrides as `key,raw_value`. The file
contains only values explicitly saved in the database at the time of export.
Settings that inherit from `.env` or LAAC defaults are omitted. Ordinary records
contain their stored JSON. Deployment drafts require `settings.deployment` to
export. Encrypted records require `settings.secrets` and are exported as stored
ciphertext. Exporting an encrypted deployment draft requires both permissions.
To restore encrypted rows, use the same `SETTINGS_ENCRYPTION_KEY` that encrypted
them. Keep exported files private.

Settings fields stay visible when a prerequisite is off. The field help names
the setting or TFS capability required to make the saved value effective.
CSV previews show the same dependency notices for the proposed values.
Invalid configurations still fail validation. For example, Turnstile needs a
site key, a secret and an allowed hostname before it can protect forms.
Moderation policy and admin login history require the separate
settings.moderation and settings.admin_history permissions, respectively.

**Import CSV** validates the entire file before showing a change preview.
Rows use the exported header, recognized keys and their stored types. Rows that
change confidential settings require the corresponding permission. An invalid
entry rejects the entire file. **Restore from backup** is off by default.

| CSV contents | Regular import | Restore from backup |
| --- | --- | --- |
| The file contains an editable setting whose value differs from the database. | Save the value from the file. | Save the value from the file. |
| The file omits an editable, non-encrypted setting that currently has a database override. | Keep the override. | Remove the override. The setting inherits the current .env value or the LAAC default. |
| The file omits an encrypted setting or a setting you lack permission to edit. | Keep the override. | Keep the override. |

For example, a backup exported while the minimum character search length
inherits 2 has no row for that setting. If you later save 3 in the database,
a regular import preserves 3. A backup restore removes the override and the
setting returns to 2 if its current inherited value is still 2.

**Preview import** shows the values to save and the overrides to remove.
**Confirm and save** applies all changes atomically and refreshes the settings cache. To restore
the inherited value of just one field, use its **⋯** source menu in Settings.
Saving a deployment draft, overriding a value from `.env`, changing a secret
or changing a critical setting requires confirmation in the ordinary form.

The application services accept CSV streams and use the same preview and apply
workflow for any interface. The panel owns the upload, download and confirmation
UI. The audit log records affected keys and operations.

## Game feature access

Houses, guilds, guild wars and game bans each have an access mode in Settings.
Read only pauses new player or moderator operations. Public visibility and
synchronization have separate settings. Receipts for issued commands still
reconcile. Auctions already in progress can settle and refund funds, and
active wars can finish. Scheduled wars wait for write access before issuing a
start command. Guild lifecycle processing finishes previously accepted intents.

The guild write backend is configurable under Guilds & Wars → Guilds.
TFS Bridge uses the native runtime protocol. Legacy / offline keeps the
offline-compatible operations. LAAC keeps the protocol on an issued command
or accepted lifecycle intent. An unavailable bridge does not trigger a switch
to the legacy backend.

## Cache and recovery

**Refresh settings cache** uses `settings.refresh` and refreshes the effective
settings and dependent public navigation. Settings saves apply the same refresh
after committing a change. Saving **Public Changelog** also rebuilds an existing LAAC-managed sitemap after commit.
See [Public Changelog](content.md#public-changelog) for visibility and editorial behavior.

HTTP requests, queue jobs and fresh scheduler invocations resolve current
settings. Existing frozen auction, war and rent terms retain their own values.
Laravel deployment config:cache continues to compile configuration from files.
The Docker environment example supplies its SMTP transport, host, port and
sender for Mailpit. Production uses the operating environment's explicit mail
settings or the values set in the admin panel.

If an override prevents normal operation, recover from the deployment shell:

    php artisan settings:reset SETTING_KEY

Use --force for an intentional noninteractive reset. The command removes
the database override for the named managed key and returns to deployment or
product defaults. Deployments synchronize the versioned product defaults with
php artisan settings:sync-defaults after applying database migrations.

Duration keys end in `_TIME`. In `.env`, use an explicit unit (`s`, `m`, `h`, or `d`).
For example, `GAME_ACCOUNT_PROVISIONING_PREPARED_TIMEOUT_TIME=5m` and
`GAME_ACCOUNT_OPERATIONS_LOG_RETENTION_TIME=30d`. A list of durations uses a unit
on each entry, as in `GUILDS_WARS_WARS_ALLOWED_DURATIONS_TIME="3d,7d,14d,30d"`.
Schedules, rate limits such as requests per minute, and counts retain their own formats.

LAAC validates the syntax, unit conversion and bounds while loading deployment
values and while reading and saving database durations. Each value must fit the
consumer's base unit without rounding. The panel also accepts bare numbers in
that unit. The panel and database use the largest exact supported unit when it
is larger than the base unit. For example, **Admin edit window** accepts `300s`
and displays `5m`. Support still receives 300 seconds.

## Add or customize a setting

Setting keys follow `TAB_SECTION_FIELD`, using stable identifiers for the visible
tab and section. Keep existing keys stable when their fields move in the panel.
For a standard field, add its definition to the relevant `fields*.php` catalog
under `app/Application/Settings`. Set the config path, default, label, help and
type, along with any limits or dependency. The shared form builds its control
and source menu from that definition. Define the Laravel config entry too when
adding a new config path or deployment fallback.

For a custom control, extend `SettingsField` and register the subclass in
`ApplicationSettingsForm::FIELD_OVERRIDES` under the setting key. Override
`make()` to build the Filament control using `getStatePath()`. Override
`getFormValue()` when the control needs a different state representation for
the saved value and source preview. `PublicThemeSettingsField` is an example
that builds its choices from installed themes. The form handles permissions,
source actions and save confirmation. Secret settings use the dedicated
password control. Keep value normalization and validation in the application
layer so panel edits and CSV imports use the same rules.
