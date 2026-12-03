<?php

declare(strict_types=1);

namespace App\Domain\ItemShop;

enum GatewayDisputeStatus
{
    case Open;
    case Lost;
    case Won;
}
