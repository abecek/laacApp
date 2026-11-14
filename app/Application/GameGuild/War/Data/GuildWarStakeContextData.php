<?php

declare(strict_types=1);

namespace App\Application\GameGuild\War\Data;

final readonly class GuildWarStakeContextData
{
    /**
     * Providers must persist idempotent receipts by operationKey; never infer a refund from a network timeout.
     * Both source identities and the immutable terms are supplied for future bilateral escrow authorization.
     *
     * @param  array<string, mixed>  $identities
     * @param  array<string, mixed>  $terms
     */
    public function __construct(
        public int $agreementId,
        public string $operationKey,
        public array $identities,
        public array $terms,
    ) {}
}
