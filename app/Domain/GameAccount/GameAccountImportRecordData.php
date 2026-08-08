<?php

declare(strict_types=1);

namespace App\Domain\GameAccount;

final readonly class GameAccountImportRecordData
{
    /**
     * Carry one engine account observed during an import sweep.
     *
     * This is deliberately separate from GameAccountRecordData, which serves lookup and
     * reconciliation: an importable account may legitimately have no contact address, and only the
     * import path needs a privilege signal. The driver reports the address verbatim, because
     * normalization and duplicate detection are core responsibilities.
     *
     * @param  bool  $privileged  Neutral flag; the driver profile decides which engine column and
     *                            threshold mean "administrative or technical", so core never learns
     *                            engine column names.
     */
    public function __construct(
        public string $externalAccountId,
        public string $nickname,
        public ?string $email,
        public bool $privileged,
    ) {}
}
