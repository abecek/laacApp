<?php

declare(strict_types=1);

namespace App\Domain\Consent;

enum AgreementStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';
}
