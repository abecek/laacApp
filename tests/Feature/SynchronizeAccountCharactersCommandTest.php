<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameDriver\Data\GameCharacterData;
use App\Application\GameDriver\GameDriverRegistry;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\GameDriver\FakeCharacterCreator;
use Tests\TestCase;

class SynchronizeAccountCharactersCommandTest extends TestCase
{
    use RefreshDatabase;

    private FakeCharacterCreator $driver;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set(['game-driver.driver' => 'creator', 'game-driver.profile' => 'test']);
        $this->driver = new FakeCharacterCreator;
        app(GameDriverRegistry::class)->register('creator', fn () => $this->driver);
    }

    public function test_single_id_remains_supported(): void
    {
        $user = $this->linkedUser('42');
        $this->artisan('game:sync:account-characters', ['user' => (string) $user->id])->assertSuccessful();
        $this->assertSame(['42'], $this->driver->readAccounts);
    }

    public function test_comma_list_trims_spaces_deduplicates_and_preserves_input_order(): void
    {
        $first = $this->linkedUser('42');
        $second = $this->linkedUser('84');
        $this->artisan('game:sync:account-characters', [
            'user' => " {$second->id}, {$first->id},{$second->id} ",
        ])->assertSuccessful();
        $this->assertSame(['84', '42'], $this->driver->readAccounts);
        $this->assertDatabaseHas('game_characters', ['external_account_id' => '42', 'source_missing_at' => null]);
        $this->assertDatabaseHas('game_characters', ['external_account_id' => '84', 'source_missing_at' => null]);
    }

    #[DataProvider('invalidLists')]
    public function test_invalid_list_rejects_everything_before_any_sync(string $suffix): void
    {
        $user = $this->linkedUser('42');
        $this->artisan('game:sync:account-characters', ['user' => $user->id.','.$suffix])->assertExitCode(2);
        $this->assertSame([], $this->driver->readAccounts);
        $this->assertDatabaseCount('game_sync_runs', 0);
    }

    public static function invalidLists(): array
    {
        return [
            [''], [' '], ['0'], ['-1'], ['abc'], ['2,,3'], ['2.5'], ['2e3'], ['999999999999999999999999999'],
        ];
    }

    public function test_missing_link_does_not_stop_later_users_but_causes_failure_exit(): void
    {
        $missing = User::factory()->create();
        $valid = $this->linkedUser('42');
        $this->artisan('game:sync:account-characters', ['user' => "{$missing->id},{$valid->id}"])
            ->expectsOutputToContain("User [{$missing->id}]: No compatible active game account link exists.")
            ->expectsOutputToContain("User [{$valid->id}]: Account characters synchronized.")->assertFailed();
        $this->assertSame(['42'], $this->driver->readAccounts);
    }

    public function test_source_failure_does_not_stop_the_next_account(): void
    {
        $first = $this->linkedUser('42');
        $second = $this->linkedUser('84');
        $this->driver->failingAccounts = ['42'];
        $this->artisan('game:sync:account-characters', ['user' => "{$first->id},{$second->id}"])
            ->assertFailed();
        $this->assertSame(['42', '84'], $this->driver->readAccounts);
        $this->assertDatabaseHas('game_characters', ['external_account_id' => '84']);
        $this->assertDatabaseMissing('game_characters', ['external_account_id' => '42']);
    }

    private function linkedUser(string $accountId): User
    {
        $user = User::factory()->create();
        $user->gameAccountLinks()->create(['server_key' => 'primary', 'driver_key' => 'creator',
            'driver_profile' => 'test', 'external_account_id' => $accountId,
            'status' => GameAccountLinkStatus::Active]);
        $this->driver->accountCharacters[$accountId] = [new GameCharacterData($accountId, $accountId,
            'Player '.$accountId, 1, '0', '0', 'male', true, vocationName: 'None')];

        return $user;
    }
}
