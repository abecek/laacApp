<?php

declare(strict_types=1);

namespace App\Domain\Consent;

enum AgreementRequirement: string
{
    case Required = 'required';
    case Optional = 'optional';
}
