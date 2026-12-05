<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Profiles\Nekiro;

use App\Application\ItemShop\Contracts\StandaloneParcelProviderInterface;
use App\Application\ItemShop\Contracts\StandaloneParcelTransportInterface;
use App\Domain\GameDriver\GameDriverCapability;
use Laac\TfsGameDriver\ItemShop\TfsParcelMailbox;
use Laac\TfsGameDriver\Profiles\Modern\ModernTfsGameDriver;

final readonly class NekiroTfsGameDriver extends ModernTfsGameDriver implements StandaloneParcelProviderInterface
{
    public function standaloneParcelTransport(): StandaloneParcelTransportInterface
    {
        return new TfsParcelMailbox($this->runtimeConnection());
    }

    protected function additionalCapabilities(): array
    {
        return [GameDriverCapability::StandaloneParcelDelivery];
    }
}
