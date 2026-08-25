<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver;

/** Resolve and validate the public vocation representation owned by one TFS profile. */
interface TfsPublicVocationPolicyInterface
{
    public function presentationFor(string $sourceKey): TfsVocationDefinition;

    public function ensureIsValid(): void;
}
