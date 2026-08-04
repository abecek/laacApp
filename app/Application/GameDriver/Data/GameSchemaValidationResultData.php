<?php

declare(strict_types=1);

namespace App\Application\GameDriver\Data;

use InvalidArgumentException;

final readonly class GameSchemaValidationResultData
{
    /**
     * Return only operator-safe compatibility codes; raw schema and SQL details stay inside the driver.
     *
     * @param  list<string>  $issueCodes
     */
    public function __construct(
        public bool $compatible,
        public string $profile,
        public ?string $fingerprint,
        public array $issueCodes = [],
    ) {
        if (preg_match('/^[a-z0-9][a-z0-9._-]{0,63}$/', $this->profile) !== 1) {
            throw new InvalidArgumentException('A schema result must contain a safe driver profile.');
        }

        if (
            $this->fingerprint !== null
            && preg_match('/^[A-Za-z0-9._:-]{1,128}$/', $this->fingerprint) !== 1
        ) {
            throw new InvalidArgumentException('A schema fingerprint must be a bounded opaque identifier.');
        }

        if (count($this->issueCodes) > 64 || count($this->issueCodes) !== count(array_unique($this->issueCodes))) {
            throw new InvalidArgumentException('A schema result must contain at most 64 unique issue codes.');
        }

        foreach ($this->issueCodes as $issueCode) {
            if (preg_match('/^[a-z0-9._-]{1,64}$/', $issueCode) !== 1) {
                throw new InvalidArgumentException('A schema result contains an unsafe issue code.');
            }
        }
    }
}
