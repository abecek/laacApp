<?php

declare(strict_types=1);

namespace App\Domain\ItemShop;

enum StripeConnectionStatus
{
    case Ready;
    case InvalidApiKey;
    case ApiUnavailable;
    case WebhookSecretMissing;
}
