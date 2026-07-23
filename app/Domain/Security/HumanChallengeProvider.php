<?php

declare(strict_types=1);

namespace App\Domain\Security;

enum HumanChallengeProvider: string
{
    case Disabled = 'disabled';
    case Turnstile = 'turnstile';
    case Captcha = 'captcha';
}
