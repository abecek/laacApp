<?php

declare(strict_types=1);

namespace App\Application\Content\Exceptions;

use App\Domain\Content\PublicPostType;
use RuntimeException;

final class PublicPostNotFoundException extends RuntimeException
{
    /**
     * Create an exception for a public post that should not be exposed through public routes.
     *
     * The message is intended for internal debugging/logging. The HTTP layer should map this
     * exception to a neutral 404 response message.
     */
    public function __construct(PublicPostType $postType, string $slug)
    {
        parent::__construct(sprintf(
            'Published %s post [%s] was not found.',
            $postType->value,
            $slug,
        ));
    }
}
