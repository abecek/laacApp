<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver;

use App\Application\GameDriver\Data\GameCharacterTemplateData;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use JsonException;
use RuntimeException;

readonly class TfsCharacterTemplates
{
    public function __construct(private array $settings) {}

    public function mode(): string
    {
        return is_string($this->settings['mode'] ?? null) ? $this->settings['mode'] : 'invalid';
    }

    /**
     * Expose presentation only, in operator-defined order, for both JSON and database sample modes.
     *
     * @return array<string, GameCharacterTemplateData>
     *
     * @throws JsonException If the private JSON document cannot be parsed.
     * @throws RuntimeException If starter definitions or presentation are invalid.
     */
    public function choices(): array
    {
        return array_map($this->presentation(...), $this->definitions());
    }

    /**
     * @return array<string, array<string, mixed>>
     *
     * @throws JsonException|RuntimeException If configuration is unsafe.
     */
    public function definitions(): array
    {
        $definitions = match ($this->settings['mode'] ?? '') {
            'database' => $this->settings['database_templates'] ?? [],
            'json' => $this->jsonDefinitions(),
            default => throw new RuntimeException('Unsupported character template source.'),
        };
        if (! is_array($definitions) || count($definitions) > 100) {
            throw new RuntimeException('Invalid character template catalog.');
        }
        foreach ($definitions as $key => $definition) {
            if (! is_string($key) || ! preg_match('/^[a-z0-9_-]{1,64}$/D', $key)
                || ! is_array($definition) || ! is_string($definition['label'] ?? null)
                || mb_strlen($definition['label']) > 100) {
                throw new RuntimeException('Invalid character template definition.');
            }
            $this->presentation($definition);
        }

        return $definitions;
    }

    /**
     * Resolve approved IDs; creation locks samples, while diagnostics explicitly request a lock-free read.
     * Locking stays the default to preserve the write path's existing snapshot semantics.
     *
     * @throws RuntimeException|JsonException If the requested template is unavailable.
     * @throws QueryException If the source sample/equipment cannot be read consistently.
     *
     * @SuppressWarnings("PHPMD.BooleanArgumentFlag")
     */
    public function load(Connection $connection, string $key, bool $lockSample = true): array
    {
        $definition = $this->definitions()[$key] ?? null;
        if ($definition === null) {
            throw new RuntimeException('Character template is unavailable.');
        }
        if (($this->settings['mode'] ?? '') !== 'database') {
            return $definition;
        }
        $id = filter_var($definition['player_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $query = $connection->table('players')->where('id', $id);
        if ($lockSample) {
            $query->lockForUpdate();
        }
        $sample = $id === false ? null : $query->first();
        if ($sample === null) {
            throw new RuntimeException('Configured sample character does not exist.');
        }
        $items = $connection->table('player_items')->where('player_id', $id)->limit(201)->get()
            ->map(fn ($row) => (array) $row)->all();
        $storageKeys = $this->settings['copy_storage_keys'] ?? [];
        $storage = $storageKeys === [] ? [] : $connection->table('player_storage')->where('player_id', $id)
            ->whereIn('key', $storageKeys)->pluck('value', 'key')->all();
        $spells = ($this->settings['copy_spells'] ?? false)
            ? $connection->table('player_spells')->where('player_id', $id)->pluck('name')->all() : [];

        return ['player' => $this->sampleValues($connection, $sample), 'database_items' => $items, 'storage' => $storage, 'spells' => $spells];
    }

    /**
     * Profiles with normalized skill tables use this connection to read the rest of the sample.
     *
     * @SuppressWarnings("PHPMD.UnusedFormalParameter")
     */
    protected function sampleValues(Connection $connection, object $sample): array
    {
        return (array) $sample;
    }

    /**
     * Validate optional metadata at the same boundary used by diagnostics and creation.
     *
     * @throws RuntimeException If configured description/image metadata is invalid.
     */
    private function presentation(array $definition): GameCharacterTemplateData
    {
        foreach (['description', 'img_src'] as $field) {
            if (isset($definition[$field]) && ! is_string($definition[$field])) {
                throw new RuntimeException('Invalid starter presentation metadata.');
            }
        }
        if (isset($definition['img_src_by_sex']) && ! is_array($definition['img_src_by_sex'])) {
            throw new RuntimeException('Starter sex-specific images must be a map.');
        }

        return new GameCharacterTemplateData($definition['label'], $definition['description'] ?? null,
            $definition['img_src'] ?? null, $definition['img_src_by_sex'] ?? []);
    }

    /**
     * Read only the configured private file, never a path supplied by the form.
     *
     * @throws JsonException If JSON syntax/depth is invalid.
     * @throws RuntimeException If the version/structure is unsupported.
     */
    private function jsonDefinitions(): array
    {
        $path = $this->settings['json_path'] ?? '';
        if (! is_string($path) || ! is_file($path) || ! is_readable($path) || filesize($path) > 1_048_576) {
            return [];
        }
        $document = json_decode((string) file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
        if (! is_array($document) || ($document['version'] ?? null) !== 1
            || ! is_array($document['templates'] ?? null)) {
            throw new RuntimeException('Unsupported character template version or structure.');
        }

        return $document['templates'];
    }
}
