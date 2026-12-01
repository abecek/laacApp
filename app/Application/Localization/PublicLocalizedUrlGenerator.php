<?php

declare(strict_types=1);

namespace App\Application\Localization;

use App\Application\GameDriver\GameOnlineConfiguration;
use App\Application\Theme\PublicThemePreview;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Routing\UrlGenerator;
use RuntimeException;

/** @SuppressWarnings("PHPMD.BooleanArgumentFlag") */
final readonly class PublicLocalizedUrlGenerator
{
    public function __construct(
        private PublicLocaleRegistry $locales,
        private UrlGenerator $urls,
        private GameOnlineConfiguration $onlineConfiguration,
        private GuildLocalizedQuery $guildQueries,
        private PublicThemePreview $preview,
    ) {}

    /**
     * Generate a localized equivalent of the current named public route.
     */
    public function forRequest(
        Request $request,
        string $locale,
        array $parameterOverrides = [],
        bool $withPreview = true,
    ): string {
        [$routeName, $parameters] = $this->currentRoute($request);

        return $this->forRoute(
            $routeName,
            [...$parameters, ...$parameterOverrides],
            $locale,
            $this->allowedQuery($request),
            $withPreview,
        );
    }

    /**
     * Generate a path-only localized equivalent of the current named public route.
     */
    public function pathForRequest(Request $request, string $locale, array $parameterOverrides = []): string
    {
        [$routeName, $parameters] = $this->currentRoute($request);

        return $this->pathForRoute(
            $routeName,
            [...$parameters, ...$parameterOverrides],
            $locale,
            $this->allowedQuery($request),
            withPreview: true,
        );
    }

    /**
     * Generate a public-named route with the canonical prefix for a locale.
     *
     * @param  array<int|string, mixed>  $parameters
     * @param  array<string, mixed>  $query
     */
    public function forRoute(
        string $routeName,
        array $parameters,
        string $locale,
        array $query = [],
        bool $withPreview = false,
    ): string {
        $name = $this->targetRouteName($routeName, $locale);
        $parameters = $this->targetParameters($parameters, $query, $locale);

        return $withPreview ? $this->preview->url($name, $parameters) : $this->urls->route($name, $parameters);
    }

    /**
     * Generate a path-only public named route with the canonical prefix for a locale.
     *
     * @param  array<int|string, mixed>  $parameters
     * @param  array<string, mixed>  $query
     */
    public function pathForRoute(
        string $routeName,
        array $parameters,
        string $locale,
        array $query = [],
        bool $withPreview = false,
    ): string {
        $name = $this->targetRouteName($routeName, $locale);
        $parameters = $this->targetParameters($parameters, $query, $locale);

        return $withPreview ? $this->preview->url($name, $parameters, false) : $this->urls->route($name, $parameters, false);
    }

    /**
     * Generate a public route for the active request locale while accepting normal Laravel route parameters.
     */
    public function route(
        string $routeName,
        mixed $parameters = [],
        ?string $locale = null,
        bool $withPreview = true,
    ): string {
        $locale ??= $this->activeLocale();

        return $this->forRoute($routeName, is_array($parameters) ? $parameters : [$parameters], $locale, withPreview: $withPreview);
    }

    /**
     * Generate a path-only public route for the active request locale.
     */
    public function path(string $routeName, mixed $parameters = [], ?string $locale = null): string
    {
        $locale ??= $this->activeLocale();

        return $this->pathForRoute($routeName, is_array($parameters) ? $parameters : [$parameters], $locale, withPreview: true);
    }

    /**
     * Preserve only query parameters that have stable public navigation semantics.
     *
     * @return array<string, int|string>
     */
    private function allowedQuery(Request $request): array
    {
        $query = [];
        $page = $request->query('page');

        if ($this->isPositiveInteger($page)) {
            $query['page'] = (int) $page;
        }

        return [
            ...$query,
            ...$this->characterSearchQuery($request),
            ...$this->characterHighscoreQuery($request),
            ...$this->guildQueries->forRequest($request, $this->requestRouteName($request)),
        ];
    }

    /** @return array<string, string> */
    private function characterSearchQuery(Request $request): array
    {
        if ($this->requestRouteName($request) !== 'characters.index') {
            return [];
        }

        $query = [];
        $characterQuery = $request->query('q');

        if (is_string($characterQuery) && mb_strlen($characterQuery) <= 64) {
            $query['q'] = $characterQuery;
        }

        return $query;
    }

    /** @return array<string, int|string> */
    private function characterHighscoreQuery(Request $request): array
    {
        if (! in_array($this->requestRouteName($request), ['characters.highscores', 'characters.online'], true)) {
            return [];
        }

        $query = [];
        $vocation = $request->query('vocation');
        $perPage = $request->query('per_page');
        $online = $this->requestRouteName($request) === 'characters.online';
        $query = $online ? [] : $this->highscoreCategoryQuery($request);
        $sizes = $online ? $this->onlineConfiguration->pageSizeOptions() : [25, 50, 100];

        if (! $online && is_string($vocation) && preg_match('/^[a-zA-Z0-9._-]{1,64}$/', $vocation) === 1) {
            $query['vocation'] = $vocation;
        }

        if ($this->isPositiveInteger($perPage) && in_array((int) $perPage, $sizes, true)) {
            $query['per_page'] = (int) $perPage;
        }

        return $query;
    }

    /** @return array<string, string> */
    private function highscoreCategoryQuery(Request $request): array
    {
        $category = $request->query('category');

        return is_string($category) && preg_match('/^[a-z][a-z0-9_]{0,63}$/', $category) === 1
            ? ['category' => $category] : [];
    }

    private function requestRouteName(Request $request): ?string
    {
        $route = $request->route();
        $routeName = $route instanceof Route ? $route->getName() : null;

        return public_route_base_name($routeName);
    }

    private function isPositiveInteger(mixed $value): bool
    {
        return is_scalar($value)
            && filter_var($value, FILTER_VALIDATE_INT) !== false
            && (int) $value >= 1;
    }

    /**
     * Extract the base name and non-locale parameters from the current route.
     *
     * @return array{string, array<int|string, mixed>}
     */
    private function currentRoute(Request $request): array
    {
        $route = $request->route();

        if (! $route instanceof Route || $route->getName() === null) {
            throw new RuntimeException('A named public route is required to generate a localized URL.');
        }

        $parameters = $route->parameters();
        unset($parameters['locale'], $parameters[PublicThemePreview::PARAMETER]);

        return [public_route_base_name($route->getName()) ?? $route->getName(), $parameters];
    }

    private function targetRouteName(string $routeName, string $locale): string
    {
        $this->assertSupported($locale);

        return $this->locales->isDefault($locale) ? $routeName : "localized.{$routeName}";
    }

    /**
     * @param  array<int|string, mixed>  $parameters
     * @param  array<string, mixed>  $query
     * @return array<int|string, mixed>
     */
    private function targetParameters(array $parameters, array $query, string $locale): array
    {
        unset($parameters['locale'], $parameters[PublicThemePreview::PARAMETER]);

        return $this->locales->isDefault($locale)
            ? [...$parameters, ...$query]
            : ['locale' => $locale, ...$parameters, ...$query];
    }

    private function assertSupported(string $locale): void
    {
        if (! $this->locales->supports($locale)) {
            throw new RuntimeException("Cannot generate a URL for unsupported locale [{$locale}].");
        }
    }

    private function activeLocale(): string
    {
        $applicationLocale = app()->getLocale();

        if ($this->locales->supports($applicationLocale)) {
            return $applicationLocale;
        }

        return $this->locales->default();
    }
}
