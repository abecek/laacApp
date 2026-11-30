<?php

declare(strict_types=1);

namespace App\Infrastructure\Settings;

use App\Application\Settings\SettingsDefinitions;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class SettingsStore
{
    public const string DEFAULTS = 'application_setting_defaults';

    public const string OVERRIDES = 'application_setting_overrides';

    public function connection(): Connection
    {
        return DB::connection('app');
    }

    /** @return array{revision: int, defaults: array<string, string>, overrides: array<string, string>} */
    public function read(): array
    {
        try {
            $revision = (int) $this->connection()->table(self::DEFAULTS)->where('key', '__revision')->value('value');
        } catch (QueryException $exception) {
            if (! in_array($exception->errorInfo[0] ?? null, ['42S02', '42P01'], true)
                && ! str_contains((string) ($exception->errorInfo[2] ?? ''), 'no such table: '.self::DEFAULTS)) {
                throw $exception;
            }

            return ['revision' => 0, 'defaults' => [], 'overrides' => []];
        }

        if ($revision < 1) {
            throw new RuntimeException('The settings catalog has not been initialized.');
        }

        return Cache::remember($this->cacheKey($revision), 300, fn (): array => [
            'revision' => $revision,
            'defaults' => $this->connection()->table(self::DEFAULTS)->where('key', '<>', '__revision')
                ->pluck('value', 'key')->all(),
            'overrides' => $this->connection()->table(self::OVERRIDES)->pluck('value', 'key')->all(),
        ]);
    }

    public function lockRevision(): int
    {
        $value = $this->connection()->table(self::DEFAULTS)->where('key', '__revision')->lockForUpdate()->value('value');

        return $value === null ? throw new RuntimeException('The settings catalog has not been initialized.') : (int) $value;
    }

    /** @param array<string, string|null> $changes */
    public function write(array $changes): void
    {
        $now = now();
        foreach ($changes as $key => $value) {
            $table = $this->connection()->table(self::OVERRIDES);
            if ($value === null) {
                $table->where('key', $key)->delete();

                continue;
            }

            $table->upsert([[
                'key' => $key, 'value' => $value, 'is_encrypted' => SettingsDefinitions::all()[$key]->isSecret(),
                'created_at' => $now, 'updated_at' => $now,
            ]], ['key'], ['value', 'is_encrypted', 'updated_at']);
        }
    }

    public function advanceRevision(int $revision): void
    {
        $this->connection()->table(self::DEFAULTS)->where('key', '__revision')->update(['value' => (string) ($revision + 1)]);
        $this->connection()->afterCommit(fn () => Cache::forget($this->cacheKey($revision)));
    }

    private function cacheKey(int $revision): string
    {
        return 'laac:application-settings:v1:'.$revision;
    }
}
