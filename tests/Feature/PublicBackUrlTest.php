<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Theme\ResolvePublicBackUrl;
use App\Models\User;
use Illuminate\Http\Request;
use Tests\TestCase;

class PublicBackUrlTest extends TestCase
{
    public function test_back_preserves_local_filters_and_rejects_external_self_and_invalid_targets(): void
    {
        $request = Request::create(route('guilds.show', ['guildId' => 1]));
        $fallback = route('guilds.index');
        $resolver = app(ResolvePublicBackUrl::class);
        $filtered = route('guilds.index', ['page' => 3, 'q' => 'Knights']);
        $request->headers->set('referer', $filtered);
        $this->assertSame($filtered, $resolver->resolve($request, $fallback));
        foreach (['https://evil.test/guilds', 'javascript://laac.test/guilds',
            'https://laac.test:444/guilds', $request->fullUrl(),
            url('/not-a-laac-route'), route('logout.method-not-allowed')] as $target) {
            $request->headers->set('referer', $target);
            $this->assertSame($fallback, $resolver->resolve($request, $fallback));
        }
    }

    public function test_back_respects_current_authentication_instead_of_the_previous_pages_state(): void
    {
        $request = Request::create(route('guilds.show', ['guildId' => 1]));
        $fallback = route('guilds.index');
        $resolver = app(ResolvePublicBackUrl::class);
        $request->headers->set('referer', route('account.dashboard'));
        $request->setUserResolver(fn () => null);
        $this->assertSame($fallback, $resolver->resolve($request, $fallback));
        $request->setUserResolver(fn () => User::factory()->make());
        $this->assertSame(route('account.dashboard'), $resolver->resolve($request, $fallback));
        $request->headers->set('referer', route('login.show'));
        $this->assertSame($fallback, $resolver->resolve($request, $fallback));
        $request->setUserResolver(fn () => null);
        $this->assertSame(route('login.show'), $resolver->resolve($request, $fallback));
    }
}
