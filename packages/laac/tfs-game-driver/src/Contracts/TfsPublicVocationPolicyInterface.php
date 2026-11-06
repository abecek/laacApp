<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Contracts;

use App\Application\GameDriver\Contracts\GameVocationCatalogInterface;
use Laac\TfsGameDriver\TfsVocationDefinition;

/** Resolve and validate the public vocation representation owned by one TFS profile. */
interface TfsPublicVocationPolicyInterface extends GameVocationCatalogInterface
{
    public function presentationFor(string $sourceKey): TfsVocationDefinition;

    public function ensureIsValid(): void;
}
