<?php

declare(strict_types=1);

namespace App\Application\Logging\Abstracts;

use App\Support\Correlation\CorrelationContext;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Log\LogManager;
use Illuminate\Support\Str;

abstract class DomainActivityLogger
{
    /**
     * Shared logger foundation for domain-specific file loggers.
     */
    public function __construct(
        private readonly LogManager $logs,
        private readonly CorrelationContext $correlationContext,
        private readonly AuthFactory $authFactory,
    ) {}

    /**
     * Return the Laravel logging channel used by the concrete domain logger.
     */
    abstract protected function channelName(): string;

    /**
     * Return the standardized logger name used in the required log prefix.
     */
    abstract protected function loggerName(): string;

    /**
     * Write an info-level domain activity event with a standardized operational prefix.
     *
     * @param  array<string, mixed>  $context
     */
    protected function info(string $eventName, array $context = []): void
    {
        $prefixIdentifiers = $this->prefixIdentifiers($context);
        $structuredContext = $this->structuredContext($eventName, $context, $prefixIdentifiers);

        $this->logs->channel($this->channelName())->info(
            sprintf('%s[%s]: %s', $this->loggerName(), $this->formatPrefix($prefixIdentifiers), $eventName),
            $structuredContext,
        );
    }

    /**
     * Write a warning-level domain activity event with the standardized operational prefix.
     *
     * @param  array<string, mixed>  $context
     */
    protected function warning(string $eventName, array $context = []): void
    {
        $prefixIdentifiers = $this->prefixIdentifiers($context);
        $structuredContext = $this->structuredContext($eventName, $context, $prefixIdentifiers);

        $this->logs->channel($this->channelName())->warning(
            sprintf('%s[%s]: %s', $this->loggerName(), $this->formatPrefix($prefixIdentifiers), $eventName),
            $structuredContext,
        );
    }

    /**
     * Write an error-level domain activity event with the same operational prefix as normal activity logs.
     *
     * @param  array<string, mixed>  $context
     */
    protected function error(string $eventName, array $context = []): void
    {
        $prefixIdentifiers = $this->prefixIdentifiers($context);
        $structuredContext = $this->structuredContext($eventName, $context, $prefixIdentifiers);

        $this->logs->channel($this->channelName())->error(
            sprintf('%s[%s]: %s', $this->loggerName(), $this->formatPrefix($prefixIdentifiers), $eventName),
            $structuredContext,
        );
    }

    /**
     * Hash user-supplied identifiers before logging rejected or neutral account lookups.
     */
    protected function hashIdentifier(string $identifier): string
    {
        return hash('sha256', strtolower(trim($identifier)));
    }

    /**
     * Resolve the current authenticated user ID without coupling domain loggers to HTTP classes.
     */
    protected function authenticatedUserIdForPrefix(): int|string|null
    {
        $user = $this->authFactory->guard()->user();

        if ($user === null) {
            return null;
        }

        $userId = $user->getAuthIdentifier();

        if (! is_scalar($userId)) {
            return null;
        }

        return $userId;
    }

    /**
     * Build required prefix identifiers and add scalar domain identifiers when present.
     *
     * @param  array<string, mixed>  $context
     * @return array<string, scalar|null>
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    private function prefixIdentifiers(array $context): array
    {
        $identifiers = [
            'pid' => getmypid() ?: null,
            'correlationId' => $this->correlationContext->correlationId() ?? (string) Str::ulid(),
        ];

        $userId = $this->authenticatedUserIdForPrefix() ?? $this->scalarContextValue($context, 'userId');

        if ($userId !== null) {
            $identifiers['userId'] = $userId;
        }

        foreach ($context as $contextKey => $contextValue) {
            if ($this->shouldPromoteToPrefix($contextKey) && is_scalar($contextValue)) {
                $identifiers[$contextKey] = $contextValue;
            }
        }

        return $identifiers;
    }

    /**
     * Keep identifier-like values in the prefix and leave remaining values as structured context.
     *
     * @param  array<string, mixed>  $context
     * @param  array<string, scalar|null>  $prefixIdentifiers
     * @return array<string, mixed>
     */
    private function structuredContext(string $eventName, array $context, array $prefixIdentifiers): array
    {
        $structuredContext = [
            'event' => $eventName,
            ...$context,
        ];

        foreach (array_keys($prefixIdentifiers) as $identifierKey) {
            unset($structuredContext[$identifierKey]);
        }

        return $structuredContext;
    }

    /**
     * Format prefix identifiers according to the project logging convention.
     *
     * @param  array<string, scalar|null>  $prefixIdentifiers
     */
    private function formatPrefix(array $prefixIdentifiers): string
    {
        $formattedPairs = [];

        foreach ($prefixIdentifiers as $identifierName => $identifierValue) {
            $formattedPairs[] = sprintf('%s: %s', $identifierName, $identifierValue ?? 'null');
        }

        return implode(', ', $formattedPairs);
    }

    /**
     * Read a scalar value from context when it can safely be promoted to the prefix.
     *
     * @param  array<string, mixed>  $context
     */
    private function scalarContextValue(array $context, string $contextKey): int|string|float|bool|null
    {
        $contextValue = $context[$contextKey] ?? null;

        if (! is_scalar($contextValue)) {
            return null;
        }

        return $contextValue;
    }

    /**
     * Promote scalar identifier-like fields to the prefix while leaving descriptive data in JSON context.
     */
    private function shouldPromoteToPrefix(string $contextKey): bool
    {
        if (in_array($contextKey, ['pid', 'correlationId'], true)) {
            return false;
        }

        return str_ends_with($contextKey, 'Id');
    }
}
