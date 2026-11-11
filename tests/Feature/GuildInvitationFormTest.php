<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameDriver\GameDriverRegistry;
use App\Application\GameGuild\Data\GameGuildSnapshotData;
use App\Domain\Auth\PublicUserStatus;
use App\Livewire\Public\GameGuild\GuildInvitationForm;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GameGuildMembership;
use App\Models\GameGuild\GuildRecruitmentRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\GameDriver\FakeGuildDriver;
use Tests\TestCase;

class GuildInvitationFormTest extends TestCase
{
    use RefreshDatabase;

    private FakeGuildDriver $driver;

    private User $user;

    private GameGuild $guild;

    private GameCharacter $leader;

    private GameCharacter $member;

    private GameCharacter $target;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set(['game-driver.driver' => 'guild-test', 'game-driver.profile' => 'test',
            'game-guilds.enabled' => true, 'game-guilds.management_enabled' => true]);
        $this->driver = new FakeGuildDriver;
        $this->driver->characterRolesByGuild = ['1' => ['42' => 'leader', '43' => 'member']];
        $this->driver->guilds = new GameGuildSnapshotData(['guilds' => [['external_id' => '1', 'name' => 'Knights',
            'leader_id' => '42', 'creationdata' => 1000]], 'ranks' => [], 'memberships' => [], 'invites' => []]);
        app(GameDriverRegistry::class)->register('guild-test', fn () => $this->driver);
        $this->artisan('game:sync:guilds')->assertSuccessful();
        $this->guild = GameGuild::query()->sole();
        $this->user = User::factory()->create();
        $this->user->gameAccountLinks()->create(['server_key' => 'primary', 'driver_key' => 'guild-test',
            'driver_profile' => 'test', 'external_account_id' => '100', 'status' => 'active']);
        $this->leader = $this->character('42', '100', 'Guild Leader');
        $this->member = $this->character('43', '100', 'Guild Member');
        $this->target = $this->character('99', '200', 'Invited Knight');
    }

    public function test_profile_cta_is_hidden_for_guests_and_accounts_without_authorized_characters(): void
    {
        $this->get('/characters/Invited%20Knight')->assertOk()->assertDontSee('Invite to guild');
        $this->actingAs(User::factory()->create());
        $this->get('/characters/Invited%20Knight')->assertOk()->assertDontSee('Invite to guild');
        Livewire::test(GuildInvitationForm::class, $this->modal())->call('openModal')->assertForbidden();
        $this->actingAs($this->user);
        $this->get('/characters/Invited%20Knight')->assertOk()->assertSee('Invite to guild');
        $this->guild->update(['recruitment_mode' => 'closed']);
        $this->get('/characters/Invited%20Knight')->assertOk()->assertDontSee('Invite to guild');
        $this->assertDatabaseCount('guild_recruitment_requests', 0);
    }

    public function test_modal_targets_the_profile_character_and_requires_explicit_inviter_selection(): void
    {
        $this->actingAs($this->user);
        $form = Livewire::test(GuildInvitationForm::class, $this->modal());
        $form->call('invite')->assertStatus(409);
        $form = Livewire::test(GuildInvitationForm::class, $this->modal());
        $form->call('openModal')->assertSet('showModal', true)->assertSee('Invited Knight')
            ->assertSee('Guild Leader')->assertSee('Knights')->assertDontSee('Guild Member')
            ->call('invite')->assertHasErrors('inviterCharacterId');
        $form->set('inviterCharacterId', $this->leader->id)->set('characterName', 'Forged Target')
            ->set('message', '<script>alert(1)</script>')->call('invite')->assertHasNoErrors()
            ->assertSee('Invitation recorded.')->assertDispatched('guild-invitation-sent');
        $request = GuildRecruitmentRequest::query()->sole();
        $this->assertSame('99', $request->character_id);
        $this->assertSame('42', $request->invited_by_character_id);
        $this->assertSame('pending', $request->state);
        $form->call('invite')->assertStatus(409);
        $this->assertDatabaseCount('guild_recruitment_requests', 1);
    }

    public function test_modal_resets_fields_and_errors_when_closed_and_reopened(): void
    {
        $this->actingAs($this->user);
        Livewire::test(GuildInvitationForm::class, $this->modal())->call('openModal')
            ->call('invite')->assertHasErrors('inviterCharacterId')
            ->set('message', 'Old message')->set('inviterCharacterId', $this->leader->id)->call('closeModal')
            ->assertSet('showModal', false)->assertSet('message', '')->assertSet('inviterCharacterId', null)
            ->call('openModal')->assertHasNoErrors()->assertSet('statusMessage', null);
    }

    #[DataProvider('invalidInviters')]
    public function test_modal_rejects_ineligible_or_forged_inviter_ids(string $kind): void
    {
        $this->actingAs($this->user);
        $id = match ($kind) {
            'member' => $this->member->id,
            'foreign' => $this->target->id,
            default => 99999,
        };
        Livewire::test(GuildInvitationForm::class, $this->modal())->call('openModal')
            ->set('inviterCharacterId', $id)->call('invite')->assertForbidden();
        $this->assertDatabaseCount('guild_recruitment_requests', 0);
    }

    /** @return list<array{string}> */
    public static function invalidInviters(): array
    {
        return [['member'], ['foreign'], ['missing']];
    }

    #[DataProvider('changedEligibility')]
    public function test_current_eligibility_is_rechecked_before_invitation_is_recorded(string $change): void
    {
        $this->actingAs($this->user);
        $form = Livewire::test(GuildInvitationForm::class, $this->modal())->call('openModal')
            ->set('inviterCharacterId', $this->leader->id);
        match ($change) {
            'closed' => $this->guild->update(['recruitment_mode' => 'closed']),
            'role' => $this->driver->characterRolesByGuild = ['1' => ['42' => 'member']],
            'banned' => $this->user->update(['status' => PublicUserStatus::Banned]),
            'unverified' => $this->user->forceFill(['email_verified_at' => null])->save(),
            'deleted' => $this->leader->forceFill(['deletion_pending' => true])->save(),
            'hidden-target' => $this->target->forceFill(['public_visible' => false])->save(),
            'membership' => $this->membership($this->target, $this->guild),
            default => config()->set('game-guilds.management_enabled', false),
        };
        $form->call('invite')->assertForbidden();
        $this->assertDatabaseCount('guild_recruitment_requests', 0);
        $this->assertDatabaseCount('guild_operations', 0);
    }

    /** @return list<array{string}> */
    public static function changedEligibility(): array
    {
        return array_map(static fn (string $change): array => [$change],
            ['closed', 'role', 'banned', 'unverified', 'deleted', 'hidden-target', 'membership', 'disabled']);
    }

    public function test_member_proposal_remains_subject_to_officer_review(): void
    {
        $this->guild->update(['inviter_role' => 'member']);
        $this->actingAs($this->user);
        Livewire::test(GuildInvitationForm::class, $this->modal())->call('openModal')
            ->set('inviterCharacterId', $this->member->id)->call('invite')->assertHasNoErrors();
        $this->assertSame('officer_review', GuildRecruitmentRequest::query()->sole()->state);
    }

    public function test_profile_stays_available_when_optional_source_authority_is_unavailable(): void
    {
        $this->actingAs($this->user);
        $this->driver->failAuthority = true;
        $this->get('/characters/Invited%20Knight')->assertOk()->assertSee('Invited Knight')
            ->assertDontSee('Invite to guild');
        $this->assertDatabaseCount('guild_recruitment_requests', 0);
    }

    public function test_profile_cta_respects_member_invitation_permission_without_trusting_cached_leadership(): void
    {
        $this->actingAs($this->user);
        $this->driver->characterRolesByGuild['1'] = ['42' => 'member', '43' => 'member'];
        $this->get('/characters/Invited%20Knight')->assertOk()->assertDontSee('Invite to guild');
        $this->guild->update(['inviter_role' => 'member']);
        $this->get('/characters/Invited%20Knight')->assertOk()->assertSee('Invite to guild');
    }

    public function test_explicit_character_selection_determines_which_guild_sends_the_invitation(): void
    {
        $otherGuild = $this->guild->replicate();
        $otherGuild->forceFill(['external_id' => '2', 'leader_id' => '44', 'name' => 'Other Knights',
            'name_normalized' => 'other knights'])->save();
        $otherLeader = $this->character('44', '100', 'Other Leader');
        $this->driver->characterRolesByGuild['2'] = ['44' => 'leader'];
        $this->actingAs($this->user);
        Livewire::test(GuildInvitationForm::class, $this->modal())->call('openModal')
            ->assertSee('Other Knights')->assertSee('Knights')
            ->set('inviterCharacterId', $otherLeader->id)->call('invite')->assertHasNoErrors();
        $request = GuildRecruitmentRequest::query()->sole();
        $this->assertSame($otherGuild->id, $request->guild_id);
        $this->assertSame('44', $request->invited_by_character_id);
    }

    public function test_profile_target_cannot_be_replaced_by_a_livewire_property_update(): void
    {
        $this->actingAs($this->user);
        $this->expectException(CannotUpdateLockedPropertyException::class);
        Livewire::test(GuildInvitationForm::class, $this->modal())->set('targetCharacterName', 'Another Player');
    }

    /** @return array{modal: bool, targetCharacterName: string} */
    private function modal(): array
    {
        return ['modal' => true, 'targetCharacterName' => $this->target->name];
    }

    private function character(string $id, string $account, string $name): GameCharacter
    {
        return GameCharacter::query()->create(['server_key' => 'primary', 'driver_key' => 'guild-test',
            'driver_profile' => 'test', 'external_character_id' => $id, 'external_account_id' => $account,
            'name' => $name, 'name_normalized' => mb_strtolower($name), 'level' => 25, 'experience' => '4200',
            'vocation_key' => '4', 'sex_key' => 'male', 'visible' => true, 'privileged' => false]);
    }

    private function membership(GameCharacter $character, GameGuild $guild): bool
    {
        GameGuildMembership::query()->create(['server_key' => 'primary', 'driver_key' => 'guild-test',
            'driver_profile' => 'test', 'external_id' => $character->external_character_id,
            'character_id' => $character->external_character_id, 'guild_id' => $guild->external_id,
            'data' => ['rank_id' => '1'], 'last_sync_run_id' => 1, 'observed_at' => now()]);

        return true;
    }
}
