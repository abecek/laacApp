<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Auth\PublicTwoFactorAuthenticator;
use App\Application\GameAccount\ReadGameAccountDashboard;
use App\Application\GameCharacter\Deletion\CancelCharacterDeletion;
use App\Application\GameCharacter\Deletion\DeliverCharacterDeletionNotification;
use App\Application\GameCharacter\Deletion\ProcessCharacterDeletion;
use App\Application\GameCharacter\Deletion\RequestCharacterDeletion;
use App\Application\GameCharacter\Notifications\CharacterDeletionNotification;
use App\Application\GameCharacter\Profiles\ChangeCharacterPublicVisibility;
use App\Application\GameCharacter\PublicCharacterEligibility;
use App\Domain\Auth\AdminRoleKey;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\GameCharacter\CharacterDeletionAction;
use App\Filament\Resources\GameCharacters\Pages\ListGameCharacters;
use App\Filament\Resources\PublicUsers\Pages\ViewPublicUser;
use App\Filament\Resources\PublicUsers\RelationManagers\GameCharactersRelationManager;
use App\Jobs\GameCharacter\SendCharacterDeletionNotification;
use App\Livewire\Public\Account\DeleteCharacterForm;
use App\Livewire\Public\Support\SupportTicketForm;
use App\Models\AdminUser;
use App\Models\Auth\AdminRole;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameDriver\GameCharacterDeletion;
use App\Models\User;
use Database\Seeders\AdminRoleSeeder;
use Filament\Actions\ActionGroup;
use Filament\Tables\Contracts\HasTable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Connection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroCharacterDeletion;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroTfsCharacterSchemaProfile;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroTfsProfileFactory;
use Laac\TfsGameDriver\TfsProfileRegistry;
use Livewire\Livewire;
use PragmaRX\Google2FAQRCode\Google2FA;
use Tests\Support\GameDriver\FaultableCharacterDeletion;
use Tests\TestCase;

class CharacterDeletionTest extends TestCase
{
    use RefreshDatabase;

    private Connection $source;

    private User $user;

    private GameCharacter $character;

    private FaultableCharacterDeletion $adapter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->startOfSecond());
        Notification::fake();
        config()->set(['game-driver.driver' => 'tfs', 'game-driver.profile' => 'deletion-test',
            'game-character-deletion.enabled' => true, 'game-character-deletion.delay_hours' => 168,
            'game-account.runtime_connection_name' => 'deletion_test',
            'game-account.enabled' => false, 'tfs-character-creation.database_templates' => [],
            'database.connections.deletion_test' => ['driver' => 'sqlite', 'database' => ':memory:',
                'foreign_key_constraints' => true]]);
        DB::purge('deletion_test');
        $this->source = DB::connection('deletion_test');
        $this->sourceSchema();
        $this->user = User::factory()->create(['nickname' => 'Tester', 'email' => 'tester@example.com',
            'password' => Hash::make('correct-password')]);
        $this->user->gameAccountLinks()->create(['server_key' => 'primary', 'driver_key' => 'tfs',
            'driver_profile' => 'deletion-test', 'external_account_id' => '12', 'status' => 'active']);
        $this->character = GameCharacter::query()->create(['server_key' => 'primary', 'driver_key' => 'tfs',
            'driver_profile' => 'deletion-test', 'external_character_id' => '42', 'external_account_id' => '12',
            'name' => 'Hero Knight', 'name_normalized' => 'hero knight', 'level' => 8, 'experience' => '4200',
            'vocation_key' => '4', 'sex_key' => 'male', 'visible' => true, 'privileged' => false]);
        $this->adapter = new FaultableCharacterDeletion(new NekiroCharacterDeletion(
            new NekiroTfsCharacterSchemaProfile, config()));
        app(TfsProfileRegistry::class)->register('deletion-test', fn () => app(NekiroTfsProfileFactory::class)
            ->create('deletion-test', deletion: $this->adapter), []);
    }

    protected function tearDown(): void
    {
        DB::purge('deletion_test');
        parent::tearDown();
    }

    public function test_request_blocks_source_login_visibility_and_keeps_the_slot_until_confirmed_purge(): void
    {
        $request = $this->request();
        $this->assertSame('pending', $request->state);
        $this->assertSame(7, (int) now()->diffInDays($request->due_at));
        $this->assertSame($request->marker, $this->source->table('players')->where('id', 42)->value('deletion'));
        $this->assertFalse($this->source->table('players')->where('id', 42)->where('deletion', 0)->exists());
        $this->assertFalse(app(PublicCharacterEligibility::class)->queryForServer('primary')->exists());
        $this->character->forceFill(['visible' => false])->save(); // A later source sync sees the deletion flag.
        $dashboard = app(ReadGameAccountDashboard::class)->forUser($this->user);
        $this->assertSame(1, $dashboard->characterCount);
        $this->assertTrue($dashboard->characters[0]->deletionPending);
        config()->set('game-character-creation.maximum_per_account', 12);
        $this->actingAs($this->user)->get('/account')->assertOk()->assertSee('1 of 12 characters')
            ->assertSee('Pending deletion')->assertSee('Contact support')
            ->assertSee('Deletion in progress');
        app(ProcessCharacterDeletion::class)->process($request->id);
        $this->assertTrue($this->source->table('players')->where('id', 42)->exists());
        $this->travel(8)->days();
        app(ProcessCharacterDeletion::class)->process($request->id);
        $this->assertSame('completed', $request->refresh()->state);
        $this->assertFalse($this->source->table('players')->where('id', 42)->exists());
        $this->assertFalse($this->source->table('player_items')->where('player_id', 42)->exists());
        $this->assertModelMissing($this->character);
        $this->assertDatabaseCount('game_character_deletion_notifications', 2);
        app(ProcessCharacterDeletion::class)->process($request->id);
        $this->assertDatabaseCount('game_character_deletion_notifications', 2);
    }

    public function test_support_template_prefills_only_the_owners_ongoing_character_deletion(): void
    {
        $deletion = $this->request();
        $parameters = ['template' => 'character-deletion', 'context' => (string) $this->character->id];
        $this->actingAs($this->user)->get('/account')->assertOk()->assertSeeHtml(
            e(public_route('account.support.create', $parameters))
        );
        Livewire::withQueryParams($parameters)->test(SupportTicketForm::class, ['mode' => 'account'])
            ->assertSet('subject', 'Character deletion assistance: Hero Knight')
            ->assertSet('category', 'account_access')
            ->assertSet('messageBody', fn (string $message): bool => str_contains($message, 'Game character ID: 42')
                && str_contains($message, 'LAAC public user ID: '.$this->user->id)
                && str_contains($message, 'LAAC character ID: '.$this->character->id)
                && str_contains($message, 'Deletion request ID: '.$deletion->id));
        Livewire::actingAs(User::factory()->create())->withQueryParams($parameters)
            ->test(SupportTicketForm::class, ['mode' => 'account'])->assertSet('subject', '')
            ->assertSet('messageBody', '');
        Livewire::actingAs($this->user)->withQueryParams($parameters)->test(SupportTicketForm::class)
            ->assertSet('subject', '')->assertSet('messageBody', '');
        foreach ([['invalid'], 'invalid', '999999999999999999999999999'] as $invalidId) {
            Livewire::withQueryParams(['template' => 'character-deletion', 'context' => $invalidId])
                ->test(SupportTicketForm::class, ['mode' => 'account'])->assertSet('subject', '');
        }
        $deletion->update(['state' => 'completed', 'active_character_id' => null]);
        Livewire::withQueryParams($parameters)->test(SupportTicketForm::class, ['mode' => 'account'])
            ->assertSet('subject', '')->assertSet('messageBody', '');
        $this->assertDatabaseCount('support_tickets', 0);
    }

    public function test_missing_confirmation_uses_themed_validation_without_requesting_deletion(): void
    {
        Livewire::actingAs($this->user)->test(DeleteCharacterForm::class, ['characterId' => $this->character->id])
            ->assertSeeHtml('wire:model="confirmed" aria-required="true"')
            ->set('password', 'correct-password')->call('submit')->assertHasErrors(['confirmed'])
            ->assertSee('Confirm permanent character deletion.')
            ->assertSeeHtml('aria-describedby="deletion-form-errors"')
            ->assertSeeHtml('id="deletion-form-errors" role="alert"')
            ->assertSet('password', '');
        $this->assertDatabaseCount('game_character_deletions', 0);
        $this->assertSame(0, $this->source->table('players')->where('id', 42)->value('deletion'));
    }

    public function test_wrong_credentials_foreign_ownership_and_unverified_or_banned_users_cannot_write(): void
    {
        foreach (['wrong-password', ''] as $password) {
            Livewire::actingAs($this->user)->test(DeleteCharacterForm::class, ['characterId' => $this->character->id])
                ->assertSeeHtml('wire:model="password" aria-required="true" autocomplete="current-password"')
                ->set('confirmed', true)->set('password', $password)->call('submit')->assertHasErrors(['password'])
                ->assertSeeHtml('aria-describedby="deletion-form-errors"')
                ->assertSeeHtml('id="deletion-form-errors" role="alert"')
                ->assertSet('password', '')->assertSet('code', '');
        }
        $this->actingAs(User::factory()->create())->get('/account/characters/'.$this->character->id.'/delete')
            ->assertForbidden();
        foreach ([['status' => PublicUserStatus::Banned],
            ['status' => PublicUserStatus::Active, 'email_verified_at' => null]] as $changes) {
            $this->user->forceFill($changes)->save();
            try {
                $this->request();
                $this->fail('Expected restricted owner rejection.');
            } catch (AuthorizationException) {
                $response = $this->actingAs($this->user)->get('/account/characters/'.$this->character->id.'/delete');
                $this->assertContains($response->status(), [302, 403]);
            }
        }
        $this->assertDatabaseCount('game_character_deletions', 0);
        $this->assertSame(0, $this->source->table('players')->where('id', 42)->value('deletion'));
    }

    public function test_fresh_two_factor_code_is_required_and_consumed_without_retaining_credentials(): void
    {
        config()->set('game-character-deletion.requests_per_minute', 10);
        $secret = app(Google2FA::class)->generateSecretKey(16);
        $this->user->forceFill(['two_factor_secret' => $secret, 'two_factor_enabled_at' => now(),
            'two_factor_confirmed_at' => now()])->save();
        foreach (['', '12345', '1234567', 'abcdef'] as $code) {
            Livewire::actingAs($this->user)->test(DeleteCharacterForm::class, ['characterId' => $this->character->id])
                ->assertSeeHtml('wire:submit="submit" novalidate')
                ->assertSeeHtml('wire:model="code" aria-required="true"')
                ->set('password', 'correct-password')->set('confirmed', true)
                ->set('code', $code)->call('submit')->assertHasErrors(['code'])
                ->assertSeeHtml('aria-describedby="deletion-form-errors"')
                ->assertSeeHtml('id="deletion-form-errors" role="alert"')
                ->assertSet('password', '')->assertSet('code', '');
        }
        $this->assertDatabaseCount('game_character_deletions', 0);
        Livewire::test(DeleteCharacterForm::class, ['characterId' => $this->character->id])
            ->set('password', 'correct-password')->set('confirmed', true)
            ->set('code', app(Google2FA::class)->getCurrentOtp($secret))->call('submit')
            ->assertHasNoErrors()->assertRedirect()->assertSet('password', '')->assertSet('code', '');
        $this->assertNotNull($this->user->fresh()->two_factor_last_verified_timestep);
        $this->assertStringNotContainsString('correct-password', GameCharacterDeletion::query()->sole()->toJson());
    }

    public function test_source_dependencies_reject_scheduling_before_any_durable_deletion_intent(): void
    {
        config()->set('game-character-deletion.requests_per_minute', 60);
        foreach (['players_online' => 'player_id', 'guilds' => 'ownerid', 'houses' => 'owner',
            'account_ban_history' => 'banned_by', 'ip_bans' => 'banned_by', 'player_namelocks' => 'namelocked_by',
        ] as $table => $column) {
            $this->source->table($table)->insert([$column => 42]);
            try {
                $this->request();
                $this->fail('Expected source dependency rejection for '.$table);
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('deletion', $exception->errors());
            }
            $this->source->table($table)->delete();
        }
        $this->assertDatabaseCount('game_character_deletions', 0);
        $this->assertSame(0, $this->source->table('players')->value('deletion'));
    }

    public function test_lost_mark_acknowledgement_is_reconciled_without_a_second_source_update(): void
    {
        $this->adapter->failAfter = CharacterDeletionAction::Mark;
        $request = $this->request();
        $this->assertSame('marking', $request->state);
        $this->assertTrue($this->character->fresh()->deletion_pending);
        $this->assertDatabaseCount('game_character_deletion_notifications', 0);
        $this->assertStringNotContainsString('secret-host', $request->last_error);
        $this->source->enableQueryLog();
        app(ProcessCharacterDeletion::class)->process($request->id);
        $this->assertSame('pending', $request->refresh()->state);
        foreach ($this->source->getQueryLog() as $query) {
            $this->assertDoesNotMatchRegularExpression('/^\s*(update|delete|insert)\b/i', $query['query']);
        }
        $this->assertDatabaseCount('game_character_deletion_notifications', 1);
    }

    public function test_only_admin_can_cancel_and_source_failure_does_not_restore_the_local_state(): void
    {
        $request = $this->request();
        $admin = $this->admin();
        try {
            app(CancelCharacterDeletion::class)->cancel(AdminUser::factory()->create(), $this->character);
            $this->fail('Expected missing cancellation permission rejection.');
        } catch (AuthorizationException) {
            $this->assertSame('pending', $request->refresh()->state);
        }
        $this->adapter->failBefore = CharacterDeletionAction::Cancel;
        $this->assertFalse(app(CancelCharacterDeletion::class)->cancel($admin, $this->character));
        $this->assertTrue($this->character->fresh()->deletion_pending);
        $this->assertSame($request->marker, $this->source->table('players')->value('deletion'));
        $this->adapter->failBefore = null;
        app(ProcessCharacterDeletion::class)->process($request->id);
        $this->assertSame('cancelled', $request->refresh()->state);
        $this->assertSame($admin->id, $request->cancelled_by);
        $this->assertFalse($this->character->fresh()->deletion_pending);
        $this->assertSame(0, $this->source->table('players')->value('deletion'));
        $this->assertNotNull($request->cancelled_at);
    }

    public function test_lost_purge_acknowledgement_cannot_be_cancelled_and_resumes_as_confirmed_absence(): void
    {
        $request = $this->request();
        $this->travel(8)->days();
        $this->adapter->failAfter = CharacterDeletionAction::Purge;
        app(ProcessCharacterDeletion::class)->process($request->id);
        $this->assertSame('purging', $request->refresh()->state);
        $this->assertFalse($this->source->table('players')->where('id', 42)->exists());
        try {
            app(CancelCharacterDeletion::class)->cancel($this->admin(), $this->character);
            $this->fail('Expected purge cancellation rejection.');
        } catch (ValidationException) {
            $this->assertTrue($this->character->fresh()->deletion_pending);
        }
        app(ProcessCharacterDeletion::class)->process($request->id);
        $this->assertSame('completed', $request->refresh()->state);
        $this->assertModelMissing($this->character);
    }

    public function test_changed_marker_or_identity_never_authorizes_cancellation_or_purge(): void
    {
        $request = $this->request();
        $this->source->table('players')->where('id', 42)->update(['deletion' => 7]);
        $this->travel(8)->days();
        app(ProcessCharacterDeletion::class)->process($request->id);
        $this->assertSame('purging', $request->refresh()->state);
        $this->assertTrue($this->source->table('players')->where('id', 42)->exists());
        $this->expectException(ValidationException::class);
        try {
            app(CancelCharacterDeletion::class)->cancel($this->admin(), $this->character);
        } finally {
            $this->assertSame(7, $this->source->table('players')->value('deletion'));
        }
    }

    public function test_mail_events_are_distinct_deduplicated_and_wrong_recipients_are_discarded(): void
    {
        $request = $this->request();
        $event = DB::connection('app')->table('game_character_deletion_notifications')->sole();
        app(DeliverCharacterDeletionNotification::class)->deliver($event->id);
        app(DeliverCharacterDeletionNotification::class)->deliver($event->id);
        Notification::assertSentToTimes($this->user, CharacterDeletionNotification::class, 1);
        $this->travel(8)->days();
        app(ProcessCharacterDeletion::class)->process($request->id);
        $event = DB::connection('app')->table('game_character_deletion_notifications')
            ->where('event', 'completed')->sole();
        app(DeliverCharacterDeletionNotification::class)->deliver($event->id);
        Notification::assertSentToTimes($this->user, CharacterDeletionNotification::class, 2);
    }

    public function test_cancellation_mail_waits_for_source_confirmation_and_is_sent_only_once(): void
    {
        $request = $this->request();
        $this->adapter->failAfter = CharacterDeletionAction::Cancel;
        $this->assertFalse(app(CancelCharacterDeletion::class)->cancel($this->admin(), $this->character));
        $this->assertDatabaseMissing('game_character_deletion_notifications', ['event' => 'cancelled']);
        Notification::assertNothingSent();

        app(ProcessCharacterDeletion::class)->process($request->id);
        app(ProcessCharacterDeletion::class)->process($request->id);
        $this->assertSame('cancelled', $request->refresh()->state);
        $event = DB::connection('app')->table('game_character_deletion_notifications')
            ->where('event', 'cancelled')->sole();
        $scheduled = DB::connection('app')->table('game_character_deletion_notifications')
            ->where('event', 'scheduled')->sole();
        app(DeliverCharacterDeletionNotification::class)->deliver($scheduled->id);
        app(DeliverCharacterDeletionNotification::class)->deliver($event->id);
        app(DeliverCharacterDeletionNotification::class)->deliver($event->id);
        Notification::assertSentToTimes($this->user, CharacterDeletionNotification::class, 1);
        Notification::assertSentTo($this->user, CharacterDeletionNotification::class,
            function (CharacterDeletionNotification $notification): bool {
                $mail = $notification->toMail($this->user);

                return $mail->subject === 'Character deletion cancelled'
                    && in_array('Hero Knight', $mail->introLines, true)
                    && in_array('The scheduled deletion of your character has been cancelled by support.',
                        $mail->introLines, true);
            });
        $this->assertNotNull(DB::connection('app')->table('game_character_deletion_notifications')
            ->where('id', $scheduled->id)->value('discarded_at'));
    }

    public function test_rollback_rows_stay_hidden_by_tombstones_and_pending_characters_cannot_change_visibility(): void
    {
        $request = $this->request();
        try {
            app(ChangeCharacterPublicVisibility::class)->change($this->admin(), $this->character, true);
            $this->fail('Expected deletion lock rejection.');
        } catch (AuthorizationException) {
            $this->assertTrue($this->character->fresh()->deletion_pending);
        }
        $this->travel(8)->days();
        app(ProcessCharacterDeletion::class)->process($request->id);
        $restored = GameCharacter::query()->create($this->character->only(['server_key', 'driver_key', 'driver_profile',
            'external_character_id', 'external_account_id', 'name', 'name_normalized', 'level', 'experience',
            'vocation_key', 'sex_key', 'visible', 'privileged']));
        $this->assertFalse(app(PublicCharacterEligibility::class)->queryForServer('primary')->exists());
        $this->assertSame([], app(ReadGameAccountDashboard::class)->forUser($this->user)->characters);
        $this->assertModelExists($restored);
    }

    public function test_both_character_grids_group_cancellation_in_an_extensible_actions_dropdown(): void
    {
        $this->request();
        $this->actingAs($this->admin(), 'admin');
        foreach ([
            [ListGameCharacters::class, []],
            [GameCharactersRelationManager::class, [
                'ownerRecord' => $this->user, 'pageClass' => ViewPublicUser::class,
            ]],
        ] as [$class, $parameters]) {
            $component = Livewire::test($class, $parameters);
            $component->assertTableActionVisible('cancelDeletion', $this->character);
            $page = $component->instance();
            assert($page instanceof HasTable);
            $group = $page->getTable()->getRecordActions()[0];
            $this->assertInstanceOf(ActionGroup::class, $group);
            $this->assertSame('Actions', $group->getLabel());
            $this->assertArrayHasKey('cancelDeletion', $group->getFlatActions());
        }
    }

    public function test_global_character_page_lists_pending_deletions_and_supports_source_verified_cancellation(): void
    {
        $request = $this->request();
        $this->actingAs($this->admin(), 'admin');
        Livewire::test(ListGameCharacters::class)->assertCanSeeTableRecords([$this->character])
            ->filterTable('deletion_pending', true)->assertCanSeeTableRecords([$this->character])
            ->assertTableActionVisible('cancelDeletion', $this->character)
            ->callTableAction('cancelDeletion', $this->character)->assertHasNoTableActionErrors()
            ->assertCanNotSeeTableRecords([$this->character]);
        $this->assertSame('cancelled', $request->refresh()->state);
        $this->assertSame(0, $this->source->table('players')->value('deletion'));
    }

    public function test_admin_user_grid_exposes_cancellation_only_while_the_request_is_cancellable(): void
    {
        $this->request();
        $this->actingAs($this->admin(), 'admin');
        Livewire::test(GameCharactersRelationManager::class, ['ownerRecord' => $this->user,
            'pageClass' => ViewPublicUser::class])->assertCanSeeTableRecords([$this->character])
            ->assertTableActionVisible('cancelDeletion', $this->character)
            ->callTableAction('cancelDeletion', $this->character)->assertHasNoTableActionErrors();
        $this->assertSame(0, $this->source->table('players')->value('deletion'));
    }

    public function test_an_account_email_change_discards_undelivered_private_deletion_mail(): void
    {
        $this->request();
        $this->user->forceFill(['email' => 'another@example.com'])->save();
        $event = DB::connection('app')->table('game_character_deletion_notifications')->sole();
        app(DeliverCharacterDeletionNotification::class)->deliver($event->id);
        Notification::assertNothingSent();
        $this->assertNotNull(DB::connection('app')->table('game_character_deletion_notifications')
            ->where('id', $event->id)->value('discarded_at'));
    }

    public function test_dependency_added_during_delay_defers_purge_and_keeps_admin_cancellation_available(): void
    {
        $request = $this->request();
        $this->source->table('guilds')->insert(['ownerid' => 42]);
        $this->travel(8)->days();
        app(ProcessCharacterDeletion::class)->process($request->id);
        $this->assertSame('pending', $request->refresh()->state);
        $this->assertTrue($this->source->table('players')->where('id', 42)->exists());
        $this->assertTrue(app(CancelCharacterDeletion::class)->cancel($this->admin(), $this->character));
        $this->assertSame(0, $this->source->table('players')->value('deletion'));
    }

    public function test_delay_configuration_is_snapshotted_and_repeated_requests_do_not_move_the_deadline(): void
    {
        config()->set('game-character-deletion.delay_hours', 1);
        $request = $this->request();
        $this->assertSame(3600, $request->due_at->timestamp - now()->timestamp);
        config()->set('game-character-deletion.delay_hours', 48);
        $this->expectException(ValidationException::class);
        try {
            $this->request();
        } finally {
            $this->assertDatabaseCount('game_character_deletions', 1);
            $this->assertSame($request->due_at->toAtomString(), $request->refresh()->due_at->toAtomString());
        }
    }

    public function test_one_hour_delay_does_not_purge_early_and_completes_when_due(): void
    {
        $this->freezeTime();
        config()->set('game-character-deletion.delay_hours', 1);
        $this->actingAs($this->user)->get('/account/characters/'.$this->character->id.'/delete')
            ->assertOk()->assertSee('Permanent deletion is scheduled after 1 h.');
        $request = $this->request();
        $this->travel(59)->minutes();
        app(ProcessCharacterDeletion::class)->process($request->id);
        $this->assertSame('pending', $request->refresh()->state);
        $this->assertTrue($this->source->table('players')->where('id', 42)->exists());
        $this->travel(2)->minutes();
        app(ProcessCharacterDeletion::class)->process($request->id);
        $this->assertSame('completed', $request->refresh()->state);
        $this->assertFalse($this->source->table('players')->where('id', 42)->exists());
    }

    public function test_processor_command_dispatches_both_events_and_finishes_previously_authorized_requests(): void
    {
        Queue::fake();
        $request = $this->request();
        $this->artisan('game:characters:process-deletions')->assertSuccessful();
        Queue::assertPushed(SendCharacterDeletionNotification::class);
        config()->set('game-character-deletion.enabled', false);
        $this->travel(8)->days();
        $this->artisan('game:characters:process-deletions')->assertSuccessful();
        $this->assertSame('completed', $request->refresh()->state);
        $this->assertDatabaseCount('game_character_deletion_notifications', 2);
    }

    public function test_replayed_authenticator_code_and_rate_limit_cannot_schedule_deletion(): void
    {
        $secret = app(Google2FA::class)->generateSecretKey(16);
        $this->user->forceFill(['two_factor_secret' => $secret, 'two_factor_enabled_at' => now(),
            'two_factor_confirmed_at' => now()])->save();
        $code = app(Google2FA::class)->getCurrentOtp($secret);
        $this->assertTrue(app(PublicTwoFactorAuthenticator::class)
            ->verifyCode($this->user, $code));
        config()->set('game-character-deletion.requests_per_minute', 1);
        try {
            app(RequestCharacterDeletion::class)->request($this->user, $this->character->id, 'correct-password', $code);
            $this->fail('Expected reused TOTP rejection.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('code', $exception->errors());
        }
        try {
            $this->request();
            $this->fail('Expected rate-limit rejection.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('deletion', $exception->errors());
        }
        $this->assertDatabaseCount('game_character_deletions', 0);
        $this->assertSame(0, $this->source->table('players')->value('deletion'));
    }

    public function test_private_page_is_localized_and_protected_source_characters_are_not_deletable(): void
    {
        $this->actingAs($this->user)->get('/pl/account/characters/'.$this->character->id.'/delete')
            ->assertOk()->assertSee('Usuń postać')->assertSee('Nie możesz samodzielnie cofnąć tej akcji.');
        $this->source->table('players')->where('id', 42)->update(['group_id' => 4]);
        try {
            $this->request();
            $this->fail('Expected protected source character rejection.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('deletion', $exception->errors());
        }
        $this->assertDatabaseCount('game_character_deletions', 0);
    }

    public function test_later_guard_failure_after_an_unknown_mark_never_releases_the_existing_source_marker(): void
    {
        $this->adapter->failAfter = CharacterDeletionAction::Mark;
        $request = $this->request();
        $this->source->table('accounts')->where('id', 12)->update(['email' => 'changed-outside@example.com']);
        app(ProcessCharacterDeletion::class)->process($request->id);
        $this->assertSame('marking', $request->refresh()->state);
        $this->assertSame(2, $request->attempts);
        $this->assertTrue($this->character->fresh()->deletion_pending);
        $this->assertSame($request->marker, $this->source->table('players')->value('deletion'));
        $this->assertDatabaseCount('game_character_deletion_notifications', 0);
    }

    public function test_verified_managed_email_change_does_not_abandon_a_previously_authorized_deletion(): void
    {
        $request = $this->request();
        $this->user->forceFill(['email' => 'new-verified@example.com'])->save();
        $this->source->table('accounts')->where('id', 12)->update(['email' => $this->user->email]);
        $this->travel(8)->days();
        app(ProcessCharacterDeletion::class)->process($request->id);
        $this->assertSame('completed', $request->refresh()->state);
        $event = DB::connection('app')->table('game_character_deletion_notifications')
            ->where('event', 'completed')->sole();
        $this->assertSame('new-verified@example.com', $event->recipient_email);
        app(DeliverCharacterDeletionNotification::class)->deliver($event->id);
        Notification::assertSentToTimes($this->user, CharacterDeletionNotification::class, 1);
    }

    private function request(): GameCharacterDeletion
    {
        return app(RequestCharacterDeletion::class)->request($this->user, $this->character->id, 'correct-password', '');
    }

    private function admin(): AdminUser
    {
        $this->seed(AdminRoleSeeder::class);
        $admin = AdminUser::factory()->create();
        $admin->roles()->attach(AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->valueOrFail('id'));

        return $admin;
    }

    private function sourceSchema(): void
    {
        $schema = $this->source->getSchemaBuilder();
        $schema->create('accounts', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email');
        });
        $schema->create('players', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->integer('account_id');
            $table->integer('group_id');
            $table->bigInteger('deletion')->default(0);
            $table->integer('create_date')->default(123);
        });
        foreach (['players_online' => 'player_id', 'guilds' => 'ownerid', 'houses' => 'owner',
            'account_ban_history' => 'banned_by', 'ip_bans' => 'banned_by', 'player_namelocks' => 'namelocked_by',
        ] as $name => $column) {
            $schema->create($name, function (Blueprint $table) use ($column): void {
                $table->id();
                $table->integer($column);
            });
        }
        $schema->create('account_bans', function (Blueprint $table): void {
            $table->id();
            $table->integer('account_id');
            $table->bigInteger('expires_at');
            $table->integer('banned_by');
        });
        $schema->create('player_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('player_id')->constrained('players')->cascadeOnDelete();
        });
        $this->source->table('accounts')->insert(['id' => 12, 'name' => 'TESTER', 'email' => 'tester@example.com']);
        $this->source->table('players')->insert([
            'id' => 42, 'name' => 'Hero Knight', 'account_id' => 12, 'group_id' => 1,
        ]);
        $this->source->table('player_items')->insert(['player_id' => 42]);
    }
}
