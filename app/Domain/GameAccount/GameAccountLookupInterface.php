<?php

declare(strict_types=1);

namespace App\Domain\GameAccount;

interface GameAccountLookupInterface
{
    public function findGameAccountByExternalId(string $externalAccountId): ?GameAccountRecordData;

    public function findGameAccountByNickname(string $nickname): ?GameAccountRecordData;
}
