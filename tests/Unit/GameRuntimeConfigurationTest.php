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
        // Isolate env() defaults from both operator .env values and PHPUnit's deliberately disabled test flags.
        $script = <<<'PHP'
            function env(string $key, mixed $default = null): mixed { return $default; }
            echo json_encode([require $argv[1], require $argv[2]], JSON_THROW_ON_ERROR);
            PHP;
        $process = new Process([PHP_BINARY, '-r', $script,
            config_path('game-bridge.php'), config_path('game-account-bans.php')]);
        $process->mustRun();
        [$bridge, $bans] = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);

        $this->assertFalse($bridge['enabled']);
        $this->assertTrue($bridge['character_kick_enabled']);
        $this->assertSame('bridge', $bans['write_mode']);
    }

    public function test_ban_configuration_without_an_explicit_writer_uses_the_bridge(): void
    {
        config()->set('game-account-bans', []);

        $this->assertTrue(app(GameBanConfiguration::class)->bridgeWrites());
        config()->set('game-account-bans.write_mode', 'direct');
        $this->assertFalse(app(GameBanConfiguration::class)->bridgeWrites());
    }
}
