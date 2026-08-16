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
    public const string DEFAULT_RELATIVE_PATH = 'game-drivers/tfs/nekiro-1.5-8.6/vocations.xml';

    private const int MAXIMUM_BYTES = 1_048_576;

    /** @var array<string, string>|null */
    private ?array $names = null;

    public function __construct(private readonly ?string $path = null) {}

    public function nameFor(string $vocationKey): string
    {
        $name = $this->names()[$vocationKey] ?? null;

        if ($name === null) {
            throw new GameDriverOperationException(
                GameDriverFailureCategory::ConfigurationInvalid,
                'The TFS vocation XML does not define a vocation used by a character.',
            );
        }

        return $name;
    }

    /** Parse and validate the catalog once per resolved driver instance. */
    public function ensureIsValid(): void
    {
        $this->names();
    }

    /** @return array<string, string> */
    private function names(): array
    {
        if ($this->names !== null) {
            return $this->names;
        }

        $root = $this->root($this->contents());
        $names = [];

        foreach ($root->getElementsByTagName('vocation') as $vocation) {
            $this->addMapping($names, $vocation);
        }

        if ($names === []) {
            $this->invalidCatalog('The private TFS vocation XML contains no vocation mappings.');
        }

        return $this->names = $names;
    }

    private function contents(): string
    {
        $path = $this->path ?? storage_path('app/private/'.self::DEFAULT_RELATIVE_PATH);
        $xml = is_file($path) ? file_get_contents($path) : false;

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

    /** @param array<string, string> $names */
    private function addMapping(array &$names, DOMElement $vocation): void
    {
        $id = trim($vocation->getAttribute('id'));
        $name = trim($vocation->getAttribute('name'));

        if (! $this->validId($id)
            || ! $this->validName($name)
            || isset($names[$id])
        ) {
            $this->invalidCatalog('The private TFS vocation XML contains an invalid or duplicate mapping.');
        }

        $names[$id] = $name;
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
