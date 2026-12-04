<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameBridge\ReconcileGameBridgeOperation;
use App\Application\GameDriver\GameDriverRegistry;
use App\Application\GameGuild\Creation\CreateGuild;
use App\Application\GameGuild\Creation\RequestRuntimeGuildCreation;
use App\Application\GameGuild\Data\GameGuildSnapshotData;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Livewire\Public\GameGuild\CreateGuildForm;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GameGuildMembership;
use App\Models\GameGuild\GuildOperation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\GameDriver\FakeGameBridgeTransport;
use Tests\Support\GameDriver\FakeGuildDriver;
use Tests\TestCase;

class GuildCreationTest extends TestCase
{
    use RefreshDatabase;

    private FakeGuildDriver $driver;

    private User $user;

    private GameCharacter $character;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('game-guilds.write_backend', 'legacy');
        config()->set(['game-driver.driver' => 'guild-test', 'game-driver.profile' => 'test']);
        $this->driver = new FakeGuildDriver;
        app(GameDriverRegistry::class)->register('guild-test', fn () => $this->driver);
        $this->user = User::factory()->create();
        $this->user->gameAccountLinks()->create(['server_key' => 'primary', 'driver_key' => 'guild-test',
            'driver_profile' => 'test', 'external_account_id' => '100', 'status' => 'active']);
        $this->character = GameCharacter::query()->create(['server_key' => 'primary', 'driver_key' => 'guild-test',
            'driver_profile' => 'test', 'external_character_id' => '42', 'external_account_id' => '100',
            'name' => 'Test Knight', 'name_normalized' => 'test knight', 'level' => 25, 'experience' => '4200',
            'vocation_key' => '4', 'vocation_name' => 'Knight', 'sex_key' => 'male', 'visible' => true,
            'privileged' => false]);
    }

    public function test_founder_picker_hides_members_and_explains_when_no_guildless_character_remains(): void
    {
        $free = $this->character->replicate();
        $free->fill(['external_character_id' => '43', 'name' => 'Free Knight', 'name_normalized' => 'free knight']);
        $free->save();
        foreach ([$this->character, $free] as $character) {
            GameGuildMembership::query()->create(['server_key' => 'primary', 'driver_key' => 'guild-test',
                'driver_profile' => 'test', 'external_id' => $character->external_character_id,
                'guild_id' => '1', 'character_id' => $character->external_character_id,
                'data' => ['rank_id' => '1'], 'last_sync_run_id' => 1, 'observed_at' => now()]);
            $form = Livewire::actingAs($this->user)->test(CreateGuildForm::class)->assertDontSee('Test Knight');
            if ($character->is($this->character)) {
                $form->assertSee('Free Knight')->assertDontSee('You have no available characters without a guild.');
            } else {
                $form->assertDontSee('Free Knight')->assertSee('You have no available characters without a guild.')
                    ->assertSee('disabled', false);
            }
        }
        $this->assertSame(0, $this->driver->writes);
        $this->assertDatabaseCount('guild_operations', 0);
    }

    public function test_runtime_creation_recovers_publication_and_releases_the_founder_only_after_confirmation(): void
    {
        $bridge = $this->enableRuntimeCreation();
        $form = Livewire::actingAs($this->user)->test(CreateGuildForm::class)
            ->assertSee('The selected leader must be without a guild.')
            ->set('name', 'Knights')->set('shortDescription', 'Short motto')
            ->set('description', 'Full story')->set('characterId', $this->character->id)
            ->call('submit')->assertHasNoErrors()->assertSet('pending', true);
        $command = GameBridgeOperation::query()->sole();
        $operation = GuildOperation::query()->sole();
        $this->assertSame($command->id, $operation->operation_key);
        $this->assertDatabaseCount('guild_character_reservations', 1);
        $this->assertSame(0, $this->driver->writes);

        Livewire::test(CreateGuildForm::class)->assertSet('pending', true)->assertSet('requestKey', $command->id);
        $bridge->states[$command->id] = 'applied';
        $bridge->resultCodes[$command->id] = 'created';
        $birth = $operation->payload['created_at'];
        $bridge->resultData[$command->id] = ['guild_id' => '10', 'guild_created' => $birth, 'character_id' => '42'];
        $this->driver->fail = true;
        $reconcile = app(ReconcileGameBridgeOperation::class);
        $reconcile->run($command);
        $form->call('poll')->assertSet('pending', true);
        $this->assertDatabaseCount('guild_character_reservations', 1);

        $this->driver->fail = false;
        $this->driver->guilds = new GameGuildSnapshotData([
            'guilds' => [['external_id' => '10', 'name' => 'Knights', 'leader_id' => '42', 'creationdata' => $birth]],
            'ranks' => [['external_id' => '5', 'guild_id' => '10', 'name' => 'Leader', 'level' => 3]],
            'memberships' => [['external_id' => '42', 'character_id' => '42', 'guild_id' => '10',
                'rank_id' => '5', 'nick' => '']],
            'invites' => [],
        ]);
        $reconcile->run($command->refresh());
        $form->call('poll')->assertSet('pending', false)->assertSee('The guild was created.');
        $this->assertDatabaseCount('guild_character_reservations', 0);
        $this->assertDatabaseHas('game_guilds', ['name' => 'Knights', 'short_description' => 'Short motto',
            'description' => 'Full story']);
        $this->assertSame(1, $bridge->sends);
    }

    public function test_stale_runtime_bridge_disables_creation_without_a_legacy_write(): void
    {
        $bridge = $this->enableRuntimeCreation();
        $bridge->stale = true;
        Livewire::actingAs($this->user)->test(CreateGuildForm::class)
            ->assertSee('A compatible game bridge is unavailable or its heartbeat is stale.')
            ->set('name', 'Knights')->set('characterId', $this->character->id)
            ->call('submit')->assertHasErrors('name');
        $this->assertDatabaseCount('guild_operations', 0);
        $this->assertSame(0, $this->driver->writes);
    }

    public function test_runtime_creation_reconciles_an_expired_undelivered_command_without_renewing_it(): void
    {
        $bridge = $this->enableRuntimeCreation();
        $key = (string) Str::ulid();
        app(CreateGuild::class)->create($this->user, $this->character->id, 'Knights', $key);
        unset($bridge->commands[$key]);
        $command = GameBridgeOperation::query()->findOrFail($key);
        $expiry = time() - 1;
        $command->update(['expires_at' => $expiry]);
        $bridge->states[$key] = 'rejected';
        $bridge->resultCodes[$key] = 'expired';

        app(ReconcileGameBridgeOperation::class)->run($command);
        $this->assertSame($expiry, $bridge->commands[$key]->expiresAt);
        $this->assertSame('failed', GuildOperation::query()->sole()->state);
        $this->assertDatabaseCount('guild_character_reservations', 0);
    }

    /** @param array<string, string> $membership */
    #[DataProvider('irrelevantMemberships')]
    public function test_founder_picker_ignores_missing_and_foreign_scope_memberships(array $membership): void
    {
        GameGuildMembership::query()->create([...['server_key' => 'primary', 'driver_key' => 'guild-test',
            'driver_profile' => 'test', 'external_id' => '42', 'guild_id' => '1', 'character_id' => '42',
            'data' => ['rank_id' => '1'], 'last_sync_run_id' => 1, 'observed_at' => now()], ...$membership]);
        Livewire::actingAs($this->user)->test(CreateGuildForm::class)->assertSee('Test Knight')
            ->assertDontSee('You have no available characters without a guild.');
    }

    /** @return array<string, array{array<string, string>}> */
    public static function irrelevantMemberships(): array
    {
        return ['missing' => [['source_missing_at' => '2026-01-01 00:00:00']],
            'other server' => [['server_key' => 'other']], 'other driver' => [['driver_key' => 'other']],
            'other profile' => [['driver_profile' => 'other']]];
    }

    public function test_creation_commits_source_then_projects_and_exact_retry_never_creates_twice(): void
    {
        $key = (string) Str::ulid();
        $action = app(CreateGuild::class);
        $operation = $action->create($this->user, $this->character->id, 'Knights', $key);
        $this->assertSame('game_committed', $operation->state);
        $this->assertDatabaseHas('game_guilds', ['name' => 'Knights', 'external_id' => '10']);
        $this->assertSame($operation->id,
            $action->create($this->user, $this->character->id, 'Knights', $key)->id);
        $this->assertSame(1, $this->driver->writes);
        $this->assertDatabaseCount('guild_operations', 1);
    }

    public function test_projection_failure_can_retry_only_the_confirmed_source_commit(): void
    {
        $this->driver->fail = true;
        $key = (string) Str::ulid();
        $action = app(CreateGuild::class);
        $action->create($this->user, $this->character->id, 'Knights', $key);
        $this->assertDatabaseCount('game_guilds', 0);
        $this->assertDatabaseHas('guild_operations', ['state' => 'game_committed']);
        $this->driver->fail = false;
        $action->create($this->user, $this->character->id, 'Knights', $key);
        $this->assertDatabaseHas('game_guilds', ['name' => 'Knights']);
        $this->assertSame(1, $this->driver->writes);
    }

    public function test_unknown_source_commit_is_journaled_and_both_same_and_new_requests_are_blocked(): void
    {
        $this->driver->loseWriteResponse = true;
        $action = app(CreateGuild::class);
        $key = (string) Str::ulid();
        foreach ([$key, $key, (string) Str::ulid()] as $requestKey) {
            try {
                $action->create($this->user, $this->character->id, 'Knights', $requestKey);
                $this->fail('An ambiguous source write was reported as safe to repeat.');
            } catch (GuildActionRejectedException) {
                $this->assertDatabaseHas('guild_operations', ['operation_key' => $key, 'state' => 'unknown']);
            }
        }
        $this->assertSame(1, $this->driver->writes);
        $this->assertDatabaseCount('guild_operations', 1);
    }

    public function test_source_rejection_is_known_failed_and_the_form_gets_a_fresh_intent_key(): void
    {
        $this->driver->rejection = 'The selected character does not meet guild creation requirements.';
        $this->actingAs($this->user);
        $form = Livewire::test(CreateGuildForm::class);
        $key = $form->get('requestKey');
        $form->set('name', 'Knights')->set('characterId', $this->character->id)->call('submit')
            ->assertHasErrors('creation_rejected');
        $this->assertNotSame($key, $form->get('requestKey'));
        $this->assertDatabaseHas('guild_operations', ['operation_key' => $key, 'state' => 'failed']);
        $this->driver->rejection = null;
        $form->call('submit')->assertHasNoErrors();
        $this->assertSame(1, $this->driver->writes);
    }

    public function test_banned_unverified_and_foreign_ownership_never_reach_the_source_writer(): void
    {
        $action = app(CreateGuild::class);
        foreach ([['status' => PublicUserStatus::Banned],
            ['status' => PublicUserStatus::Active, 'email_verified_at' => null]] as $changes) {
            $this->user->forceFill($changes)->save();
            try {
                $action->create($this->user, $this->character->id, 'Knights', (string) Str::ulid());
                $this->fail('An ineligible portal account reached creation.');
            } catch (AuthorizationException) {
                $this->assertSame(0, $this->driver->writes);
            }
        }
        $this->user->forceFill(['email_verified_at' => now()])->save();
        $this->character->update(['external_account_id' => '999']);
        $this->expectException(AuthorizationException::class);
        $action->create($this->user, $this->character->id, 'Knights', (string) Str::ulid());
    }

    public function test_name_validation_precedes_intent_and_source_writes(): void
    {
        config()->set('game-guilds.name_forbidden_fragments', 'admin,god');
        foreach (['Bad  Name', "Bad\nName", '<script>', '12345', 'God Knights'] as $name) {
            try {
                app(CreateGuild::class)->create($this->user, $this->character->id, $name, (string) Str::ulid());
                $this->fail('An invalid guild name reached the writer.');
            } catch (ValidationException) {
                $this->assertSame(0, $this->driver->writes);
            }
        }
        $this->assertSame(0, GuildOperation::query()->count());
    }

    public function test_creation_form_validates_both_descriptions_before_source_writes_and_saves_unicode(): void
    {
        config()->set(['game-guilds.short_description_maximum_length' => 38,
            'game-guilds.description_maximum_length' => 5000]);
        $this->actingAs($this->user);
        $form = Livewire::test(CreateGuildForm::class)->assertSee('Short description')
            ->assertSee('maxlength="38"', false)->assertSee('maxlength="5000"', false)
            ->set('name', 'Knights')->set('characterId', $this->character->id)
            ->set('shortDescription', str_repeat('ą', 39))->call('submit')->assertHasErrors('short_description');
        $this->assertSame(0, $this->driver->writes);
        $this->assertDatabaseCount('guild_operations', 0);
        $form->set('shortDescription', str_repeat('ą', 38))->set('description', str_repeat('界', 5001))
            ->call('submit')->assertHasErrors('description');
        $this->assertSame(0, $this->driver->writes);
        $form->set('description', str_repeat('界', 5000))->call('submit')->assertHasNoErrors();
        $guild = GameGuild::query()->sole();
        $this->assertSame(str_repeat('ą', 38), $guild->short_description);
        $this->assertSame(str_repeat('界', 5000), $guild->description);
        $this->assertSame($guild->id, GuildOperation::query()->sole()->guild_id);
        $this->assertSame(1, $this->driver->writes);
    }

    public function test_scheduled_sync_recovers_creation_descriptions_once_without_overwriting_later_edits(): void
    {
        $this->driver->fail = true;
        $key = (string) Str::ulid();
        $texts = ['description' => 'Full guild story', 'short_description' => 'Short motto'];
        $action = app(CreateGuild::class);
        $operation = $action->create($this->user, $this->character->id, 'Knights', $key, $texts);
        $this->assertDatabaseCount('game_guilds', 0);
        $this->assertNull($operation->guild_id);
        $this->assertSame('Short motto', $operation->payload['short_description']);
        $this->driver->fail = false;
        $this->artisan('game:sync:guilds --dry-run')->assertSuccessful();
        $this->assertDatabaseCount('game_guilds', 0);
        $this->assertNull($operation->refresh()->guild_id);
        $this->artisan('game:sync:guilds')->assertSuccessful();
        $guild = GameGuild::query()->sole();
        $this->assertSame('Short motto', $guild->short_description);
        $this->assertSame('Full guild story', $guild->description);
        $guild->update(['short_description' => 'Edited motto', 'description' => 'Edited story']);
        $action->create($this->user, $this->character->id, 'Knights', $key, $texts);
        $this->assertSame('Edited motto', $guild->refresh()->short_description);
        $this->assertSame('Edited story', $guild->description);
        $this->assertSame(1, $this->driver->writes);
    }

    public function test_retry_cannot_change_confirmed_creation_descriptions(): void
    {
        $key = (string) Str::ulid();
        $action = app(CreateGuild::class);
        $action->create($this->user, $this->character->id, 'Knights', $key,
            ['short_description' => 'Original motto']);
        $this->expectException(GuildActionRejectedException::class);
        $action->create($this->user, $this->character->id, 'Knights', $key,
            ['short_description' => 'Different motto']);
    }

    public function test_unpublished_descriptions_are_not_attached_to_a_reused_source_guild_identity(): void
    {
        $this->driver->fail = true;
        $operation = app(CreateGuild::class)->create($this->user, $this->character->id, 'Knights',
            (string) Str::ulid(), ['description' => 'Original story', 'short_description' => 'Original motto']);
        $datasets = $this->driver->guilds->datasets;
        $datasets['guilds'][0]['creationdata'] = (int) $datasets['guilds'][0]['creationdata'] + 1;
        $this->driver->guilds = new GameGuildSnapshotData($datasets);
        $this->driver->fail = false;
        $this->artisan('game:sync:guilds')->assertSuccessful();
        $guild = GameGuild::query()->sole();
        $this->assertNull($guild->short_description);
        $this->assertNull($guild->description);
        $this->assertNull($operation->refresh()->guild_id);
        $this->assertSame(1, $this->driver->writes);
    }

    private function enableRuntimeCreation(): FakeGameBridgeTransport
    {
        config()->set(['game-guilds.write_backend' => 'bridge', 'game-bridge.enabled' => true]);
        $bridge = new FakeGameBridgeTransport;
        $bridge->additionalOperations = [RequestRuntimeGuildCreation::OPERATION];
        $this->driver->bridge = $bridge;

        return $bridge;
    }
}
