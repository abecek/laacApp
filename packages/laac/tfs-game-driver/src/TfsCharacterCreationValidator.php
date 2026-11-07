<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver;

use App\Application\GameDriver\Data\CharacterCreationDiagnosticData;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use JsonException;
use Laac\TfsGameDriver\Contracts\TfsCharacterCreationProfileInterface;
use Laac\TfsGameDriver\Contracts\TfsCharacterCreationValidatorInterface;
use RuntimeException;

final readonly class TfsCharacterCreationValidator implements TfsCharacterCreationValidatorInterface
{
    public function __construct(
        private TfsCharacterCreationProfileInterface $profile,
        private TfsCharacterTemplates $templates,
        private TfsStarterEquipment $equipment,
    ) {}

    /**
     * Check the same profile rules and equipment graph as creation, using only SELECTs for an optional source probe.
     *
     * @throws QueryException If source metadata or starter data cannot be read.
     */
    public function inspect(?Connection $connection = null): CharacterCreationDiagnosticData
    {
        $mode = $this->templates->mode();
        try {
            $definitions = $this->templates->definitions();
        } catch (JsonException|RuntimeException) {
            return new CharacterCreationDiagnosticData($mode, 0, [
                'Invalid starter catalog. Check mode, JSON structure, template keys/labels, '
                    .'descriptions and image paths.',
            ]);
        }
        $issues = $definitions === [] ? [
            'No starter templates are available. Check json_path and file permissions, or database_templates.',
        ] : [];
        if ($connection !== null) {
            $issues = [...$issues, ...$this->schemaIssues($connection)];
            if ($issues !== []) {
                return new CharacterCreationDiagnosticData($mode, count($definitions), $issues, true);
            }
        }
        foreach ($definitions as $key => $definition) {
            $issue = $this->templateIssue($key, $definition, $connection);
            if ($issue !== null) {
                $issues[] = "Template [{$key}]: ".$issue;
            }
        }

        return new CharacterCreationDiagnosticData($mode, count($definitions), $issues, $connection !== null);
    }

    /**
     * Return a safe template-specific issue, deferring database sample contents until an explicit probe.
     *
     * @throws QueryException If a source sample cannot be read.
     */
    private function templateIssue(string $key, array $definition, ?Connection $connection): ?string
    {
        if ($this->templates->mode() === 'database' && $connection === null) {
            return filter_var($definition['player_id'] ?? null, FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]) === false ? 'player_id must be a positive TFS player ID.' : null;
        }
        try {
            $definition = $connection === null ? $definition : $this->templates->load($connection, $key, false);
            $this->validateDefinition($definition, $connection);
        } catch (QueryException $exception) {
            throw $exception;
        } catch (JsonException) {
            return 'starter JSON changed during validation; check its syntax and retry.';
        } catch (ValidationException $exception) {
            return 'invalid starting player fields: '.implode(', ', array_keys($exception->errors())).'.';
        } catch (RuntimeException) {
            return 'invalid sample, town, equipment, storage or spells; check this starter definition.';
        }

        return null;
    }

    /**
     * Apply creation constraints without inserts, transactions or account/sample row locks.
     *
     * @throws ValidationException If starting player fields fail the profile rules.
     * @throws RuntimeException If starting town, equipment or extras are invalid.
     * @throws QueryException If the configured town cannot be read.
     */
    private function validateDefinition(array $definition, ?Connection $connection): void
    {
        foreach (['player', 'items', 'storage', 'spells'] as $field) {
            if (isset($definition[$field]) && ! is_array($definition[$field])) {
                throw new RuntimeException('Starter fields must be arrays/objects.');
            }
        }
        foreach ([0, 1] as $sex) {
            $values = $this->profile->playerValues($definition['player'] ?? [], $sex);
        }
        $items = $definition['database_items'] ?? $this->equipment->rows($definition['items'] ?? []);
        if (count($items) > 200) {
            throw new RuntimeException('Too many starter items.');
        }
        $this->equipment->validateGraph($items);
        $this->validateExtras($definition, $connection);
        if ($connection !== null && ! $connection->table('towns')->where('id', $values['town_id'])->exists()) {
            throw new RuntimeException('Configured starting town does not exist.');
        }
    }

    /**
     * Match the writer's storage/spell constraints and check optional source columns only when used.
     *
     * @throws RuntimeException If extras are invalid or their source columns are missing.
     * @throws QueryException If optional source metadata cannot be read.
     */
    private function validateExtras(array $definition, ?Connection $connection): void
    {
        foreach ($definition['storage'] ?? [] as $key => $value) {
            if (! ctype_digit((string) $key) || ! is_int($value)) {
                throw new RuntimeException('Invalid initial storage.');
            }
        }
        foreach ($definition['spells'] ?? [] as $spell) {
            if (! is_string($spell) || mb_strlen($spell) > 255) {
                throw new RuntimeException('Invalid initial spell.');
            }
        }
        if ($connection === null) {
            return;
        }
        $this->assertExtrasSchema($definition, $connection);
    }

    /**
     * Optional tables are required only for starters that actually use them.
     *
     * @throws RuntimeException If required storage/spell columns are missing.
     * @throws QueryException If optional source metadata cannot be read.
     */
    private function assertExtrasSchema(array $definition, Connection $connection): void
    {
        foreach (['storage' => ['key', 'value'], 'spells' => ['name']] as $field => $columns) {
            if (! empty($definition[$field]) && array_diff(['player_id', ...$columns],
                $connection->getSchemaBuilder()->getColumnListing('player_'.$field)) !== []) {
                throw new RuntimeException('Missing starter storage/spell columns.');
            }
        }
    }

    /**
     * Verify the write path's required tables/columns without attempting writes or exposing database error text.
     *
     * @return list<string>
     *
     * @throws QueryException If the runtime login cannot inspect source metadata.
     */
    private function schemaIssues(Connection $connection): array
    {
        $required = [
            'accounts' => ['id', 'name', 'email'],
            'players' => [...array_keys($this->profile->defaults()), 'id', 'name', 'account_id', 'group_id',
                'sex', 'town_id', 'posx', 'posy', 'posz', 'looktype'],
            'towns' => ['id'],
            'account_bans' => ['account_id', 'expires_at'],
            'player_items' => ['player_id', 'pid', 'sid', 'itemtype', 'count', 'attributes'],
        ];
        $issues = [];
        foreach ($required as $table => $columns) {
            $missing = array_diff($columns, $connection->getSchemaBuilder()->getColumnListing($table));
            if ($missing !== []) {
                $issues[] = 'Source schema: missing required '.$table.' columns: '.implode(', ', $missing).'.';

                continue;
            }
            // Metadata visibility alone does not prove SELECT access to the fields used by creation.
            $connection->table($table)->select($columns)->limit(1)->get();
        }

        return $issues;
    }
}
