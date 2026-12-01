<?php

declare(strict_types=1);

namespace App\Application\Settings;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Admin\RecordAdminUserActivity;
use App\Application\Content\ContentPublicConfiguration;
use App\Application\Content\GenerateSitemap;
use App\Application\Content\NavigationCache;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminUserActivityType;
use App\Infrastructure\Settings\SettingsStore;
use App\Models\AdminUser;
use Closure;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use JsonException;
use SensitiveParameter;

/**
 * @phpstan-import-type SettingStatus from SettingsOverrideValues
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class SettingsEditor
{
    public function __construct(
        private SettingsStore $store,
        private SettingsSnapshot $snapshot,
        private SettingValue $values,
        private SettingsOverrideValues $storedValues,
        private AdminPermissionChecker $permissions,
        private RecordAdminUserActivity $activity,
        private NavigationCache $navigation,
        private SettingsConstraints $constraints,
        private SettingsDependencies $dependencies,
    ) {}

    /** @return SettingStatus */
    public function describe(SettingDefinition $definition): array
    {
        return $this->storedValues->describe($definition);
    }

    public function revision(): int
    {
        return $this->snapshot->state()['revision'];
    }

    public function canEdit(AdminUser $actor, SettingDefinition $definition): bool
    {
        $permission = $definition->permission === null ? null : AdminPermissionKey::from($definition->permission);

        return ! $definition->readOnly
            && $this->permissions->can($actor, AdminPermissionKey::SettingsUpdate)
            && (! $this->protected($definition) || $this->permissions->can($actor, AdminPermissionKey::SettingsSecrets))
            && ($permission === null || $this->permissions->can($actor, $permission));
    }

    /** @param array<string, array{action: string, value?: mixed}> $input */
    public function prepare(AdminUser $actor, #[SensitiveParameter] array $input, ?int $revision = null): SettingsChangeSet
    {
        $this->requireEdit($actor);
        $this->checkRevision($revision ?? $this->revision(), $this->revision());
        $changes = [];
        foreach ($input as $key => $field) {
            $definition = $this->editable($actor, $key);
            try {
                $changes[$key] = match ($field['action']) {
                    'inherit' => null,
                    'default' => $this->storedValues->defaultOverride($definition),
                    'copy_deployment' => $this->storedValues->copyDeploymentOverride($definition),
                    'override' => $this->storedValues->encode($definition, $this->values->normalize($definition, $field['value'] ?? null)),
                    default => throw new InvalidArgumentException('Choose a supported settings action.'),
                };
            } catch (InvalidArgumentException|JsonException $exception) {
                throw ValidationException::withMessages([$key => $exception->getMessage()]);
            }
        }

        return $this->preview($changes);
    }

    /**
     * Validate imported overrides and their permissions before building a change set.
     *
     * @param  array<string, string|null>  $rows  Raw overrides, with null for removals in a backup restore.
     */
    public function prepareImport(AdminUser $actor, #[SensitiveParameter] array $rows): SettingsChangeSet
    {
        $this->requireEdit($actor);
        foreach ($rows as $key => $raw) {
            $definition = $this->editable($actor, $key);
            try {
                $rows[$key] = $raw === null ? null : $this->storedValues->normalizeRaw($definition, $raw);
            } catch (InvalidArgumentException|JsonException $exception) {
                throw ValidationException::withMessages([$key => $exception instanceof JsonException
                    ? 'Enter a valid JSON value for this setting.' : $exception->getMessage()]);
            }
        }

        return $this->preview($rows);
    }

    /** @SuppressWarnings("PHPMD.BooleanArgumentFlag") */
    public function apply(AdminUser $actor, SettingsChangeSet $plan, bool $confirmed = false, string $source = 'settings'): void
    {
        $this->requireEdit($actor);
        $this->store->connection()->transaction(function () use ($actor, $plan, $confirmed, $source): void {
            $revision = $this->store->lockRevision();
            $this->checkRevision($plan->revision, $revision);
            $this->snapshot->clear();
            $rawChanges = $plan->changes;
            foreach ($rawChanges as $key => $raw) {
                $definition = $this->editable($actor, $key);
                if ($raw !== null) {
                    try {
                        $rawChanges[$key] = $this->storedValues->normalizeRaw($definition, $raw);
                    } catch (InvalidArgumentException|JsonException) {
                        throw ValidationException::withMessages([$key => 'The proposed setting is no longer valid.']);
                    }
                }
            }
            $changes = $this->plan($rawChanges);
            if ($changes->warnings !== [] && (! $confirmed || $changes->warnings !== $plan->warnings)) {
                throw ValidationException::withMessages(['settings' => 'Confirm the sensitive or deployment changes before saving.']);
            }

            if ($changes->changes !== []) {
                $this->write($actor, $changes->changes, $revision, $source);
            }
        });
        $this->snapshot->clear();
    }

    public function refreshCache(AdminUser $actor): void
    {
        abort_unless($this->permissions->can($actor, AdminPermissionKey::SettingsRefresh), 403);
        $this->store->connection()->transaction(function () use ($actor): void {
            $this->store->advanceRevision($this->store->lockRevision());
            $this->activity->record($actor, AdminUserActivityType::SettingsCacheRefreshed);
            $this->store->connection()->afterCommit($this->navigation->clear(...));
        });
        $this->snapshot->clear();
    }

    /** The trusted deployment CLI can restore a single setting even if an integration is broken. */
    public function recover(string $key): bool
    {
        if (! isset(SettingsDefinitions::all()[$key])) {
            throw ValidationException::withMessages(['key' => 'Choose a managed setting key.']);
        }

        $removed = $this->store->connection()->transaction(function () use ($key): bool {
            $revision = $this->store->lockRevision();
            $this->snapshot->clear();
            if (! array_key_exists($key, $this->snapshot->state()['overrides'])) {
                return false;
            }
            $this->write(null, [$key => null], $revision, 'cli-recovery');

            return true;
        });
        $this->snapshot->clear();

        return $removed;
    }

    /** @param array<string, string|null> $changes */
    private function plan(array $changes): SettingsChangeSet
    {
        $state = $this->snapshot->state();
        $changed = array_filter($changes, fn (?string $raw, string $key): bool => $raw !== ($state['overrides'][$key] ?? null), ARRAY_FILTER_USE_BOTH);
        $warnings = [];
        foreach ($changed as $key => $raw) {
            $definition = SettingsDefinitions::all()[$key];
            if ($definition->requiresConfirmation($raw !== null && $this->storedValues->isDeployed($definition))) {
                $warnings[] = $key;
            }
        }
        $this->constraints->validate(array_keys($changed), $this->resolveProposed($state['overrides'], $changed));

        return new SettingsChangeSet($state['revision'], $changed, $warnings);
    }

    /** Attach informative dependencies to an unlocked preview.
     *
     * @param  array<string, string|null>  $changes
     */
    private function preview(array $changes): SettingsChangeSet
    {
        $plan = $this->plan($changes);
        $value = $this->resolveProposed($this->snapshot->state()['overrides'], $plan->changes);
        $notices = [];
        foreach (array_keys($plan->changes) as $key) {
            $messages = $this->dependencies->messages(SettingsDefinitions::all()[$key], $value);
            if ($messages !== []) {
                $notices[$key] = $messages;
            }
        }

        return new SettingsChangeSet($plan->revision, $plan->changes, $plan->warnings, $notices);
    }

    /**
     * Resolve the effective value after applying the entire batch, including removals and deployment fallbacks.
     *
     * @param  array<string, string>  $overrides
     * @param  array<string, string|null>  $changes
     * @return Closure(string): mixed
     */
    private function resolveProposed(array $overrides, array $changes): Closure
    {
        return function (string $key) use ($overrides, $changes): mixed {
            $definition = SettingsDefinitions::all()[$key];
            $raw = array_key_exists($key, $changes) ? $changes[$key] : ($overrides[$key] ?? null);

            return $this->storedValues->effective($definition, $raw);
        };
    }

    /** @param array<string, string|null> $changes */
    private function write(?AdminUser $actor, array $changes, int $revision, string $source): void
    {
        $this->store->write($changes);
        $this->store->advanceRevision($revision);
        $this->activity->record($actor, AdminUserActivityType::SettingsChanged, context: [
            'changed_fields' => array_keys($changes), 'source' => $source,
        ]);
        $this->store->connection()->afterCommit(function () use ($changes): void {
            $this->navigation->clear();
            if (array_key_exists(ContentPublicConfiguration::CHANGELOG_SETTING, $changes)) {
                $this->snapshot->clear();
                app(GenerateSitemap::class)->refreshPublished();
            }
        });
    }

    private function requireEdit(AdminUser $actor): void
    {
        abort_unless($this->permissions->can($actor, AdminPermissionKey::SettingsView)
            && $this->permissions->can($actor, AdminPermissionKey::SettingsUpdate), 403);
    }

    private function editable(AdminUser $actor, string $key): SettingDefinition
    {
        $definition = SettingsDefinitions::all()[$key] ?? throw ValidationException::withMessages([
            $key => 'This setting is not managed by LAAC.',
        ]);
        abort_unless($this->canEdit($actor, $definition), 403);

        return $definition;
    }

    private function protected(SettingDefinition $definition): bool
    {
        return $definition->isSecret() || $definition->requiresSecrets;
    }

    private function checkRevision(int $expected, int $actual): void
    {
        if ($expected !== $actual || $actual < 1) {
            throw ValidationException::withMessages(['settings' => 'Settings changed. Reload them and try again.']);
        }
    }
}
