<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameDriver\GameDriverRegistry;
use App\Application\GameGuild\CreateGuild;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Livewire\Public\GameGuild\CreateGuildForm;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GuildOperation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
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
}
