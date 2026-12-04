<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Naming;

use Illuminate\Contracts\Config\Repository;
use InvalidArgumentException;

final readonly class CharacterNameConfiguration
{
    public function __construct(private Repository $config) {}

    /** Trim ordinary edge spaces only; controls and invisible Unicode whitespace must still fail validation. */
    public function normalize(string $name): string
    {
        return trim($name, ' ');
    }

    /**
     * Generate the same bounded ASCII pattern for PHP and HTML; no independent frontend rule constants.
     *
     * @return array{minimum: int, maximum: int, pattern: string, message: string}
     *
     * @throws InvalidArgumentException If configured lengths cannot form a name supported by the read model.
     */
    public function constraints(): array
    {
        $minimum = $this->length('name_minimum_letters');
        $maximum = $this->length('name_maximum_length');
        if ($minimum > $maximum || $maximum < 3) {
            throw new InvalidArgumentException('Character name lengths are inconsistent.');
        }
        $pattern = '(?=.{'.$minimum.','.$maximum.'}$)(?=(?:[A-Za-z] ?){'.$minimum.'})'
            .'[A-Za-z]{3,}(?: [A-Za-z]{3,}){0,4}';
        $fragments = $this->forbiddenFragments();
        if ($fragments !== []) {
            // HTML pattern has no case-insensitive flag; explicit ASCII pairs preserve PHP/browser parity.
            $blocked = array_map($this->fragmentPattern(...), $fragments);
            $pattern = '(?!.*(?:'.implode('|', $blocked).'))'.$pattern;
        }

        $message = __('Use at least :minimum letters (A–Z), at most :maximum characters, '
            .'and up to 4 single spaces. Each word must have at least 3 letters.', [
                'minimum' => $minimum, 'maximum' => $maximum,
            ]);
        if ($fragments !== []) {
            $message .= ' '.__('Names cannot contain reserved terms.');
        }

        return ['minimum' => $minimum, 'maximum' => $maximum, 'pattern' => $pattern, 'message' => $message];
    }

    /**
     * Report reserved substrings without exposing the operator's entire list to public validation messages.
     *
     * @throws InvalidArgumentException If the configured fragment list is malformed.
     */
    public function isForbidden(string $name): bool
    {
        $name = strtolower($name);
        foreach ($this->forbiddenFragments() as $fragment) {
            if (str_contains($name, $fragment)) {
                return true;
            }
        }

        return false;
    }

    /** Expand already validated ASCII letters into case pairs understood by PHP and HTML patterns. */
    private function fragmentPattern(string $fragment): string
    {
        return implode('', array_map(static fn (string $letter): string => $letter === ' '
            ? ' ' : '['.$letter.strtoupper($letter).']', str_split($fragment)));
    }

    /**
     * Keep future storage changes behind this service; current values use environment-backed Laravel config.
     *
     * @return list<string>
     *
     * @throws InvalidArgumentException If entries are empty, excessive or cannot occur in an ASCII player name.
     */
    private function forbiddenFragments(): array
    {
        $fragments = $this->config->get('game-character-creation.name_forbidden_fragments', []);
        if (! is_array($fragments) || ! array_is_list($fragments) || count($fragments) > 100) {
            throw new InvalidArgumentException('Character name forbidden fragments '
                .'must be a list of at most 100 terms.');
        }
        foreach ($fragments as $fragment) {
            if (! is_string($fragment) || strlen($fragment) > 64
                || preg_match('/^[A-Za-z]+(?: [A-Za-z]+)*$/D', $fragment) !== 1) {
                throw new InvalidArgumentException('Forbidden name fragments '
                    .'must contain ASCII letters/single spaces.');
            }
        }

        return array_map(strtolower(...), $fragments);
    }

    /**
     * Reject invalid config rather than silently substitute a permissive length.
     *
     * @throws InvalidArgumentException If a length is outside the supported 1–255 range.
     */
    private function length(string $key): int
    {
        $value = filter_var($this->config->get('game-character-creation.'.$key), FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => 255]]);
        if (! is_int($value)) {
            throw new InvalidArgumentException('game-character-creation.'.$key.' must be an integer from 1 to 255.');
        }

        return $value;
    }
}
