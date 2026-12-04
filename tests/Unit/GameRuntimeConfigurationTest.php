<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Application\GameBan\GameBanConfiguration;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class GameRuntimeConfigurationTest extends TestCase
{
    public function test_shipped_config_fallbacks_enable_runtime_features_without_enabling_the_transport(): void
    {
        // Load the real config helpers in a subprocess without booting Laravel or inheriting test flags.
        $script = <<<'PHP'
            require $argv[1];

            Illuminate\Support\Env::disablePutenv();
            $_ENV = [];
            $_SERVER = [];

            echo json_encode([require $argv[2], require $argv[3], require $argv[4]], JSON_THROW_ON_ERROR);
            PHP;
        $process = new Process([
            PHP_BINARY, '-r', $script, base_path('vendor/autoload.php'),
            config_path('game-bridge.php'), config_path('game-account-bans.php'), config_path('game-account.php'),
        ]);
        $process->mustRun();
        [$bridge, $bans, $accounts] = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);

        $this->assertFalse($bridge['enabled']);
        $this->assertTrue($accounts['enabled']);
        $this->assertFalse($accounts['reconciliation']['enabled']);
        $this->assertTrue($bridge['character_kick_enabled']);
        $this->assertSame(30, $bridge['character_kick_ttl_seconds']);
        $this->assertSame('bridge', $bans['write_mode']);
        $this->assertSame(900, $bans['stale_after_seconds']);
    }

    public function test_ban_configuration_without_an_explicit_writer_uses_the_bridge(): void
    {
        config()->set('game-account-bans', []);

        $this->assertTrue(app(GameBanConfiguration::class)->bridgeWrites());
        config()->set('game-account-bans.write_mode', 'direct');
        $this->assertFalse(app(GameBanConfiguration::class)->bridgeWrites());
    }
}
