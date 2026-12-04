<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameBridge\ReconcileGameBridgeOperation;
use App\Application\GameDriver\GameDriverRegistry;
use App\Application\GameGuild\Data\GameGuildSnapshotData;
use App\Application\GameGuild\Data\GuildLifecycleSnapshotData;
use App\Application\GameGuild\GuildQueries;
use App\Application\GameGuild\Lifecycle\GuildLifecycleGuard;
use App\Application\GameGuild\Lifecycle\ManageGuildLifecycle;
use App\Application\GameGuild\Lifecycle\ProcessGuildLifecycle;
use App\Application\GameGuild\Recruitment\ManageGuildRecruitment;
use App\Application\GameHouse\Auctions\FreezeHouseAuctionTerms;
use App\Application\GameHouse\Auctions\ReadHouseAuctions;
use App\Application\GameHouse\Data\HouseSnapshotData;
use App\Application\GameHouse\ReadHouseOwnership;
use App\Application\Support\ResolveSupportTicketTemplate;
use App\Domain\GameBridge\GameBridgeException;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Filament\Resources\GameGuilds\Pages\EditGameGuild;
use App\Filament\Resources\GameGuilds\Pages\ViewGameGuild;
use App\Livewire\Public\GameGuild\GuildLifecycleForm;
use App\Models\AdminUser;
use App\Models\Auth\AdminRole;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GameGuildMembership;
use App\Models\GameGuild\GuildLifecycleOperation;
use App\Models\GameHouse\GameHouse;
use App\Models\GameHouse\HouseAuction;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PragmaRX\Google2FAQRCode\Google2FA;
use RuntimeException;
use Tests\Support\GameDriver\FakeGameBridgeTransport;
use Tests\Support\GameDriver\FakeGuildDriver;
use Tests\TestCase;

class GuildLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private FakeGuildDriver $driver;

    private FakeGameBridgeTransport $bridge;

    private User $owner;

    private GameGuild $guild;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeTime();
        config()->set(['game-driver.driver' => 'guild-test', 'game-driver.profile' => 'test',
            'game-bridge.enabled' => true, 'game-guilds.lifecycle_enabled' => true,
            'game-guilds.deletion_delay_hours' => 24]);
        $this->driver = new FakeGuildDriver;
        $this->driver->bridge = $this->bridge = new FakeGameBridgeTransport;
        $this->driver->characterRoles = ['42' => 'leader', '43' => 'vice_leader', '99' => 'member'];
        $this->publication();
        app(GameDriverRegistry::class)->register('guild-test', fn () => $this->driver);
        $this->artisan('game:sync:guilds')->assertSuccessful();
        $this->guild = GameGuild::query()->sole();
        $this->owner = User::factory()->create();
        $this->owner->gameAccountLinks()->create(['server_key' => 'primary', 'driver_key' => 'guild-test',
            'driver_profile' => 'test', 'external_account_id' => '100', 'status' => 'active']);
        foreach (['42' => '100', '43' => '200', '99' => '300'] as $id => $account) {
            GameCharacter::query()->create(['server_key' => 'primary', 'driver_key' => 'guild-test',
                'driver_profile' => 'test', 'external_character_id' => (string) $id, 'external_account_id' => $account,
                'name' => 'Knight '.$id, 'name_normalized' => 'knight '.$id, 'level' => 25,
                'experience' => '4200', 'vocation_key' => '4', 'sex_key' => 'male', 'visible' => true,
                'privileged' => false]);
        }
    }

    public function test_runtime_transfer_finalizes_only_after_native_engine_confirmation(): void
    {
        config()->set('game-guilds.write_backend', 'bridge');
        $intent = $this->transfer();
        $operation = GameBridgeOperation::query()->sole();
        $this->assertSame('guild.leadership.v2', $operation->operation);
        $this->bridge->resultCodes[$operation->id] = 'runtime_pending';
        $this->bridge->resultData[$operation->id] = ['guild_committed' => 1, 'runtime' => 'pending'];
        app(ReconcileGameBridgeOperation::class)->run($operation);
        $this->assertSame('processing', $intent->refresh()->state);
        $this->assertNull($operation->refresh()->finalized_at);
        $this->assertDatabaseCount('guild_character_reservations', 2);
        $this->confirmTransfer($intent);
        $this->assertSame('completed', $intent->refresh()->state);
        $this->assertDatabaseCount('guild_character_reservations', 0);
    }

    public function test_transfer_is_unilateral_and_reserves_both_characters_until_confirmed(): void
    {
        $intent = $this->transfer();
        $this->assertSame('processing', $intent->state);
        $this->assertDatabaseCount('guild_character_reservations', 2);
        $this->assertSame('42', $this->guild->refresh()->leader_id);
        $this->confirmTransfer($intent);
        $this->assertSame('completed', $intent->refresh()->state);
        $this->assertSame('43', $this->guild->refresh()->leader_id);
        $this->assertDatabaseCount('guild_character_reservations', 0);
        app(ReconcileGameBridgeOperation::class)->run(GameBridgeOperation::query()->sole());
        $this->assertSame(1, $this->bridge->sends);
    }

    public function test_transfer_finalization_retries_and_refreshes_only_affected_houses(): void
    {
        config()->set(['game-guilds.write_backend' => 'bridge', 'game-houses.enabled' => true,
            'game-houses.mode' => 'read_write']);
        $scope = $this->guild->only(['server_key', 'driver_key', 'driver_profile']);
        $first = $this->guildHouseRow('51', '42', '510');
        $second = $this->guildHouseRow('52', '42', '520');
        $house = GameHouse::query()->create([...$scope, ...$first, 'last_sync_run_id' => 1, 'observed_at' => now()]);
        GameHouse::query()->create([...$scope, ...$second, 'last_sync_run_id' => 1, 'observed_at' => now()]);
        $other = GameHouse::query()->create([...$scope, ...$this->guildHouseRow('53', '99', '530'),
            'guild_external_id' => '2', 'last_sync_run_id' => 1, 'observed_at' => now()]);
        $auction = HouseAuction::query()->create([
            'house_id' => $house->id,
            'active_house_id' => $house->id,
            'market' => 'resale',
            'state' => 'open',
            'seller_guild_id' => '1',
            'seller_acquisition_operation_id' => 'acquisition-51',
            'terms' => get_object_vars(app(FreezeHouseAuctionTerms::class)->freeze($house, 10000)),
        ]);
        $intent = $this->transfer();
        $command = GameBridgeOperation::query()->sole();
        $this->bridge->resultData[$command->id] = ['owner_id' => '43', 'house_representative_count' => '2'];
        $first = [...$first, 'owner_id' => '43', 'ownership_revision' => '531'];
        $this->driver->transferredHouses = new HouseSnapshotData([$first]);

        $this->confirmTransfer($intent);
        $this->assertSame('processing', $intent->refresh()->state);
        $this->assertSame('applied', $command->refresh()->state);
        $this->assertSame('42', $house->refresh()->owner_id);

        $this->driver->transferredHouses = new HouseSnapshotData([
            $first, [...$second, 'owner_id' => '43', 'ownership_revision' => '532'],
        ]);
        app(ReconcileGameBridgeOperation::class)->run($command);
        $this->assertSame('completed', $intent->refresh()->state);
        $this->assertSame($command->id, $this->driver->lastHouseTransferId);
        $this->assertSame(1, $this->bridge->sends);
        $this->assertSame('43', $house->refresh()->owner_id);
        $this->assertDatabaseHas('game_houses', [...$scope, 'external_id' => '52', 'owner_id' => '43']);
        $this->assertSame(1, $other->refresh()->last_sync_run_id);
        $this->assertNull($other->source_missing_at);
        $this->assertSame('open', $auction->refresh()->state);

        $successor = User::factory()->create();
        $successor->gameAccountLinks()->create([...$scope, 'external_account_id' => '200', 'status' => 'active']);
        $ownership = app(ReadHouseOwnership::class);
        $this->assertTrue($ownership->getAccountHouses($this->owner)->isEmpty());
        $this->assertSame(['51', '52'], $ownership->getAccountHouses($successor)->pluck('external_id')->all());
        $auctions = app(ReadHouseAuctions::class);
        $this->assertFalse($auctions->getDetail($house->id, $this->owner)['canManageSale']);
        $this->assertTrue($auctions->getDetail($house->id, $successor)['canManageSale']);
    }

    public function test_wrong_password_and_non_vice_target_leave_no_intent(): void
    {
        try {
            app(ManageGuildLifecycle::class)->request($this->owner, $this->guild->id, 'transfer', '43', 'wrong', '');
            $this->fail('Incorrect password was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('password', $exception->errors());
        }
        try {
            app(ManageGuildLifecycle::class)->request($this->owner, $this->guild->id, 'transfer', '99', 'password', '');
            $this->fail('A normal member was promoted through the owner-only vice transfer.');
        } catch (GuildActionRejectedException) {
            $this->assertDatabaseCount('guild_lifecycle_operations', 0);
        }
    }

    public function test_missing_bridge_is_rejected_before_recording_manual_consent(): void
    {
        $this->bridge->stale = true;
        $this->expectException(GameBridgeException::class);
        try {
            $this->transfer();
        } finally {
            $this->assertDatabaseCount('guild_lifecycle_operations', 0);
        }
    }

    public function test_dissolution_waits_24_hours_is_cancellable_and_blocks_new_recruitment(): void
    {
        $intent = app(ManageGuildLifecycle::class)->request($this->owner, $this->guild->id, 'dissolve', null,
            'password', '');
        $this->assertSame(24 * 3600, $intent->due_at->timestamp - $intent->created_at->timestamp);
        app(ProcessGuildLifecycle::class)->process($intent->id);
        $this->assertDatabaseCount('game_bridge_operations', 0);
        try {
            app(ManageGuildRecruitment::class)->invite($this->owner, $this->guild, 'Knight 99', '',
                GameCharacter::query()->where('external_character_id', '42')->sole()->id);
            $this->fail('Recruitment was allowed during dissolution.');
        } catch (GuildActionRejectedException) {
            $this->assertDatabaseCount('guild_recruitment_requests', 0);
        }
        app(ManageGuildLifecycle::class)->cancel($this->owner, $this->guild->id);
        $this->assertSame('cancelled', $intent->refresh()->state);
        $this->assertNull($intent->active_guild_id);
    }

    public function test_dissolution_delay_is_configurable_and_active_war_blocks_scheduling(): void
    {
        $this->driver->lifecycle = new GuildLifecycleSnapshotData('42', $this->members(), null, true);
        try {
            app(ManageGuildLifecycle::class)->request($this->owner, $this->guild->id, 'dissolve', null, 'password', '');
            $this->fail('An active war allowed scheduling.');
        } catch (GuildActionRejectedException) {
            $this->assertDatabaseCount('guild_lifecycle_operations', 0);
        }
        $this->driver->lifecycle = new GuildLifecycleSnapshotData('42', $this->members(), null, false);
        config()->set('game-guilds.deletion_delay_hours', 48);
        $intent = app(ManageGuildLifecycle::class)->request($this->owner, $this->guild->id, 'dissolve', null,
            'password', '');
        $this->assertSame(48 * 3600, $intent->due_at->timestamp - $intent->created_at->timestamp);
    }

    public function test_issued_dissolution_cannot_be_cancelled_and_external_deletion_hides_all_public_routes(): void
    {
        $intent = app(ManageGuildLifecycle::class)->request($this->owner, $this->guild->id, 'dissolve', null,
            'password', '');
        $this->travel(25)->hours();
        app(ProcessGuildLifecycle::class)->process($intent->id);
        try {
            app(ManageGuildLifecycle::class)->cancel($this->owner, $this->guild->id);
            $this->fail('An issued deletion command was cancelled.');
        } catch (GuildActionRejectedException) {
            $this->assertSame('processing', $intent->refresh()->state);
        }
        $this->driver->guilds = new GameGuildSnapshotData(['guilds' => [], 'ranks' => [],
            'memberships' => [], 'invites' => []]);
        $this->artisan('game:sync:guilds')->assertSuccessful();
        $this->assertNotNull($this->guild->refresh()->deleted_at);
        $this->assertSame(0, app(GuildQueries::class)->guilds()->count());
        $this->get('/guilds/'.$this->guild->id)->assertNotFound();
        $this->assertSame('processing', $intent->refresh()->state);
        $this->assertDatabaseCount('guild_character_reservations', 3);
    }

    public function test_dissolution_cannot_be_scheduled_while_the_guild_owns_a_house(): void
    {
        $this->driver->lifecycle = new GuildLifecycleSnapshotData('42', $this->members(), null, false,
            ownsGuildHouse: true);

        $this->expectException(GuildActionRejectedException::class);
        $this->expectExceptionMessage('Sell the guild house before dissolving the guild.');
        app(ManageGuildLifecycle::class)->request($this->owner, $this->guild->id, 'dissolve', null, 'password', '');
    }

    public function test_house_acquired_during_the_dissolution_delay_invalidates_unsent_consent(): void
    {
        $intent = app(ManageGuildLifecycle::class)->request($this->owner, $this->guild->id, 'dissolve', null,
            'password', '');
        $this->driver->lifecycle = new GuildLifecycleSnapshotData('42', $this->members(), null, false,
            ownsGuildHouse: true);

        $this->travel(25)->hours();
        app(ProcessGuildLifecycle::class)->process($intent->id);

        $this->assertSame('rejected', $intent->refresh()->state);
        $this->assertSame('guild_house_owned', $intent->result_code);
        $this->assertNull($intent->active_guild_id);
        $this->assertDatabaseCount('game_bridge_operations', 0);
    }

    public function test_no_eligible_vice_requires_support_but_admin_can_choose_an_ordinary_member(): void
    {
        $members = $this->members();
        $members[0]['eligible'] = false;
        $members[1]['eligible'] = false;
        $this->driver->lifecycle = new GuildLifecycleSnapshotData('42', $members, $this->ban(), false);
        app(ProcessGuildLifecycle::class)->discover($this->guild->id);
        $this->assertTrue($this->guild->refresh()->leadership_attention);
        $this->assertSame('attention', GuildLifecycleOperation::query()->sole()->state);
        $this->assertNull(GuildLifecycleOperation::query()->sole()->active_guild_id);
        $member = User::factory()->create();
        $member->gameAccountLinks()->create(['server_key' => 'primary', 'driver_key' => 'guild-test',
            'driver_profile' => 'test', 'external_account_id' => '300', 'status' => 'active']);
        $this->assertNotNull(app(ResolveSupportTicketTemplate::class)->forUser($member, 'guild-leadership',
            (string) $this->guild->id));
        $this->assertNull(app(ResolveSupportTicketTemplate::class)->forUser(User::factory()->create(),
            'guild-leadership', (string) $this->guild->id));
        $admin = AdminUser::factory()->create();
        $admin->roles()->attach(AdminRole::query()->create(['key' => 'super_admin', 'name' => 'Super Admin']));
        $operation = app(ManageGuildLifecycle::class)->requestAsAdmin($admin, $this->guild,
            'transfer', '99', 'Recovery');
        $this->assertSame('processing', $operation->state);
        $this->assertSame('guild.lifecycle.admin.v1', GameBridgeOperation::query()->sole()->operation);
    }

    public function test_admin_without_dedicated_permission_cannot_take_over_or_dissolve_a_guild(): void
    {
        $this->expectException(AuthorizationException::class);
        app(ManageGuildLifecycle::class)->requestAsAdmin(AdminUser::factory()->create(), $this->guild,
            'transfer', '99', 'Not authorized');
    }

    public function test_admin_detail_exposes_lifecycle_actions_and_requires_a_reason(): void
    {
        $admin = AdminUser::factory()->create();
        $admin->roles()->attach(AdminRole::query()->create(['key' => 'super_admin', 'name' => 'Super Admin']));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin, 'admin');
        Livewire::test(ViewGameGuild::class, ['record' => $this->guild->id])
            ->assertActionDoesNotExist('transferLeadership')->assertActionVisible('dissolveGuild')
            ->assertActionHidden('cancelDissolution');
        $transfer = TestAction::make('transferLeadership')->schemaComponent('guild-management-actions', 'content');
        Livewire::test(EditGameGuild::class, ['record' => $this->guild->id])
            ->assertActionVisible($transfer)
            ->mountAction($transfer)->setActionData(['target' => '99', 'reason' => ''])
            ->callMountedAction()->assertHasActionErrors(['reason']);
        $this->assertDatabaseCount('guild_lifecycle_operations', 0);
        app(ManageGuildLifecycle::class)->requestAsAdmin($admin, $this->guild, 'dissolve', null, 'Guild recovery');
        Livewire::test(ViewGameGuild::class, ['record' => $this->guild->id])
            ->assertActionVisible('cancelDissolution')->assertSee('Dissolution due (UTC)');
    }

    public function test_unknown_tenure_falls_back_to_current_level_even_for_an_unlinked_candidate(): void
    {
        $this->addSecondVice();
        GameGuildMembership::query()->where('character_id', '43')->update(['joined_at' => 1100,
            'joined_provenance' => 'bridge_acknowledgement', 'joined_guild_birth' => 1000]);
        app(ProcessGuildLifecycle::class)->discover($this->guild->id);
        $operation = GuildLifecycleOperation::query()->sole();
        $this->assertSame('44', $operation->target_id);
        app(ProcessGuildLifecycle::class)->discover($this->guild->id);
        $this->assertDatabaseCount('guild_lifecycle_operations', 1);
        $this->assertDatabaseCount('game_bridge_operations', 1);
        $this->assertSame(1, $this->bridge->sends);
    }

    public function test_known_tenure_beats_higher_level_and_unban_never_reverses_completed_transfer(): void
    {
        $this->addSecondVice();
        GameGuildMembership::query()->where('character_id', '43')->update(['joined_at' => 1100,
            'joined_provenance' => 'bridge_acknowledgement', 'joined_guild_birth' => 1000]);
        GameGuildMembership::query()->where('character_id', '44')->update(['joined_at' => 1200,
            'joined_provenance' => 'bridge_acknowledgement', 'joined_guild_birth' => 1000]);
        app(ProcessGuildLifecycle::class)->discover($this->guild->id);
        $intent = GuildLifecycleOperation::query()->sole();
        $this->assertSame('43', $intent->target_id);
        $this->confirmTransfer($intent);
        $this->driver->lifecycle = new GuildLifecycleSnapshotData('43', $this->members(), null, false);
        app(ProcessGuildLifecycle::class)->discover($this->guild->id);
        $this->assertDatabaseCount('guild_lifecycle_operations', 1);
        $this->assertSame('43', $this->guild->refresh()->leader_id);
    }

    public function test_source_success_with_failed_refresh_keeps_reservations_and_retries_only_publication(): void
    {
        $intent = $this->transfer();
        $this->driver->fail = true;
        $this->confirmTransfer($intent);
        $this->assertSame('processing', $intent->refresh()->state);
        $this->assertDatabaseCount('guild_character_reservations', 2);
        $this->driver->fail = false;
        app(ReconcileGameBridgeOperation::class)->run(GameBridgeOperation::query()->sole());
        $this->assertSame('completed', $intent->refresh()->state);
        $this->assertSame(1, $this->bridge->sends);
    }

    public function test_confirmed_online_rejection_releases_manual_transfer_but_auto_succession_waits(): void
    {
        $this->addSecondVice();
        app(ProcessGuildLifecycle::class)->discover($this->guild->id);
        $intent = GuildLifecycleOperation::query()->sole();
        $command = GameBridgeOperation::query()->sole();
        $this->bridge->states[$command->id] = 'rejected';
        app(ReconcileGameBridgeOperation::class)->run($command);
        $this->assertSame('waiting', $intent->refresh()->state);
        $this->assertSame('44', $intent->target_id);
        $this->assertDatabaseCount('guild_character_reservations', 0);
        $this->assertNotNull($command->refresh()->finalized_at);
    }

    public function test_modal_uses_themed_required_validation_and_neutral_controls(): void
    {
        $this->actingAs($this->owner);
        Livewire::test(GuildLifecycleForm::class, ['guildId' => $this->guild->id])->call('open', 'transfer')
            ->call('submit')->assertHasErrors(['targetId', 'password', 'confirmed'])
            ->assertSee('Transfer leadership')->assertDontSee('required="', false)
            ->set('password', 'password')->call('close')->assertSet('password', '')->assertSet('code', '');
    }

    public function test_enabled_mfa_requires_an_unused_code_before_recording_consent(): void
    {
        $secret = app(Google2FA::class)->generateSecretKey(16);
        $this->owner->forceFill(['two_factor_secret' => $secret, 'two_factor_enabled_at' => now(),
            'two_factor_confirmed_at' => now()])->save();
        try {
            $this->transfer();
            $this->fail('Missing MFA was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('code', $exception->errors());
            $this->assertDatabaseCount('guild_lifecycle_operations', 0);
        }
        $operation = app(ManageGuildLifecycle::class)->request($this->owner, $this->guild->id,
            'transfer', '43', 'password', app(Google2FA::class)->getCurrentOtp($secret));
        $this->assertSame('processing', $operation->state);
        $this->assertNotNull($this->owner->refresh()->two_factor_last_verified_timestep);
    }

    public function test_waiting_dissolution_allows_leave_but_blocks_other_member_changes(): void
    {
        app(ManageGuildLifecycle::class)->request($this->owner, $this->guild->id, 'dissolve', null, 'password', '');
        app(GuildLifecycleGuard::class)->mutable($this->guild, 'leave');
        $this->assertDatabaseCount('game_bridge_operations', 0);
        $this->expectException(GuildActionRejectedException::class);
        app(GuildLifecycleGuard::class)->mutable($this->guild, 'kick');
    }

    public function test_revoked_owner_authority_stops_due_dissolution_before_dispatch(): void
    {
        $operation = app(ManageGuildLifecycle::class)->request($this->owner, $this->guild->id,
            'dissolve', null, 'password', '');
        $this->owner->gameAccountLinks()->delete();
        $this->travel(25)->hours();
        app(ProcessGuildLifecycle::class)->process($operation->id);
        $this->assertSame('rejected', $operation->refresh()->state);
        $this->assertSame('authority_changed', $operation->result_code);
        $this->assertNull($operation->active_guild_id);
        $this->assertDatabaseCount('game_bridge_operations', 0);
    }

    public function test_unban_invalidates_unsent_succession_and_clears_attention_without_promoting_a_member(): void
    {
        $members = $this->members();
        $members[1]['eligible'] = false;
        $this->driver->lifecycle = new GuildLifecycleSnapshotData('42', $members, $this->ban(), false);
        app(ProcessGuildLifecycle::class)->discover($this->guild->id);
        $this->assertTrue($this->guild->refresh()->leadership_attention);
        $this->driver->lifecycle = new GuildLifecycleSnapshotData('42', $members, null, false);
        app(ProcessGuildLifecycle::class)->discover($this->guild->id);
        $this->assertFalse($this->guild->refresh()->leadership_attention);
        $this->assertSame('ban_changed', GuildLifecycleOperation::query()->sole()->result_code);
        $this->assertDatabaseCount('game_bridge_operations', 0);
    }

    public function test_failed_source_read_never_archives_the_guild_or_invalidates_consent(): void
    {
        $operation = app(ManageGuildLifecycle::class)->request($this->owner, $this->guild->id,
            'dissolve', null, 'password', '');
        $this->travel(25)->hours();
        $this->driver->fail = true;
        try {
            app(ProcessGuildLifecycle::class)->process($operation->id);
            $this->fail('Source failure was interpreted as an empty guild.');
        } catch (RuntimeException) {
            $this->assertSame('waiting', $operation->refresh()->state);
            $this->assertNull($this->guild->refresh()->deleted_at);
            $this->assertDatabaseCount('game_bridge_operations', 0);
        }
    }

    public function test_disabling_lifecycle_stops_new_dispatch_but_preserves_issued_results_for_reconciliation(): void
    {
        $operation = $this->transfer();
        config()->set('game-guilds.lifecycle_enabled', false);
        app(ProcessGuildLifecycle::class)->process($operation->id);
        $this->confirmTransfer($operation);
        $this->assertSame('completed', $operation->refresh()->state);
        $this->assertSame(1, $this->bridge->sends);
    }

    public function test_public_management_flag_blocks_owner_requests_but_not_automatic_succession(): void
    {
        config()->set('game-guilds.management_enabled', false);
        try {
            $this->transfer();
            $this->fail('A disabled management module accepted direct owner consent.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('guild_lifecycle_operations', 0);
        }
        config()->set('game-guilds.enabled', false);
        $this->addSecondVice();
        app(ProcessGuildLifecycle::class)->discover($this->guild->id);
        $this->assertSame('processing', GuildLifecycleOperation::query()->sole()->state);
    }

    public function test_import_does_not_invent_tenure_and_observed_absence_breaks_continuity(): void
    {
        $member = GameGuildMembership::query()->where('character_id', '43')->sole();
        $this->assertNull($member->joined_at);
        $member->update(['joined_at' => 123, 'joined_guild_birth' => 1000,
            'joined_provenance' => 'bridge_acknowledgement']);
        $datasets = $this->driver->guilds->datasets;
        $datasets['memberships'] = array_values(array_filter($datasets['memberships'],
            static fn ($row): bool => $row['character_id'] !== '43'));
        $this->driver->guilds = new GameGuildSnapshotData($datasets);
        $this->artisan('game:sync:guilds')->assertSuccessful();
        $this->assertNull($member->refresh()->joined_at);
        $this->publication();
        $this->artisan('game:sync:guilds')->assertSuccessful();
        $this->assertNull($member->refresh()->joined_at);
        $this->assertNull($member->source_missing_at);
    }

    public function test_external_deletion_archives_unsent_intent_and_restored_identity_stays_nonpublic(): void
    {
        $operation = app(ManageGuildLifecycle::class)->request($this->owner, $this->guild->id,
            'dissolve', null, 'password', '');
        $this->driver->guilds = new GameGuildSnapshotData(['guilds' => [], 'ranks' => [],
            'memberships' => [], 'invites' => []]);
        $this->artisan('game:sync:guilds')->assertSuccessful();
        $this->assertSame('external_deleted', $operation->refresh()->state);
        $this->assertNull($operation->active_guild_id);
        $this->publication();
        $this->artisan('game:sync:guilds')->assertSuccessful();
        $this->assertNotNull($this->guild->refresh()->deleted_at);
        $this->assertSame(0, app(GuildQueries::class)->guilds()->count());
        $target = view('components.guild.invitation-target', ['guild' => $this->guild, 'character' => null])->render();
        $this->assertStringNotContainsString(public_route('guilds.show', ['guildId' => $this->guild->id]), $target);
    }

    private function transfer(): GuildLifecycleOperation
    {
        return app(ManageGuildLifecycle::class)->request($this->owner, $this->guild->id,
            'transfer', '43', 'password', '');
    }

    /**
     * @return array{external_id: string, name: string, town_id: string, town_name: null, size: int, beds: int,
     *     rent: int, owner_kind: string, owner_id: string, representative_id: null, source_type: string,
     *     native_bid: int, native_bid_end: int, paid_until: int, warnings: int, guild_external_id: string,
     *     ownership_revision: string, acquisition_operation_id: string}
     */
    private function guildHouseRow(string $id, string $owner, string $revision): array
    {
        return ['external_id' => $id, 'name' => 'Guild home '.$id, 'town_id' => '1', 'town_name' => null,
            'size' => 40, 'beds' => 1, 'rent' => 100, 'owner_kind' => 'character', 'owner_id' => $owner,
            'representative_id' => null, 'source_type' => 'guild_house', 'native_bid' => 0, 'native_bid_end' => 0,
            'paid_until' => 0, 'warnings' => 0, 'guild_external_id' => '1', 'ownership_revision' => $revision,
            'acquisition_operation_id' => 'acquisition-'.$id];
    }

    private function confirmTransfer(GuildLifecycleOperation $intent): void
    {
        $command = GameBridgeOperation::query()->findOrFail($intent->bridge_operation_id);
        $this->bridge->states[$command->id] = 'applied';
        $this->bridge->resultCodes[$command->id] = 'leadership_transferred';
        $this->publication('43');
        app(ReconcileGameBridgeOperation::class)->run($command);
    }

    private function publication(string $owner = '42'): void
    {
        $this->driver->guilds = new GameGuildSnapshotData(['guilds' => [['external_id' => '1',
            'name' => 'Knights', 'leader_id' => $owner, 'creationdata' => 1000]],
            'ranks' => array_map(static fn ($level): array => ['external_id' => (string) $level,
                'guild_id' => '1', 'name' => 'Rank '.$level, 'level' => $level], [1, 2, 3]),
            'memberships' => array_map(static fn ($id): array => ['external_id' => $id, 'guild_id' => '1',
                'character_id' => $id, 'rank_id' => $id === $owner ? '3' : ($id === '99' ? '1' : '2'), 'nick' => ''],
                ['42', '43', '99']), 'invites' => []]);
        $this->driver->lifecycle = new GuildLifecycleSnapshotData($owner, $this->members(), null, false);
    }

    /**
     * @return list<array{
     *     id: string, account: string, rank: string, role: int, level: int, eligible: bool, name: string
     * }>
     */
    private function members(): array
    {
        return [['id' => '42', 'account' => '100', 'rank' => '3', 'role' => 3, 'level' => 25,
            'eligible' => true, 'name' => 'Knight 42'],
            ['id' => '43', 'account' => '200', 'rank' => '2', 'role' => 2, 'level' => 25,
                'eligible' => true, 'name' => 'Knight 43'],
            ['id' => '99', 'account' => '300', 'rank' => '1', 'role' => 1, 'level' => 25,
                'eligible' => true, 'name' => 'Knight 99']];
    }

    private function addSecondVice(): void
    {
        $datasets = $this->driver->guilds->datasets;
        $datasets['memberships'][] = ['external_id' => '44', 'guild_id' => '1', 'character_id' => '44',
            'rank_id' => '2', 'nick' => ''];
        $this->driver->guilds = new GameGuildSnapshotData($datasets);
        $this->artisan('game:sync:guilds')->assertSuccessful();
        $members = $this->members();
        $members[0]['eligible'] = false;
        $members[] = ['id' => '44', 'account' => '400', 'rank' => '2', 'role' => 2, 'level' => 99,
            'eligible' => true, 'name' => 'Unlinked Vice'];
        $this->driver->lifecycle = new GuildLifecycleSnapshotData('42', $members, $this->ban(), false);
    }

    /** @return array{started: string, moderator: string, reason_hash: string} */
    private function ban(): array
    {
        return ['started' => '100', 'moderator' => '9', 'reason_hash' => hash('sha256', 'Permanent')];
    }
}
