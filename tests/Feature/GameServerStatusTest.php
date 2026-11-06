<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameDriver\GameServerStatus;
use App\Domain\GameDriver\Contracts\GameServerStatusProbeInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class GameServerStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_header_uses_only_cached_status_and_stays_neutral_when_it_expires(): void
    {
        config(['game-server-status.host' => 'tfs.test', 'game-server-status.port' => 7171]);
        $probe = $this->createMock(GameServerStatusProbeInterface::class);
        $probe->expects($this->exactly(2))->method('responds')->with('tfs.test', 7171)
            ->willReturnOnConsecutiveCalls(true, false);
        $this->app->instance(GameServerStatusProbeInterface::class, $probe);

        $this->get('/')->assertOk()->assertSee('title="Game server status unknown"', false);
        $this->artisan('game:server:check-status')->assertSuccessful();
        $this->get('/')->assertOk()->assertSee('title="Game server is responding"', false)
            ->assertSee('border-emerald-400/60 bg-emerald-950 text-emerald-200')
            ->assertSee('Players online: —');

        $this->artisan('game:server:check-status')->assertFailed();
        $this->get('/pl')->assertOk()->assertSee('title="Serwer gry nie odpowiada"', false)
            ->assertSee('border-red-400/60 bg-red-950 text-red-200')
            ->assertSee('Gracze online: —');

        $this->travel(181)->seconds();
        $this->get('/')->assertOk()->assertSee('title="Game server status unknown"', false)
            ->assertSee('border-stone-500/60 bg-stone-950 text-stone-300');
    }

    public function test_disabled_or_invalid_status_monitor_never_probes_or_breaks_the_header(): void
    {
        config(['game-server-status.host' => '']);
        $probe = $this->createMock(GameServerStatusProbeInterface::class);
        $probe->expects($this->never())->method('responds');
        $this->app->instance(GameServerStatusProbeInterface::class, $probe);

        $this->assertNull(app(GameServerStatus::class)->refresh());
        config(['game-server-status.host' => 'https://tfs.test']);
        $this->artisan('game:server:check-status')->assertExitCode(2);
        $this->get('/')->assertOk()->assertSee('title="Game server status unknown"', false);
    }
}
