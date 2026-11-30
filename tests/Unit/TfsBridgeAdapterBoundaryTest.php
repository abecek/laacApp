<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Application\GameGuild\GuildConfiguration;
use PHPUnit\Framework\Attributes\DataProvider;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

class TfsBridgeAdapterBoundaryTest extends TestCase
{
    public function test_engine_calls_are_confined_to_the_profile_adapter(): void
    {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path('integrations/tfs')));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'lua' || $file->getFilename() === 'engine.lua') {
                continue;
            }
            $script = preg_replace('/--[^\n]*/', '', (string) file_get_contents($file->getPathname()));
            $this->assertDoesNotMatchRegularExpression(
                '/\b(?:Game|db|result)\s*\.|\bPlayer\s*\('
                    .'|:(?:get[A-Z]\w*|save|remove|teleportTo|sendTextMessage)\s*\(/',
                (string) $script,
                $file->getPathname().' bypasses the bridge engine adapter.',
            );
            $this->assertStringNotContainsString('MESSAGE_STATUS_CONSOLE_ORANGE', (string) $script);
            $this->assertDoesNotMatchRegularExpression('/(?<![.\w])sendGuildChannelMessage\s*\(/', (string) $script);
            $this->assertStringNotContainsString('TALKTYPE_CHANNEL_O', (string) $script);
        }
    }

    #[DataProvider('guildOperations')]
    public function test_runtime_version_selection_is_explicit_and_keeps_legacy_support(string $operation): void
    {
        config()->set('game-guilds.write_backend', 'bridge');
        $configuration = app(GuildConfiguration::class);
        $this->assertSame($operation.'.v2', $configuration->bridgeOperation($operation.'.v1'));
        config()->set('game-guilds.write_backend', 'legacy');
        $this->assertSame($operation.'.v1', $configuration->bridgeOperation($operation.'.v1'));
    }

    /** @return list<array{string}> */
    public static function guildOperations(): array
    {
        return [['guild.join'], ['guild.leave'], ['guild.kick'], ['guild.rank.change'],
            ['guild.leadership'], ['guild.dissolve'], ['guild.lifecycle.admin']];
    }
}
