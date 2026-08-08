<?php

declare(strict_types=1);

namespace App\Domain\GameAccount;

final readonly class GameAccountBatchData
{
    /**
     * One bounded page of engine accounts plus its continuation state.
     *
     * A driver must return a new cursor while more accounts remain and a terminal batch when the
     * enumeration is finished, so an import can never loop forever or silently truncate the server.
     *
     * @param  list<GameAccountImportRecordData>  $accounts
     */
    public function __construct(
        public array $accounts,
        public ?GameAccountCursorData $nextCursor,
        public bool $complete,
    ) {}
}
