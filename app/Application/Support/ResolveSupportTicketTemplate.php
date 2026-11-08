<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Application\Support\Contracts\SupportTicketTemplateInterface;
use App\Application\Support\Data\SupportTicketTemplateData;
use App\Models\User;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\QueryException;
use LogicException;

final readonly class ResolveSupportTicketTemplate
{
    public function __construct(private Repository $config, private Container $container) {}

    /**
     * Resolve only registered keys and bounded scalar context; template implementations enforce record ownership.
     *
     * @throws BindingResolutionException If a registered template cannot be constructed.
     * @throws LogicException If a registered template violates the contract.
     * @throws QueryException If the selected template's context cannot be read.
     */
    public function forUser(User $user, mixed $key, mixed $context): ?SupportTicketTemplateData
    {
        if (! is_string($key) || ! is_string($context) || strlen($context) > 128) {
            return null;
        }

        $templates = $this->config->get('support-ticket-templates', []);
        $class = is_array($templates) ? ($templates[$key] ?? null) : null;
        if (! is_string($class)) {
            return null;
        }

        $template = $this->container->make($class);
        if (! $template instanceof SupportTicketTemplateInterface) {
            throw new LogicException('Support ticket templates must implement SupportTicketTemplateInterface.');
        }

        return $template->forUser($user, $context);
    }
}
