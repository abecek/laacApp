<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver;

use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Domain\GameDriver\GameDriverFailureCategory;
use DOMDocument;
use DOMElement;

/** Load the server-owned vocation labels without exposing its XML through the public filesystem. */
final class TfsVocationCatalog
{
    private const int MAXIMUM_BYTES = 1_048_576;

    /** @var array<string, TfsVocationDefinition>|null */
    private ?array $definitions = null;

    /** @var array<int, int> */
    private array $promotions = [];

    public function __construct(private readonly string $path) {}

    public function nameFor(string $vocationKey): string
    {
        return $this->definitionFor($vocationKey)->name;
    }

    /** Resolve one source vocation together with its transitive XML-declared root. */
    public function definitionFor(string $vocationKey): TfsVocationDefinition
    {
        $definition = $this->definitions()[$vocationKey] ?? null;

        if (! $definition instanceof TfsVocationDefinition) {
            $this->invalidCatalog('The TFS vocation XML does not define a vocation used by a character.');
        }

        return $definition;
    }

    /** Parse and validate the catalog once per resolved driver instance. */
    public function ensureIsValid(): void
    {
        $this->definitions();
    }

    /** @return list<string> */
    public function sourceKeys(): array
    {
        return array_map(strval(...), array_keys($this->definitions()));
    }

    /** @return array<string, TfsVocationDefinition> */
    private function definitions(): array
    {
        if ($this->definitions !== null) {
            return $this->definitions;
        }

        $root = $this->root($this->contents());
        $mappings = [];

        foreach ($root->getElementsByTagName('vocation') as $vocation) {
            $this->addMapping($mappings, $vocation);
        }

        if ($mappings === []) {
            $this->invalidCatalog('The private TFS vocation XML contains no vocation mappings.');
        }

        $definitions = [];

        foreach ($mappings as $key => $mapping) {
            if ($mapping['from'] !== (string) $key) {
                $parent = (int) $mapping['from'];
                $this->promotions[$parent] = min((int) $key, $this->promotions[$parent] ?? PHP_INT_MAX);
            }
            $normalizedKey = (string) $key;
            $groupKey = $this->groupKey($normalizedKey, $mappings);
            $definitions[$normalizedKey] = new TfsVocationDefinition(
                $normalizedKey,
                $mapping['name'],
                $groupKey,
                $mappings[$groupKey]['name'],
            );
        }

        return $this->definitions = $definitions;
    }

    /** Legacy TFS follows the first promoted vocation in its ordered vocation map at each step. */
    public function promotedKey(int $base, int $level): int
    {
        $this->definitions();
        while ($level-- > 0 && isset($this->promotions[$base])) {
            $base = $this->promotions[$base];
        }

        return $base;
    }

    private function contents(): string
    {
        $xml = is_file($this->path) ? file_get_contents($this->path) : false;

        if (! is_string($xml) || $xml === '' || strlen($xml) > self::MAXIMUM_BYTES) {
            $this->invalidCatalog('The private TFS vocation XML is missing or exceeds the size limit.');
        }

        return $xml;
    }

    private function root(string $xml): DOMElement
    {
        if (preg_match('/<!DOCTYPE/i', $xml) === 1) {
            $this->invalidCatalog('The private TFS vocation XML must not contain a document type declaration.');
        }

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);

        try {
            $loaded = $document->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS | LIBXML_COMPACT);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        $root = $document->documentElement;

        if (! $loaded
            || ! $root instanceof DOMElement
            || $root->tagName !== 'vocations'
        ) {
            $this->invalidCatalog('The private TFS vocation XML is malformed.');
        }

        return $root;
    }

    /** @param array<string, array{name: string, from: string}> $mappings */
    private function addMapping(array &$mappings, DOMElement $vocation): void
    {
        $id = trim($vocation->getAttribute('id'));
        $name = trim($vocation->getAttribute('name'));
        $from = trim($vocation->getAttribute('fromvoc'));

        if (! $this->validId($id)
            || ! $this->validId($from)
            || ! $this->validName($name)
            || isset($mappings[$id])
        ) {
            $this->invalidCatalog('The private TFS vocation XML contains an invalid or duplicate mapping.');
        }

        $mappings[$id] = ['name' => $name, 'from' => $from];
    }

    /**
     * Follow arbitrary promotion chains to a self-referencing root and reject dangling references or cycles.
     *
     * @param  array<string, array{name: string, from: string}>  $mappings
     */
    private function groupKey(string $key, array $mappings): string
    {
        $visited = [];
        $current = $key;

        while (true) {
            $mapping = $mappings[$current] ?? null;

            if (! is_array($mapping)) {
                $this->invalidCatalog('The private TFS vocation XML contains an undefined fromvoc reference.');
            }

            if (isset($visited[$current])) {
                $this->invalidCatalog('The private TFS vocation XML contains a cyclic fromvoc relationship.');
            }

            $visited[$current] = true;
            $parent = $mapping['from'];

            if ($parent === $current) {
                return $current;
            }

            $current = $parent;
        }
    }

    private function validId(string $id): bool
    {
        return preg_match('/^(0|[1-9][0-9]{0,9})$/', $id) === 1;
    }

    private function validName(string $name): bool
    {
        return $name !== ''
            && mb_strlen($name) <= 255
            && preg_match('/[\x00-\x1F\x7F]/', $name) !== 1;
    }

    private function invalidCatalog(string $message): never
    {
        throw new GameDriverOperationException(GameDriverFailureCategory::ConfigurationInvalid, $message);
    }
}
