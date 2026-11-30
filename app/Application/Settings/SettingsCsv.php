<?php

declare(strict_types=1);

namespace App\Application\Settings;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Admin\RecordAdminUserActivity;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminUserActivityType;
use App\Models\AdminUser;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class SettingsCsv
{
    public const array HEADER = ['key', 'raw_value'];

    public const int MAX_BYTES = 1_048_576;

    public function __construct(
        private SettingsSnapshot $snapshot,
        private SettingsEditor $editor,
        private AdminPermissionChecker $permissions,
        private RecordAdminUserActivity $activity,
    ) {}

    /**
     * @param  resource  $stream
     *
     * @SuppressWarnings("PHPMD.BooleanArgumentFlag")
     */
    public function export(AdminUser $actor, $stream, bool $includeSecrets = false): void
    {
        abort_unless($this->permissions->can($actor, AdminPermissionKey::SettingsView), 403);
        abort_if($includeSecrets && ! $this->permissions->can($actor, AdminPermissionKey::SettingsSecrets), 403);
        $fields = SettingsDefinitions::all();
        $includeDeployment = $this->permissions->can($actor, AdminPermissionKey::SettingsDeployment);
        $rows = $this->snapshot->state()['overrides'];
        ksort($rows);
        $this->writeRow($stream, self::HEADER);
        $keys = [];
        foreach ($rows as $key => $raw) {
            $definition = $fields[$key] ?? null;
            if ($definition !== null && ! $definition->readOnly
                && (! $definition->isSecret() || $includeSecrets)
                && (! $definition->deploymentOnly || $includeDeployment)) {
                $this->writeRow($stream, [$key, $raw]);
                $keys[] = $key;
            }
        }
        $this->activity->record($actor, AdminUserActivityType::SettingsExported, context: ['changed_fields' => $keys]);
    }

    /**
     * Preview listed overrides and, when restoring a backup, eligible removals.
     *
     * @param  resource  $stream
     *
     * @SuppressWarnings("PHPMD.BooleanArgumentFlag")
     */
    public function preview(AdminUser $actor, $stream, bool $restoreMissing = false): SettingsChangeSet
    {
        abort_unless($this->permissions->can($actor, AdminPermissionKey::SettingsView)
            && $this->permissions->can($actor, AdminPermissionKey::SettingsUpdate), 403);

        $csv = stream_get_contents($stream, self::MAX_BYTES + 1);
        if ($csv === false || strlen($csv) > self::MAX_BYTES) {
            throw ValidationException::withMessages(['file' => 'Upload a CSV file up to 1 MiB.']);
        }

        $buffer = fopen('php://memory', 'w+b');
        if ($buffer === false) {
            throw new RuntimeException('Unable to read the settings CSV.');
        }
        $lines = [];
        try {
            fwrite($buffer, str_starts_with($csv, "\xEF\xBB\xBF") ? substr($csv, 3) : $csv);
            rewind($buffer);
            [$rows, $lines] = $this->readRows($buffer);

            $removals = $this->omittedOverrides($actor, $rows, $restoreMissing);

            return $this->editor->prepareImport($actor, $rows + $removals);
        } catch (ValidationException $exception) {
            $errors = [];
            foreach ($exception->errors() as $key => $messages) {
                $prefix = isset($lines[$key]) ? 'Row '.$lines[$key].' ('.$key.'): ' : '';
                $errors[] = $prefix.implode(' ', $messages);
            }
            throw ValidationException::withMessages(['file' => $errors]);
        } finally {
            fclose($buffer);
        }
    }

    public function apply(AdminUser $actor, SettingsChangeSet $plan, bool $confirmed): void
    {
        $this->editor->apply($actor, $plan, $confirmed, 'csv-import');
    }

    /**
     * Restore only editable overrides. Exports may omit all encrypted fields, so restore these only from explicit rows.
     *
     * @param  array<string, string>  $rows
     * @return array<string, null>
     *
     * @SuppressWarnings("PHPMD.BooleanArgumentFlag")
     */
    private function omittedOverrides(AdminUser $actor, array $rows, bool $restoreMissing): array
    {
        if (! $restoreMissing) {
            return [];
        }

        $definitions = SettingsDefinitions::all();
        $omitted = array_diff_key($this->snapshot->state()['overrides'], $rows);
        $removals = [];
        foreach (array_keys($omitted) as $key) {
            $definition = $definitions[$key] ?? null;
            if ($definition !== null && ! $definition->isSecret() && $this->editor->canEdit($actor, $definition)) {
                $removals[$key] = null;
            }
        }

        return $removals;
    }

    /**
     * @param  resource  $stream
     * @return array{array<string, string>, array<string, int>}
     */
    private function readRows($stream): array
    {
        if (fgetcsv($stream, separator: ',', escape: '') !== self::HEADER) {
            throw ValidationException::withMessages(['file' => 'The CSV header must be key,raw_value.']);
        }
        $rows = [];
        $lines = [];
        $line = 1;
        $fields = SettingsDefinitions::all();
        while (($row = fgetcsv($stream, separator: ',', escape: '')) !== false) {
            $line++;
            if ($row === [null]) {
                continue;
            }
            $key = is_string($row[0]) ? $row[0] : '';
            if (count($row) !== 2 || ! isset($fields[$key]) || ! is_string($row[1]) || array_key_exists($key, $rows)) {
                throw ValidationException::withMessages(['file' => "Row $line must contain a unique managed setting and its raw value."]);
            }
            $rows[$key] = $row[1];
            $lines[$key] = $line;
        }

        return [$rows, $lines];
    }

    /**
     * @param  resource  $stream
     * @param  list<string>  $row
     */
    private function writeRow($stream, array $row): void
    {
        if (fputcsv($stream, $row, escape: '') === false) {
            throw new RuntimeException('Unable to write the settings CSV.');
        }
    }
}
