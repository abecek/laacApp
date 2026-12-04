<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameBridge\ReconcileGameBridgeOperation;
use App\Application\GameDriver\GameDriverRegistry;
use App\Application\GameGuild\Data\GameGuildSnapshotData;
use App\Application\GameGuild\Recruitment\ListAccountGuildRecruitment;
use App\Application\GameGuild\Recruitment\ManageGuildRecruitment;
use App\Application\GameGuild\Recruitment\RequestGuildAdmission;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Livewire\Public\GameGuild\AccountGuilds;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GuildOperation;
use App\Models\GameGuild\GuildRecruitmentRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\GameDriver\FakeGameBridgeTransport;
use Tests\Support\GameDriver\FakeGuildDriver;
use Tests\TestCase;

class GuildRecruitmentLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private FakeGuildDriver $driver;

    private FakeGameBridgeTransport $bridge;

    private User $user;

    private GameCharacter $target;

    private GameCharacter $officer;

    /** @var array<int, GameGuild> */
    private array $guilds;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set(['game-driver.driver' => 'guild-test', 'game-driver.profile' => 'test',
            'game-bridge.enabled' => true]);
        $this->driver = new FakeGuildDriver;
        $this->driver->bridge = $this->bridge = new FakeGameBridgeTransport;
        $this->driver->characterRoles = ['42' => 'leader'];
        $this->driver->guilds = new GameGuildSnapshotData([
            'guilds' => array_map(static fn (int $id): array => ['external_id' => (string) $id,
                'name' => 'Guild '.$id, 'leader_id' => '42', 'creationdata' => 1000], [1, 2, 3]),
            'ranks' => [['external_id' => '1', 'guild_id' => '1', 'name' => 'Member', 'level' => 1]],
            'memberships' => [], 'invites' => [],
        ]);
        app(GameDriverRegistry::class)->register('guild-test', fn () => $this->driver);
        $this->artisan('game:sync:guilds')->assertSuccessful();
        $this->guilds = GameGuild::query()->orderBy('external_id')->get()->keyBy('external_id')->all();
        $this->user = User::factory()->create();
        $this->user->gameAccountLinks()->create(['server_key' => 'primary', 'driver_key' => 'guild-test',
            'driver_profile' => 'test', 'external_account_id' => '100', 'status' => 'active']);
        $this->target = $this->character('99', 'Target Knight');
        $this->officer = $this->character('42', 'Officer Knight');
    }

    #[DataProvider('winnerKinds')]
    public function test_confirmed_admission_supersedes_other_grants_once_and_preserves_history(string $kind,
        string $otherKind, string $otherState): void
    {
        $winner = $this->request(1, $kind);
        $invitation = $this->request(2, 'invitation');
        $otherGrant = $this->request(3, $otherKind, $otherState);
        $otherCharacter = $this->request(2, 'invitation', 'pending', '100');
        app(RequestGuildAdmission::class)->request($this->user, $winner, $this->officer->id);
        $operation = GameBridgeOperation::query()->sole();
        $this->bridge->states[$operation->id] = 'applied';
        $this->membershipSnapshot();
        app(ReconcileGameBridgeOperation::class)->run($operation);
        $this->assertSame('accepted', $winner->refresh()->state);
        foreach ([$invitation, $otherGrant] as $request) {
            $this->assertSame('superseded', $request->refresh()->state);
            $this->assertNull($request->active_key);
            $this->assertNotNull($request->decided_at);
            $this->assertSame('Original message', $request->message);
            $this->assertSame('joined_guild', $request->superseded_reason);
            $this->assertSame($this->guilds[1]->id, $request->superseded_by_guild_id);
            $this->assertNull($request->cancelled_by_character_id);
        }
        $this->assertSame('pending', $otherCharacter->refresh()->state);
        $audits = GuildOperation::query()->where('action', 'recruitment_superseded')->count();
        $this->assertSame(2, $audits);
        app(ReconcileGameBridgeOperation::class)->run($operation);
        $this->assertSame($audits, GuildOperation::query()->where('action', 'recruitment_superseded')->count());
        $this->assertSame(1, $this->bridge->sends);
    }

    /** @return list<array{string, string, string}> */
    public static function winnerKinds(): array
    {
        return [['invitation', 'application', 'pending'], ['application', 'application', 'pending'],
            ['invitation', 'invitation', 'pending'], ['application', 'invitation', 'pending'],
            ['invitation', 'invitation', 'officer_review'], ['application', 'invitation', 'officer_review']];
    }

    #[DataProvider('ineligibleRecruitment')]
    public function test_invites_and_applications_reject_current_source_requirements(string $kind,
        string $reason): void
    {
        $this->guilds[1]->update(['recruitment_mode' => 'open', 'minimum_level' => 20, 'premium_required' => true]);
        $this->driver->recruitmentRejection = $reason;
        try {
            $recruitment = app(ManageGuildRecruitment::class);
            if ($kind === 'invitation') {
                $recruitment->invite($this->user, $this->guilds[1], $this->target->name, '', $this->officer->id);
            } else {
                $recruitment->apply($this->user, $this->guilds[1], $this->target->id, '');
            }
            $this->fail('A recruitment grant was recorded despite unmet current source requirements.');
        } catch (GuildActionRejectedException $exception) {
            $this->assertSame($reason, $exception->getMessage());
        }
        $this->assertDatabaseCount('guild_recruitment_requests', 0);
        $this->assertDatabaseCount('guild_operations', 0);
        $this->assertSame(0, $this->driver->writes);
    }

    /** @return list<array{string, string}> */
    public static function ineligibleRecruitment(): array
    {
        $premium = 'Premium is required to join this guild.';
        $level = 'The selected character does not meet the recruitment level.';

        return [['invitation', $premium], ['application', $premium], ['invitation', $level], ['application', $level]];
    }

    public function test_source_failure_rejects_recruitment_without_creating_grants_or_bridge_commands(): void
    {
        $this->guilds[1]->update(['recruitment_mode' => 'open']);
        $this->driver->recruitmentUnavailable = true;
        foreach (['invitation', 'application'] as $kind) {
            try {
                $recruitment = app(ManageGuildRecruitment::class);
                if ($kind === 'invitation') {
                    $recruitment->invite($this->user, $this->guilds[1], $this->target->name, '', $this->officer->id);
                } else {
                    $recruitment->apply($this->user, $this->guilds[1], $this->target->id, '');
                }
                $this->fail('Recruitment was saved without source verification.');
            } catch (GuildActionRejectedException $exception) {
                $this->assertSame('Guild recruitment requirements cannot currently be verified.',
                    $exception->getMessage());
            }
        }
        $this->assertDatabaseCount('guild_recruitment_requests', 0);
        $this->assertDatabaseCount('guild_operations', 0);
        $this->assertDatabaseCount('game_bridge_operations', 0);
    }

    public function test_source_preflight_receives_guild_requirements_and_does_not_trust_a_stale_local_level(): void
    {
        $this->guilds[1]->update(['recruitment_mode' => 'open', 'minimum_level' => 20, 'premium_required' => true]);
        $this->target->update(['level' => 1]);
        app(ManageGuildRecruitment::class)->apply($this->user, $this->guilds[1], $this->target->id, '');
        $requirements = $this->driver->lastRecruitmentRequirements;
        $this->assertNotNull($requirements);
        $this->assertSame('99', $requirements->characterId);
        $this->assertSame('100', $requirements->accountId);
        $this->assertSame(20, $requirements->minimumLevel);
        $this->assertTrue($requirements->premiumRequired);
        $this->assertDatabaseCount('guild_recruitment_requests', 1);
    }

    public function test_external_membership_supersedes_pending_grants_without_inventing_acceptance(): void
    {
        $invitation = $this->request(2, 'invitation');
        $application = $this->request(3, 'application');
        $this->membershipSnapshot();
        $this->artisan('game:sync:guilds')->assertSuccessful();
        $this->assertSame('superseded', $invitation->refresh()->state);
        $this->assertSame('superseded', $application->refresh()->state);
        $this->assertDatabaseMissing('guild_recruitment_requests', ['state' => 'accepted']);
        $this->assertSame(0, $this->bridge->sends);
    }

    public function test_snapshot_does_not_resolve_a_processing_admission_or_its_other_pending_grants(): void
    {
        $winner = $this->request(1, 'invitation');
        $other = $this->request(2, 'application');
        app(RequestGuildAdmission::class)->request($this->user, $winner);
        $this->membershipSnapshot();
        $this->artisan('game:sync:guilds')->assertSuccessful();
        $this->assertSame('processing', $winner->refresh()->state);
        $this->assertSame('pending', $other->refresh()->state);
        $this->assertDatabaseCount('guild_character_reservations', 1);
    }

    public function test_dry_run_and_failed_snapshot_never_retire_existing_grants(): void
    {
        $request = $this->request(2, 'invitation');
        $this->membershipSnapshot();
        $this->artisan('game:sync:guilds', ['--dry-run' => true])->assertSuccessful();
        $this->assertSame('pending', $request->refresh()->state);
        $this->driver->fail = true;
        $this->artisan('game:sync:guilds')->assertFailed();
        $this->assertSame('pending', $request->refresh()->state);
        $this->assertDatabaseMissing('guild_operations', ['action' => 'recruitment_superseded']);
        $this->driver->fail = false;
        $this->artisan('game:sync:guilds')->assertSuccessful();
        $this->assertSame('superseded', $request->refresh()->state);
    }

    public function test_competing_admission_and_new_cross_guild_invitation_are_blocked_while_processing(): void
    {
        $winner = $this->request(1, 'invitation');
        $other = $this->request(2, 'invitation');
        app(RequestGuildAdmission::class)->request($this->user, $winner);
        try {
            app(RequestGuildAdmission::class)->request($this->user, $other);
            $this->fail('A rival guild reserved the same target.');
        } catch (GuildActionRejectedException) {
            $this->assertSame('pending', $other->refresh()->state);
        }
        try {
            app(ManageGuildRecruitment::class)->invite($this->user, $this->guilds[3],
                $this->target->name, 'New invitation', $this->officer->id);
            $this->fail('A new grant appeared while source admission was unresolved.');
        } catch (GuildActionRejectedException) {
            $this->assertDatabaseCount('guild_recruitment_requests', 2);
        }
        $this->assertDatabaseCount('game_bridge_operations', 1);
        $this->assertSame(1, $this->bridge->sends);
    }

    #[DataProvider('unsuccessfulOutcomes')]
    public function test_non_successful_admission_does_not_close_other_grants(string $outcome): void
    {
        $winner = $this->request(1, 'invitation');
        $other = $this->request(2, 'application');
        $this->bridge->lostResponse = $outcome === 'unknown';
        app(RequestGuildAdmission::class)->request($this->user, $winner);
        $operation = GameBridgeOperation::query()->sole();
        if ($outcome === 'rejected') {
            $this->bridge->states[$operation->id] = 'rejected';
            app(ReconcileGameBridgeOperation::class)->run($operation);
        }
        $this->assertSame('pending', $other->refresh()->state);
        $this->assertDatabaseMissing('guild_operations', ['action' => 'recruitment_superseded']);
    }

    /** @return list<array{string}> */
    public static function unsuccessfulOutcomes(): array
    {
        return [['queued'], ['unknown'], ['rejected']];
    }

    public function test_failed_projection_keeps_grants_until_known_success_can_be_finalized(): void
    {
        $winner = $this->request(1, 'invitation');
        $other = $this->request(2, 'application');
        app(RequestGuildAdmission::class)->request($this->user, $winner);
        $operation = GameBridgeOperation::query()->sole();
        $this->bridge->states[$operation->id] = 'applied';
        $this->membershipSnapshot();
        $this->driver->fail = true;
        app(ReconcileGameBridgeOperation::class)->run($operation);
        $this->assertSame('processing', $winner->refresh()->state);
        $this->assertSame('pending', $other->refresh()->state);
        $this->assertNull($operation->refresh()->finalized_at);
        $this->driver->fail = false;
        app(ReconcileGameBridgeOperation::class)->run($operation);
        $this->assertSame('superseded', $other->refresh()->state);
        $this->assertSame(1, $this->bridge->sends);
    }

    public function test_local_finalization_failure_rolls_back_winner_and_all_sibling_closures(): void
    {
        $winner = $this->request(1, 'invitation');
        $other = $this->request(2, 'application');
        app(RequestGuildAdmission::class)->request($this->user, $winner);
        $operation = GameBridgeOperation::query()->sole();
        $this->bridge->states[$operation->id] = 'applied';
        $this->membershipSnapshot();
        $dispatcher = GuildOperation::getEventDispatcher();
        $this->assertNotNull($dispatcher);
        GuildOperation::setEventDispatcher(clone $dispatcher);
        GuildOperation::creating(static function (GuildOperation $record): void {
            if ($record->action === 'recruitment_superseded') {
                throw new RuntimeException('Injected closure audit failure.');
            }
        });
        try {
            app(ReconcileGameBridgeOperation::class)->run($operation);
            $this->assertSame('processing', $winner->refresh()->state);
            $this->assertSame('pending', $other->refresh()->state);
            $this->assertDatabaseCount('guild_character_reservations', 1);
            $this->assertNull($operation->refresh()->finalized_at);
        } finally {
            GuildOperation::setEventDispatcher($dispatcher);
        }
        app(ReconcileGameBridgeOperation::class)->run($operation);
        $this->assertSame('accepted', $winner->refresh()->state);
        $this->assertSame('superseded', $other->refresh()->state);
        $this->assertSame(1, $this->bridge->sends);
    }

    public function test_a_newer_grant_is_not_retired_using_a_snapshot_started_before_its_creation(): void
    {
        $old = $this->request(2, 'invitation');
        $this->membershipSnapshot();
        $this->driver->beforeGuildRead = function (): void {
            $this->driver->beforeGuildRead = null;
            $this->request(3, 'application');
        };
        $this->artisan('game:sync:guilds')->assertSuccessful();
        $late = GuildRecruitmentRequest::query()->where('guild_id', $this->guilds[3]->id)->sole();
        $this->assertSame('superseded', $old->refresh()->state);
        $this->assertSame('pending', $late->refresh()->state);
        $this->artisan('game:sync:guilds')->assertSuccessful();
        $this->assertSame('superseded', $late->refresh()->state);
    }

    public function test_leaving_a_guild_does_not_revive_old_grants_and_new_grants_can_be_created(): void
    {
        $old = $this->request(2, 'invitation');
        $this->membershipSnapshot();
        $this->artisan('game:sync:guilds')->assertSuccessful();
        $datasets = $this->driver->guilds->datasets;
        $datasets['memberships'] = [];
        $this->driver->guilds = new GameGuildSnapshotData($datasets);
        $this->artisan('game:sync:guilds')->assertSuccessful();
        $this->assertSame('superseded', $old->refresh()->state);
        app(ManageGuildRecruitment::class)->invite($this->user, $this->guilds[2],
            $this->target->name, 'Fresh invitation', $this->officer->id);
        $this->assertSame(1, GuildRecruitmentRequest::query()->where('state', 'pending')->count());
    }

    public function test_owner_changes_retire_known_grants_but_never_guess_a_legacy_owner(): void
    {
        $known = $this->request(2, 'invitation');
        $legacy = $this->request(3, 'invitation');
        $legacy->update(['target_account_id' => null]);
        $this->target->update(['external_account_id' => '200']);
        $this->artisan('game:guilds:expire-requests')->assertSuccessful();
        $this->assertSame('superseded', $known->refresh()->state);
        $this->assertSame('ownership_changed', $known->superseded_reason);
        $this->assertSame('pending', $legacy->refresh()->state);
        $newOwner = User::factory()->create();
        $newOwner->gameAccountLinks()->create(['server_key' => 'primary', 'driver_key' => 'guild-test',
            'driver_profile' => 'test', 'external_account_id' => '200', 'status' => 'active']);
        $this->actingAs($newOwner);
        Livewire::test(AccountGuilds::class)->assertViewHas('requests',
            fn ($page): bool => $page->getCollection()->pluck('id')->all() === [$legacy->id]);
    }

    public function test_deleted_character_and_disappeared_guild_have_system_closure_reasons(): void
    {
        $deleted = $this->request(2, 'invitation');
        $this->target->forceFill(['deletion_pending' => true])->save();
        $this->artisan('game:guilds:expire-requests')->assertSuccessful();
        $this->assertSame('character_deletion', $deleted->refresh()->superseded_reason);
        $this->target->forceFill(['deletion_pending' => false])->save();
        $unavailable = $this->request(3, 'application');
        $datasets = $this->driver->guilds->datasets;
        $datasets['guilds'] = array_values(array_filter($datasets['guilds'], fn ($row) => $row['external_id'] !== '3'));
        $this->driver->guilds = new GameGuildSnapshotData($datasets);
        $this->artisan('game:sync:guilds')->assertSuccessful();
        $this->assertSame('guild_unavailable', $unavailable->refresh()->superseded_reason);
        $this->assertNull($unavailable->cancelled_by_character_id);
    }

    public function test_closed_recruitment_preserves_grants_and_late_success_remains_accepted(): void
    {
        $closed = $this->request(2, 'application');
        $this->guilds[2]->update(['recruitment_mode' => 'closed']);
        $this->artisan('game:sync:guilds')->assertSuccessful();
        $this->assertSame('pending', $closed->refresh()->state);
        $winner = $this->request(1, 'invitation');
        app(RequestGuildAdmission::class)->request($this->user, $winner);
        $operation = GameBridgeOperation::query()->sole();
        $winner->update(['expires_at' => now()->subSecond()]);
        $this->bridge->states[$operation->id] = 'applied';
        $this->membershipSnapshot();
        app(ReconcileGameBridgeOperation::class)->run($operation);
        $this->assertSame('accepted', $winner->refresh()->state);
        $this->assertSame('superseded', $closed->refresh()->state);
    }

    #[DataProvider('permanentSourceRejections')]
    public function test_permanent_source_rejection_retires_only_invalidated_grants(string $code,
        string $otherState): void
    {
        $winner = $this->request(1, 'invitation');
        $other = $this->request(2, 'application');
        app(RequestGuildAdmission::class)->request($this->user, $winner);
        $operation = GameBridgeOperation::query()->sole();
        $this->bridge->states[$operation->id] = 'rejected';
        $this->bridge->resultCodes[$operation->id] = $code;
        app(ReconcileGameBridgeOperation::class)->run($operation);
        $this->assertSame('superseded', $winner->refresh()->state);
        $this->assertSame($otherState, $other->refresh()->state);
        $this->assertSame($code === 'guild_changed' ? 'guild_unavailable' : $code, $winner->superseded_reason);
        $this->assertSame($operation->id, $winner->bridge_operation_id);
        $this->assertNotNull($operation->refresh()->finalized_at);
    }

    /** @return list<array{string, string}> */
    public static function permanentSourceRejections(): array
    {
        return [['already_member', 'superseded'], ['ownership_changed', 'superseded'], ['guild_changed', 'pending']];
    }

    public function test_other_source_scopes_and_terminal_history_are_not_rewritten(): void
    {
        $foreign = $this->guilds[2]->replicate();
        $foreign->forceFill(['driver_profile' => 'other-profile'])->save();
        $untouched = GuildRecruitmentRequest::query()->create(['guild_id' => $foreign->id, 'character_id' => '99',
            'kind' => 'invitation', 'state' => 'pending', 'expires_at' => now()->addWeek()]);
        $historical = $this->request(2, 'application');
        $historical->update(['state' => 'rejected', 'active_key' => null, 'decided_at' => now()->subDay()]);
        $original = $historical->refresh()->getRawOriginal();
        $this->membershipSnapshot();
        $this->artisan('game:sync:guilds')->assertSuccessful();
        $this->assertSame('pending', $untouched->refresh()->state);
        $this->assertSame($original, $historical->refresh()->getRawOriginal());
    }

    public function test_duplicate_invites_from_different_actors_and_invite_application_collision_preserve_first(): void
    {
        $this->guilds[1]->update(['recruitment_mode' => 'open']);
        $vice = $this->character('43', 'Vice Knight');
        $vice->update(['external_account_id' => '200']);
        $otherUser = User::factory()->create();
        $otherUser->gameAccountLinks()->create(['server_key' => 'primary', 'driver_key' => 'guild-test',
            'driver_profile' => 'test', 'external_account_id' => '200', 'status' => 'active']);
        $this->driver->characterRoles = ['42' => 'leader', '43' => 'vice_leader'];
        $recruitment = app(ManageGuildRecruitment::class);
        $recruitment->invite($this->user, $this->guilds[1], $this->target->name, 'First message', $this->officer->id);
        try {
            $recruitment->invite($otherUser, $this->guilds[1], $this->target->name, 'Second message', $vice->id);
            $this->fail('A second inviter replaced the original invitation.');
        } catch (GuildActionRejectedException) {
            $this->assertSame('First message', GuildRecruitmentRequest::query()->sole()->message);
        }
        try {
            $recruitment->apply($this->user, $this->guilds[1], $this->target->id, 'Application');
            $this->fail('An application was created alongside an invitation to the same guild.');
        } catch (GuildActionRejectedException) {
            $this->assertDatabaseCount('guild_recruitment_requests', 1);
            $this->assertSame('42', GuildRecruitmentRequest::query()->sole()->invited_by_character_id);
        }
    }

    public function test_superseded_requests_have_visible_reasons_and_no_accept_actions(): void
    {
        $request = $this->request(2, 'invitation');
        $this->membershipSnapshot();
        $this->artisan('game:sync:guilds')->assertSuccessful();
        $this->actingAs($this->user);
        Livewire::test(AccountGuilds::class)->assertSee('No longer applicable')
            ->assertSee('The character has joined')->assertSee('Guild 1')->assertSee('No longer applicable since')
            ->assertSeeHtml('href="'.public_route('guilds.show', ['guildId' => $this->guilds[1]->id]).'"')
            ->assertDontSee('Accept invitation');
        $this->assertSame('superseded', $request->refresh()->state);
    }

    public function test_closure_guild_link_is_localized_escaped_and_removed_for_unavailable_destinations(): void
    {
        $request = $this->request(2, 'invitation');
        $this->membershipSnapshot();
        $this->artisan('game:sync:guilds')->assertSuccessful();
        $request->refresh()->update(['superseded_guild_name' => '<script>alert(1)</script>']);
        app()->setLocale('pl');
        $render = fn () => $this->blade('<x-guild.recruitment-closure :request="$request" />',
            ['request' => $request->refresh()->load('supersedingGuild')]);
        $render()->assertSee('/pl/guilds/'.$this->guilds[1]->id, false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)->assertDontSee('<script>', false);
        $this->guilds[1]->update(['source_missing_at' => now()]);
        $render()->assertDontSee('<a', false)->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
        $this->guilds[1]->update(['source_missing_at' => null]);
        config()->set('game-guilds.enabled', false);
        $render()->assertDontSee('<a', false);
    }

    public function test_unapproved_invitation_proposals_stay_private_after_system_closure(): void
    {
        $proposal = $this->request(2, 'invitation', 'officer_review');
        $proposal->update(['message' => 'Private officer review proposal']);
        $this->membershipSnapshot();
        $this->artisan('game:sync:guilds')->assertSuccessful();
        $this->assertSame('superseded', $proposal->refresh()->state);
        $this->assertSame('officer_review', $proposal->superseded_from_state);
        $this->actingAs($this->user);
        Livewire::test(AccountGuilds::class)->assertDontSee('Private officer review proposal');
        $this->assertSame(0, app(ListAccountGuildRecruitment::class)
            ->getPage($this->user, GameCharacter::query()->whereKey($this->target->id)->get(), 1)->total());
    }

    private function membershipSnapshot(): void
    {
        $datasets = $this->driver->guilds->datasets;
        $datasets['memberships'] = [['external_id' => '99', 'character_id' => '99',
            'guild_id' => '1', 'rank_id' => '1', 'nick' => '']];
        $this->driver->guilds = new GameGuildSnapshotData($datasets);
    }

    private function character(string $id, string $name): GameCharacter
    {
        return GameCharacter::query()->create(['server_key' => 'primary', 'driver_key' => 'guild-test',
            'driver_profile' => 'test', 'external_character_id' => $id, 'external_account_id' => '100',
            'name' => $name, 'name_normalized' => mb_strtolower($name), 'level' => 25, 'experience' => '4200',
            'vocation_key' => '4', 'sex_key' => 'male', 'visible' => true, 'privileged' => false]);
    }

    private function request(int $guild, string $kind, string $state = 'pending',
        string $character = '99'): GuildRecruitmentRequest
    {
        return GuildRecruitmentRequest::query()->create(['guild_id' => $this->guilds[$guild]->id,
            'character_id' => $character, 'user_id' => $this->user->id, 'kind' => $kind, 'state' => $state,
            'target_account_id' => '100',
            'active_key' => $this->guilds[$guild]->id.':'.$character, 'message' => 'Original message',
            'expires_at' => now()->addWeek()]);
    }
}
