<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Contracts;

interface TfsAccountVisibilityProfileInterface
{
    public function accountTypeColumn(): string;

    public function publicAccountType(int $type): bool;
}
