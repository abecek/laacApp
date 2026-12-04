<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameAccount\ReadGameAccountDashboard;
use App\Application\GameDriver\GameDriverRegistry;
use App\Application\GameGuild\Admin\ListAdminGuildMembers;
use App\Application\GameGuild\Data\GameGuildSnapshotData;
use App\Application\GameGuild\GuildQueries;
use App\Application\GameGuild\Recruitment\ManageGuildRecruitment;
use App\Application\GameGuild\Recruitment\ReadRecruitmentCharacters;
use App\Application\GameGuild\Settings\GuildDescriptionValidator;
use App\Application\GameGuild\Settings\ManageGuildSettings;
use App\Domain\Auth\AdminRoleKey;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Filament\Resources\AdminUsers\AdminUserResource;
use App\Filament\Resources\GameGuilds\GameGuildResource;
use App\Filament\Resources\GameGuilds\Pages\EditGameGuild;
use App\Filament\Resources\GameGuilds\Pages\ListGameGuilds;
use App\Filament\Resources\GameGuilds\Pages\ViewGameGuild;
use App\Filament\Resources\GameGuilds\RelationManagers\MembershipsRelationManager;
use App\Filament\Resources\GameGuilds\RelationManagers\OperationsRelationManager;
use App\Filament\Resources\GuildOperations\Pages\ListGuildOperations;
use App\Filament\Resources\PublicUsers\PublicUserResource;
use App\Livewire\Public\GameGuild\AccountGuilds;
use App\Livewire\Public\GameGuild\GuildApplicationForm;
use App\Livewire\Public\GameGuild\GuildInvitationForm;
use App\Livewire\Public\GameGuild\GuildManagement;
use App\Livewire\Public\GameGuild\GuildRecruitment;
use App\Models\AdminUser;
use App\Models\Auth\AdminRole;
use App\Models\GameBan\GameAccountBan;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GameGuildInvite;
use App\Models\GameGuild\GameGuildMembership;
use App\Models\GameGuild\GameGuildRank;
use App\Models\GameGuild\GuildOperation;
use App\Models\GameGuild\GuildRecruitmentRequest;
use App\Models\User;
use Database\Seeders\AdminRoleSeeder;
use DOMDocument;
use DOMXPath;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Schemas\Components\Section;
use Filament\Tables\Contracts\HasTable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\GameDriver\FakeGuildDriver;
use Tests\TestCase;

class GuildCatalogTest extends TestCase
{
    use RefreshDatabase;

    private FakeGuildDriver $driver;

    private GameGuild $guild;

    private User $user;

    private GameCharacter $character;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set(['game-driver.driver' => 'guild-test', 'game-driver.profile' => 'test']);
        $this->driver = new FakeGuildDriver;
        app(GameDriverRegistry::class)->register('guild-test', fn () => $this->driver);
        $this->driver->guilds = new GameGuildSnapshotData(['guilds' => [['external_id' => '1', 'name' => 'Knights',
            'leader_id' => '42', 'creationdata' => 1000]], 'ranks' => [], 'memberships' => [], 'invites' => []]);
        $this->artisan('game:sync:guilds')->assertSuccessful();
        $this->guild = GameGuild::query()->sole();
        $this->user = User::factory()->create();
        $this->user->gameAccountLinks()->create(['server_key' => 'primary', 'driver_key' => 'guild-test',
            'driver_profile' => 'test', 'external_account_id' => '100', 'status' => 'active']);
        $this->character = GameCharacter::query()->create(['server_key' => 'primary', 'driver_key' => 'guild-test',
            'driver_profile' => 'test', 'external_character_id' => '42', 'external_account_id' => '100',
            'name' => 'Test Knight', 'name_normalized' => 'test knight', 'level' => 25, 'experience' => '4200',
            'vocation_key' => '4', 'vocation_name' => 'Knight', 'sex_key' => 'male', 'visible' => true,
            'privileged' => false]);
    }

    #[DataProvider('publicPremiumRequirements')]
    public function test_public_guild_profile_shows_premium_joining_requirement(
        bool $required,
        string $prefix,
        string $label,
        string $answer,
    ): void {
        $this->guild->update(['premium_required' => $required]);
        $response = $this->get($prefix.'/guilds/'.$this->guild->id)->assertOk()->assertSee($label);
        $html = $response->getContent();
        $this->assertIsString($html);
        $document = new DOMDocument;
        $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        $value = (new DOMXPath($document))->evaluate(
            'normalize-space(//header//dt[normalize-space()="'.$label.'"]/following-sibling::dd[1])',
        );
        $this->assertSame($answer, $value);
    }

    /** @return list<array{bool, string, string, string}> */
    public static function publicPremiumRequirements(): array
    {
        return [[true, '', 'Premium required to join', 'Yes'], [false, '', 'Premium required to join', 'No'],
            [true, '/pl', 'Premium wymagane do dołączenia', 'Tak'],
            [false, '/pl', 'Premium wymagane do dołączenia', 'Nie'],
            [true, '/br', 'Premium necessário para entrar', 'Sim'],
            [false, '/br', 'Premium necessário para entrar', 'Não']];
    }

    #[DataProvider('publicBanCases')]
    public function test_guild_member_badge_respects_public_ban_rules(string $condition, bool $expected): void
    {
        $this->freezeTime();
        GameGuildMembership::query()->create(['server_key' => 'primary', 'driver_key' => 'guild-test',
            'driver_profile' => 'test', 'external_id' => '42', 'guild_id' => '1', 'character_id' => '42',
            'data' => ['rank_id' => '10'], 'last_sync_run_id' => 1, 'observed_at' => now()]);
        config()->set('game-account-bans.public_badge', $condition !== 'disabled');
        GameAccountBan::query()->create(['server_key' => 'primary',
            'driver_key' => $condition === 'foreign' ? 'other' : 'guild-test', 'driver_profile' => 'test',
            'external_account_id' => '100', 'reason' => 'Private reason must not be public', 'banned_at' => time(),
            'expires_at' => match ($condition) {
                'temporary' => time() + 3600, 'expired' => time() - 1, default => 0,
            }, 'source_fingerprint' => str_repeat('a', 64),
            'observed_at' => match ($condition) {
                'stale' => now()->subDay(), 'future' => now()->addMinute(), default => now(),
            }]);
        $member = app(GuildQueries::class)->memberPage($this->guild, 1, 25)->items()[0];
        $this->assertSame($expected, $member->banned);
        $this->get('/guilds/'.$this->guild->id)->assertOk()->assertSee('Status unavailable')
            ->assertSee('Online information is missing or outdated.')
            ->assertDontSee('Private reason must not be public');
    }

    /** @return list<array{string, bool}> */
    public static function publicBanCases(): array
    {
        return [['permanent', true], ['temporary', true], ['expired', false], ['stale', false],
            ['future', false], ['disabled', false], ['foreign', false]];
    }

    #[DataProvider('creationUnavailableCases')]
    public function test_create_guild_button_is_disabled_with_an_explanation(string $condition, string $reason): void
    {
        config()->set('game-guilds.creation_cooldown_hours', 24);
        $this->actingAs($this->user);
        if ($condition === 'membership') {
            GameGuildMembership::query()->create(['server_key' => 'primary', 'driver_key' => 'guild-test',
                'driver_profile' => 'test', 'external_id' => '42', 'guild_id' => '1', 'character_id' => '42',
                'data' => ['rank_id' => '10'], 'last_sync_run_id' => 1, 'observed_at' => now()]);
        } elseif ($condition === 'level') {
            config()->set('game-guilds.minimum_level', 26);
        } elseif ($condition === 'deleting') {
            $this->character->forceFill(['deletion_pending' => true])->save();
        } elseif ($condition === 'protected') {
            $this->character->update(['privileged' => true]);
        } elseif ($condition === 'unavailable') {
            $this->driver->fail = true;
        } elseif (in_array($condition, ['prepared', 'unknown', 'game_committed'], true)) {
            GuildOperation::query()->create(['server_key' => 'primary', 'driver_key' => 'guild-test',
                'driver_profile' => 'test', 'operation_key' => (string) Str::ulid(),
                'user_id' => $this->user->id, 'action' => 'create', 'state' => $condition, 'payload' => []]);
        } else {
            $this->driver->rejection = $reason;
        }
        Livewire::test(AccountGuilds::class)->assertSet('statusMessage', null)
            ->assertViewHas('creationUnavailableReason', $reason)
            ->assertSee('id="guild-creation-unavailable"', false)->assertSee($reason)
            ->assertDontSee(public_route('account.guilds.create'), false);
        $this->assertSame(0, $this->driver->writes);
    }

    public function test_create_guild_button_is_enabled_when_at_least_one_character_qualifies(): void
    {
        $this->actingAs($this->user);
        $other = $this->character->replicate();
        $other->external_character_id = '43';
        $other->level = 1;
        $other->save();
        Livewire::test(AccountGuilds::class)->assertViewHas('creationUnavailableReason', null)
            ->assertSee(public_route('account.guilds.create'), false)
            ->assertDontSee('id="guild-creation-unavailable"', false);
        $this->assertSame(0, $this->driver->writes);
        $this->assertDatabaseCount('guild_operations', 0);
    }

    /** @return list<array{string, string}> */
    public static function creationUnavailableCases(): array
    {
        return [
            ['membership', 'You have no available characters without a guild.'],
            ['deleting', 'You have no available characters without a guild.'],
            ['protected', 'You have no available characters without a guild.'],
            ['level', 'You need a character without a guild at level 26 or higher.'],
            ['premium', 'Premium is required to create a guild.'],
            ['age', 'The selected character is too new to create a guild.'],
            ['limit', 'The account has reached its guild leadership limit.'],
            ['offline', 'The selected character must be offline and without a guild.'],
            ['banned', 'The game account is banned.'],
            ['prepared', 'A guild creation is awaiting confirmation.'],
            ['unknown', 'A guild creation is awaiting confirmation.'],
            ['game_committed', 'The guild creation cooldown is still active.'],
            ['unavailable', 'Guild creation requirements could not be checked. Try again later.'],
        ];
    }

    public function test_public_catalog_profile_and_localized_routes_render_without_source_reads(): void
    {
        $this->driver->fail = true;
        $this->get('/guilds')->assertOk()->assertSee('Knights');
        $this->get('/pl/guilds')->assertOk()->assertSee('Knights');
        $this->get('/guilds/'.$this->guild->id)->assertOk()->assertSee('Knights');
        $this->get('/guilds/wars')->assertOk();
        config()->set('game-guilds.wars_enabled', false);
        $this->get('/guilds/wars')->assertNotFound();
        $this->get('/guilds/'.$this->guild->id)->assertOk();
        config()->set('game-guilds.enabled', false);
        $this->get('/guilds')->assertNotFound();
        $this->get('/guilds/'.$this->guild->id)->assertNotFound();
    }

    public function test_settings_are_plain_text_audited_and_require_fresh_source_leadership(): void
    {
        $input = ['description' => '<script>alert(1)</script>', 'recruitment_mode' => 'open',
            'inviter_role' => 'member', 'minimum_level' => 20, 'premium_required' => false];
        app(ManageGuildSettings::class)->update($this->user, $this->guild, $input);
        $this->get('/guilds/'.$this->guild->id)->assertOk()->assertSee('&lt;script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false);
        $this->assertDatabaseHas('guild_operations', ['action' => 'settings', 'user_id' => $this->user->id]);
        $this->driver->role = 'outsider';
        $this->expectException(AuthorizationException::class);
        app(ManageGuildSettings::class)->update($this->user, $this->guild, $input);
    }

    public function test_catalog_uses_only_short_description_and_profile_keeps_the_full_escaped_text(): void
    {
        $this->guild->update(['short_description' => '<b>Short motto</b>',
            'description' => '<script>Full guild story</script>']);
        $this->get('/guilds')->assertOk()->assertSee('&lt;b&gt;Short motto&lt;/b&gt;', false)
            ->assertDontSee('Full guild story')->assertDontSee('<b>Short motto</b>', false);
        $this->get('/guilds/'.$this->guild->id)->assertOk()
            ->assertSee('&lt;script&gt;Full guild story&lt;/script&gt;', false)
            ->assertDontSee('<script>Full guild story</script>', false);
        $this->guild->update(['short_description' => null]);
        $this->get('/guilds')->assertOk()->assertDontSee('Full guild story');
    }

    public function test_leader_form_uses_configured_character_limits_and_both_descriptions_survive_sync(): void
    {
        config()->set(['game-guilds.short_description_maximum_length' => 4,
            'game-guilds.description_maximum_length' => 10]);
        $this->guild->update(['short_description' => 'Old', 'description' => 'Old story']);
        $this->actingAs($this->user);
        $form = Livewire::test(GuildManagement::class, ['guildId' => $this->guild->id])
            ->assertSet('shortDescription', 'Old')->assertSet('description', 'Old story')
            ->assertSee('maxlength="4"', false)->assertSee('maxlength="10"', false);
        $form->set('shortDescription', 'ąąąąą')->call('save')->assertHasErrors('short_description');
        $form->set('shortDescription', 'ąąąą')->set('description', str_repeat('界', 11))
            ->call('save')->assertHasErrors('description');
        $form->set('description', str_repeat('界', 10))->call('save')->assertHasNoErrors();
        $operation = GuildOperation::query()->where('action', 'settings')->sole();
        $this->assertSame('ąąąą', $operation->payload['after']['short_description']);
        $this->assertSame('Old', $operation->payload['before']['short_description']);
        $this->artisan('game:sync:guilds')->assertSuccessful();
        $this->assertSame('ąąąą', $this->guild->refresh()->short_description);
        $this->assertSame(str_repeat('界', 10), $this->guild->description);
    }

    #[DataProvider('invalidDescriptionLimits')]
    public function test_description_configuration_cannot_exceed_storage_bounds(string $key, int $value): void
    {
        config()->set('game-guilds.'.$key, $value);
        $this->expectException(InvalidArgumentException::class);
        app(GuildDescriptionValidator::class)->validate([]);
    }

    /** @return list<array{string, int}> */
    public static function invalidDescriptionLimits(): array
    {
        return [['short_description_maximum_length', 256], ['short_description_maximum_length', 0],
            ['description_maximum_length', 16001], ['description_maximum_length', 0]];
    }

    public function test_applications_are_deduplicated_and_admission_is_explicitly_blocked(): void
    {
        config()->set('game-guilds.account_burst', 100); // This matrix tests grant rules, not request pacing.
        $this->guild->update(['recruitment_mode' => 'open']);
        $recruitment = app(ManageGuildRecruitment::class);
        $recruitment->apply($this->user, $this->guild, $this->character->id, 'Hello!');
        $this->assertSame('Hello!', GuildOperation::query()->where('action', 'recruitment_application')
            ->sole()->payload['after']['message']);
        $request = GuildRecruitmentRequest::query()->sole();
        try {
            $recruitment->apply($this->user, $this->guild, $this->character->id, 'Again');
            $this->fail('A duplicate pending request was accepted.');
        } catch (GuildActionRejectedException) {
            $this->assertDatabaseCount('guild_recruitment_requests', 1);
        }
        try {
            $recruitment->decide($this->user, $request, 'accept');
            $this->fail('Engine membership was changed without integration.');
        } catch (GuildActionRejectedException) {
            $this->assertSame('pending', $request->refresh()->state);
            $this->assertSame(0, $this->driver->writes);
        }
        $recruitment->decide($this->user, $request, 'cancel');
        $this->assertNull($request->refresh()->active_key);
        $payload = GuildOperation::query()->where('action', 'recruitment_cancel')->sole()->payload;
        $this->assertSame('pending', $payload['before']['state']);
        $this->assertSame('cancelled', $payload['after']['state']);
    }

    public function test_member_invitations_require_officer_review_and_closed_recruitment_rejects_them(): void
    {
        $this->guild->update(['recruitment_mode' => 'invitation_only', 'inviter_role' => 'member']);
        $this->driver->role = 'member';
        $recruitment = app(ManageGuildRecruitment::class);
        $recruitment->invite($this->user, $this->guild, 'Test Knight', 'Join us', $this->character->id);
        $request = GuildRecruitmentRequest::query()->sole();
        $this->assertSame('officer_review', $request->state);
        $this->driver->role = 'vice_leader';
        $recruitment->decide($this->user, $request, 'approve_invitation');
        $this->assertSame('pending', $request->refresh()->state);
        $this->guild->update(['recruitment_mode' => 'closed']);
        $this->expectException(GuildActionRejectedException::class);
        $recruitment->invite($this->user, $this->guild, 'Test Knight', 'Again', $this->character->id);
    }

    public function test_admin_grid_is_permission_controlled_and_has_no_delete_action(): void
    {
        $this->seed(AdminRoleSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $denied = AdminUser::factory()->create();
        $this->actingAs($denied, 'admin')->get('/admin/game-guilds')->assertForbidden();
        $admin = AdminUser::factory()->create();
        $admin->roles()->attach(AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->valueOrFail('id'));
        $this->actingAs($admin, 'admin');
        $component = Livewire::test(ListGameGuilds::class);
        $component->assertSuccessful();
        $component->assertCanSeeTableRecords([$this->guild])->assertTableActionDoesNotExist('delete');
        $component->assertTableActionDoesNotExist('setAvatar')->assertTableActionDoesNotExist('removeAvatar');
        $view = Livewire::test(ViewGameGuild::class, ['record' => $this->guild->id]);
        $leaderUrl = PublicUserResource::getUrl('view', ['record' => $this->user]);
        $view->assertSeeHtml('href="'.$leaderUrl.'"');
        $view->call('$refresh')->assertSeeHtml('href="'.$leaderUrl.'"');
        $view->assertSee('Knights')
            ->assertActionDoesNotExist('setAvatar')->assertActionDoesNotExist('removeAvatar');
        $page = $view->instance();
        assert($page instanceof ViewGameGuild);
        $section = $page->getSchema('infolist')->getComponents()[0];
        assert($section instanceof Section);
        $this->assertSame('full', $section->getColumnSpan('default'));
        Livewire::test(EditGameGuild::class, ['record' => $this->guild->id])
            ->assertActionVisible(TestAction::make('setAvatar')
                ->schemaComponent('guild-management-actions', 'content'))
            ->assertDontSee('Remove avatar')
            ->fillForm(['short_description' => 'Moderated motto',
                'description' => 'Moderated description', 'reason' => 'Support request'])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame('Moderated description', $this->guild->refresh()->description);
        $this->assertSame('Moderated motto', $this->guild->short_description);
        $this->guild->update(['avatar_path' => 'guild-avatars/test-preview.png']);
        Livewire::test(EditGameGuild::class, ['record' => $this->guild->id])
            ->assertActionVisible(TestAction::make('removeAvatar')
                ->schemaComponent('guild-management-actions', 'content'));
        Livewire::test(EditGameGuild::class, ['record' => $this->guild->id])
            ->fillForm(['short_description' => str_repeat('a', 39), 'reason' => 'Too long'])
            ->call('save')->assertHasFormErrors(['short_description' => 'max']);
        $this->assertDatabaseHas('guild_operations', ['action' => 'settings', 'admin_id' => $admin->id,
            'reason' => 'Support request']);
        $operation = GuildOperation::query()->where('action', 'settings')->sole();
        $operation->update(['user_id' => $this->user->id]);
        $journal = Livewire::test(OperationsRelationManager::class, ['ownerRecord' => $this->guild,
            'pageClass' => ViewGameGuild::class]);
        $journal->assertCanSeeTableRecords([$operation])->assertSee('Data')->assertSee('Copy data');
        $journal->assertSee($this->user->nickname)->assertSee($admin->nickname)
            ->assertDontSee('LAAC user ID')->assertDontSee('Admin ID');
        $journal->assertDontSee('@js(', false);
        $page = $journal->instance();
        assert($page instanceof HasTable);
        $this->assertSame(PublicUserResource::getUrl('view', ['record' => $this->user]),
            $page->getTable()->getColumn('user.nickname')->record($operation)->getUrl());
        $this->assertSame(AdminUserResource::getUrl('view', ['record' => $admin]),
            $page->getTable()->getColumn('admin.nickname')->record($operation)->getUrl());
        $globalJournal = Livewire::test(ListGuildOperations::class);
        $globalJournal->assertCanSeeTableRecords([$operation])->assertSee($this->user->nickname)
            ->assertSee($admin->nickname)->assertDontSee('LAAC user ID')->assertDontSee('Admin ID');
        $globalJournal->assertSee($this->guild->name)
            ->assertSee(GameGuildResource::getUrl('view', ['record' => $this->guild]), false);
        $globalJournal->searchTable($this->user->nickname)->assertCanSeeTableRecords([$operation]);
        $globalJournal->searchTable($admin->nickname)->assertCanSeeTableRecords([$operation]);
        $globalJournal->searchTable('Nonexistent actor')->assertCanNotSeeTableRecords([$operation]);
        $this->assertSame(json_encode($operation->payload,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $page->getTable()->getColumn('payload')->record($operation)->getState());
        $scope = ['server_key' => 'primary', 'driver_key' => 'guild-test', 'driver_profile' => 'test',
            'last_sync_run_id' => 1, 'observed_at' => now()];
        GameGuildRank::query()->create([...$scope, 'external_id' => '10', 'guild_id' => '1',
            'data' => ['name' => 'Leader', 'level' => 3]]);
        $member = GameGuildMembership::query()->create([...$scope, 'external_id' => '42', 'guild_id' => '1',
            'character_id' => '42', 'data' => ['rank_id' => '10', 'nick' => '']]);
        $memberGrid = Livewire::test(MembershipsRelationManager::class, ['ownerRecord' => $this->guild,
            'pageClass' => ViewGameGuild::class])->assertCanSeeTableRecords([$member])
            ->assertSee('Test Knight')->assertSee('Leader')->assertSee('Public User')->assertSee($this->user->nickname);
        $decorated = app(ListAdminGuildMembers::class)->decorate(GameGuildMembership::query())->sole();
        $this->assertSame($this->user->id, (int) $decorated->public_user_id);
        $memberPage = $memberGrid->instance();
        assert($memberPage instanceof HasTable);
        $this->assertSame(PublicUserResource::getUrl('view', ['record' => $this->user]),
            $memberPage->getTable()->getColumn('public_user_nickname')->record($decorated)->getUrl());
        $this->user->gameAccountLinks()->update(['driver_profile' => 'other-profile']);
        $this->assertNull(app(ListAdminGuildMembers::class)->decorate(GameGuildMembership::query())
            ->sole()->public_user_id);
        $view->call('$refresh')->assertSee('Test Knight')->assertDontSeeHtml('href="'.$leaderUrl.'"');
    }

    public function test_account_guild_tiles_group_only_owned_characters_and_bound_long_rosters(): void
    {
        $scope = ['server_key' => 'primary', 'driver_key' => 'guild-test', 'driver_profile' => 'test',
            'last_sync_run_id' => 1, 'observed_at' => now()];
        foreach (range(1, 10) as $index) {
            $character = $this->character->replicate();
            $character->forceFill(['external_character_id' => (string) (500 + $index),
                'name' => 'Owned Knight '.$index, 'name_normalized' => 'owned knight '.$index])->save();
            GameGuildMembership::query()->create([...$scope, 'external_id' => $character->external_character_id,
                'guild_id' => '1', 'character_id' => $character->external_character_id, 'data' => ['rank_id' => '1']]);
        }
        $foreign = $this->character->replicate();
        $foreign->forceFill(['external_character_id' => '999', 'external_account_id' => '999',
            'name' => 'Foreign Member', 'name_normalized' => 'foreign member'])->save();
        GameGuildMembership::query()->create([...$scope, 'external_id' => '999', 'guild_id' => '1',
            'character_id' => '999', 'data' => ['rank_id' => '1']]);
        $secondGuild = $this->guild->replicate();
        $secondGuild->forceFill(['external_id' => '2', 'name' => 'Second Guild', 'name_normalized' => 'second guild'])
            ->save();
        GameGuildMembership::query()->create([...$scope, 'external_id' => '42', 'guild_id' => '2',
            'character_id' => '42', 'data' => ['rank_id' => '1']]);
        GameGuildMembership::query()->create([...$scope, 'driver_profile' => 'other-profile',
            'external_id' => '42', 'guild_id' => '1', 'character_id' => '42', 'data' => ['rank_id' => '1']]);
        $this->actingAs($this->user);
        Livewire::test(AccountGuilds::class)->assertViewHas('guildCharacters', function ($groups): bool {
            return count($groups['1']) === 10 && count($groups['2']) === 1
                && $groups['2'][0]['name'] === 'Test Knight';
        })->assertSee('Owned Knight 1')->assertSee('Owned Knight 10')->assertDontSee('Foreign Member')
            ->assertSee('max-h-32')->assertSee('overflow-y-auto');
    }

    public function test_account_guilds_paginate_five_tiles_with_theme_controls_and_independent_page_names(): void
    {
        $scope = ['server_key' => 'primary', 'driver_key' => 'guild-test', 'driver_profile' => 'test',
            'last_sync_run_id' => 1, 'observed_at' => now()];
        foreach (range(1, 6) as $index) {
            $guild = $this->guild->replicate();
            $guild->forceFill(['external_id' => (string) (500 + $index),
                'name' => sprintf('Account Guild %02d', $index),
                'name_normalized' => sprintf('account guild %02d', $index)])->save();
            $character = $this->character->replicate();
            $character->forceFill(['external_character_id' => (string) (500 + $index),
                'name' => 'Account Knight '.$index, 'name_normalized' => 'account knight '.$index])->save();
            GameGuildMembership::query()->create([...$scope, 'external_id' => $character->external_character_id,
                'guild_id' => $guild->external_id, 'character_id' => $character->external_character_id,
                'data' => ['rank_id' => '1']]);
        }
        $this->actingAs($this->user);
        $page = Livewire::test(AccountGuilds::class);
        $page->assertViewHas('guilds', fn ($guilds) => $guilds->count() === 5 && $guilds->total() === 6)
            ->assertSee('Account Guild 01')->assertDontSee('Account Guild 06')
            ->assertSee('aria-current="page" class="laac-pagination-control"', false)
            ->assertSee("nextPage('accountGuildsPage')", false)->assertDontSee('bg-white', false);
        $page->call('nextPage', 'accountGuildsPage')
            ->assertViewHas('guilds', fn ($guilds) => $guilds->count() === 1 && $guilds->currentPage() === 2)
            ->assertSee('Account Guild 06')->assertDontSee('Account Guild 01');
        $page->call('nextPage', 'guildRequestsPage')
            ->assertViewHas('guilds', fn ($guilds) => $guilds->currentPage() === 2);
    }

    public function test_public_members_are_paginated_and_shared_visibility_hides_the_leader(): void
    {
        foreach (range(1, 30) as $index) {
            $character = $this->character->replicate();
            $character->forceFill(['external_character_id' => (string) (100 + $index),
                'name' => sprintf('Knight %02d', $index), 'name_normalized' => sprintf('knight %02d', $index)])
                ->save();
            GameGuildMembership::query()->create(['server_key' => 'primary', 'driver_key' => 'guild-test',
                'driver_profile' => 'test', 'external_id' => $character->external_character_id, 'guild_id' => '1',
                'character_id' => $character->external_character_id, 'data' => ['rank_id' => '10', 'nick' => ''],
                'last_sync_run_id' => 1, 'observed_at' => now()]);
        }
        $this->character->forceFill(['public_visible' => false])->save();
        $queries = app(GuildQueries::class);
        $this->assertNull($queries->leader($this->guild));
        $page = $queries->memberPage($this->guild, 1, 25);
        $this->assertSame(30, $page->total());
        $this->assertCount(25, $page->items());
        $this->assertCount(5, $queries->memberPage($this->guild, 2, 25)->items());
        $this->get('/guilds/'.$this->guild->id)->assertOk()->assertSee('Knight 01')->assertDontSee('Test Knight');
        $this->get('/guilds')->assertOk()->assertDontSee('Test Knight');
    }

    public function test_members_sort_by_rank_then_oldest_observation_and_catalog_averages_public_members(): void
    {
        $scope = ['server_key' => 'primary', 'driver_key' => 'guild-test', 'driver_profile' => 'test',
            'last_sync_run_id' => 1, 'observed_at' => now()];
        foreach ([1, 3] as $level) {
            GameGuildRank::query()->create([...$scope, 'external_id' => (string) $level, 'guild_id' => '1',
                'data' => ['name' => 'Rank '.$level, 'level' => $level]]);
        }
        foreach ([['A Junior', 1, 1, 10, true], ['Z Veteran', 1, 4, 20, true],
            ['Leader', 3, 0, 30, true], ['Hidden', 3, 9, 1000, false]] as $index => $values) {
            [$name, $rank, $days, $level, $visible] = $values;
            $character = $this->character->replicate();
            $character->forceFill(['external_character_id' => (string) (200 + $index), 'name' => $name,
                'name_normalized' => strtolower($name), 'level' => $level, 'public_visible' => $visible])->save();
            GameGuildMembership::query()->create([...$scope, 'external_id' => $character->external_character_id,
                'guild_id' => '1', 'character_id' => $character->external_character_id,
                'created_at' => now()->subDays($days), 'data' => ['rank_id' => (string) $rank, 'nick' => '']]);
        }
        $queries = app(GuildQueries::class);
        $this->assertSame(['Leader', 'Z Veteran', 'A Junior'],
            array_map(fn ($member) => $member->name, $queries->memberPage($this->guild, 1, 25)->items()));
        $guild = $queries->page('', 1, 25)->items()[0];
        $this->assertSame(20.0, (float) $guild->average_level);
        $this->assertSame(4, (int) $guild->members_total);
        $this->get('/guilds')->assertOk()->assertSeeInOrder(['Leader', 'Average level', 'Members']);
    }

    public function test_search_treats_sql_and_like_characters_as_literal_input(): void
    {
        $queries = app(GuildQueries::class);
        $this->assertSame(1, $queries->page('Kni', 1, 25)->total());
        foreach (["' OR 1=1 --", '%', '_'] as $input) {
            $this->assertSame(0, $queries->page($input, 1, 25)->total());
        }
    }

    public function test_member_counter_includes_unimported_members_without_exposing_hidden_names(): void
    {
        foreach (['42', '999'] as $characterId) {
            GameGuildMembership::query()->create(['server_key' => 'primary', 'driver_key' => 'guild-test',
                'driver_profile' => 'test', 'external_id' => $characterId, 'guild_id' => '1',
                'character_id' => $characterId, 'data' => ['rank_id' => '10', 'nick' => ''],
                'last_sync_run_id' => 1, 'observed_at' => now()]);
        }
        $this->character->forceFill(['public_visible' => false])->save();
        $this->assertSame(2, app(GuildQueries::class)->memberCount($this->guild));
        $this->assertSame(2, (int) app(GuildQueries::class)->page('', 1, 25)->items()[0]->members_total);
        $back = route('guilds.index', ['page' => 3]);
        $this->withHeader('referer', $back)->get('/guilds/'.$this->guild->id)->assertOk()
            ->assertSee('href="'.$back.'"', false)->assertDontSee('Public members')->assertDontSee('Test Knight');
    }

    public function test_source_hidden_characters_cannot_be_resolved_as_invitation_targets(): void
    {
        $this->guild->update(['inviter_role' => 'member']);
        $this->character->forceFill(['public_visible' => false])->save();
        $this->expectException(GuildActionRejectedException::class);
        app(ManageGuildRecruitment::class)->invite(
            $this->user, $this->guild, 'Test Knight', 'Hello', $this->character->id);
    }

    public function test_guild_application_uses_a_clean_modal_and_preserves_server_validation(): void
    {
        $this->guild->update(['recruitment_mode' => 'open']);
        $this->actingAs($this->user);
        $form = Livewire::test(GuildApplicationForm::class, ['guildId' => $this->guild->id]);
        $form->assertSet('showModal', false)->assertSee('Apply to guild')->assertDontSee('Submit application');
        $form->call('openModal')->assertSet('showModal', true)->assertSee('Submit application')
            ->call('submit')->assertHasErrors('characterId')->assertSet('showModal', true);
        $form->set('characterId', $this->character->id)->set('message', 'Hello!')
            ->call('submit')->assertHasNoErrors()->assertSee('Your application has been submitted.');
        $this->assertDatabaseCount('guild_recruitment_requests', 1);
        $form->call('closeModal')->assertSet('showModal', false)->assertSet('statusMessage', null)
            ->assertSet('characterId', null)->assertDontSee('Submit application');
        $this->guild->update(['recruitment_mode' => 'closed']);
        $form->call('openModal')->assertForbidden();
    }

    public function test_profile_heading_precedes_avatar_and_actions_and_recruitment_tooltips_follow_mode(): void
    {
        $this->actingAs($this->user);
        $this->get('/guilds/'.$this->guild->id)->assertOk()
            ->assertSeeInOrder(['<h2 class="mb-4', 'grid size-32', 'Manage guild'], false);
        foreach ([
            'open' => 'Guildless characters can submit an application.',
            'invitation_only' => 'You need an invitation from an authorized guild member to join.',
            'closed' => 'This guild is not accepting applications or invitations.',
        ] as $mode => $explanation) {
            $this->guild->update(['recruitment_mode' => $mode]);
            $this->get('/guilds/'.$this->guild->id)->assertOk()->assertSee($explanation)
                ->assertSee('aria-label="About recruitment"', false)
                ->assertSee('role="tooltip"', false);
        }
    }

    public function test_closed_application_dialog_cannot_be_submitted_directly(): void
    {
        $this->actingAs($this->user);
        Livewire::test(GuildApplicationForm::class, ['guildId' => $this->guild->id])
            ->set('characterId', $this->character->id)->call('submit')->assertStatus(409);
        $this->assertDatabaseCount('guild_recruitment_requests', 0);
    }

    public function test_application_cta_is_disabled_and_direct_open_rejected_when_all_characters_have_guilds(): void
    {
        $this->guild->update(['recruitment_mode' => 'open']);
        $this->actingAs($this->user);
        $membership = GameGuildMembership::query()->create(['server_key' => 'primary', 'driver_key' => 'guild-test',
            'driver_profile' => 'test', 'external_id' => '42', 'guild_id' => '999', 'character_id' => '42',
            'data' => ['rank_id' => '1', 'nick' => ''], 'last_sync_run_id' => 1, 'observed_at' => now()]);
        $form = Livewire::test(GuildApplicationForm::class, ['guildId' => $this->guild->id])
            ->assertSee('You have no available characters without a guild.');
        $dom = new DOMDocument;
        @$dom->loadHTML($form->html());
        $this->assertSame(1, (new DOMXPath($dom))
            ->query('//button[@disabled and contains(text(), "Apply to guild")]')->length);
        $form->call('openModal')->assertHasErrors('characterId')->assertSet('showModal', false);
        $this->assertDatabaseCount('guild_recruitment_requests', 0);
        $membership->update(['source_missing_at' => now()]);
        $form->call('openModal')->assertSet('showModal', true)->assertSee('Test Knight');
    }

    public function test_application_submission_rechecks_membership_after_the_modal_was_opened(): void
    {
        $this->guild->update(['recruitment_mode' => 'open']);
        $this->actingAs($this->user);
        $form = Livewire::test(GuildApplicationForm::class, ['guildId' => $this->guild->id])->call('openModal');
        GameGuildMembership::query()->create(['server_key' => 'primary', 'driver_key' => 'guild-test',
            'driver_profile' => 'test', 'external_id' => '42', 'guild_id' => '1', 'character_id' => '42',
            'data' => ['rank_id' => '1', 'nick' => ''], 'last_sync_run_id' => 1, 'observed_at' => now()]);
        $form->set('characterId', $this->character->id)->call('submit')->assertHasErrors('message');
        $this->assertDatabaseCount('guild_recruitment_requests', 0);
    }

    public function test_application_cta_shares_the_back_navigation_row_and_preserves_eligibility(): void
    {
        $this->guild->update(['recruitment_mode' => 'open']);
        $response = $this->actingAs($this->user)->get('/guilds/'.$this->guild->id)->assertOk();
        $document = new DOMDocument;
        $html = $response->getContent();
        $this->assertIsString($html);
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        $xpath = new DOMXPath($document);
        foreach (['//*[@data-guild-profile-actions]//a[text()="Back"]',
            '//*[@data-guild-profile-actions]/div[@class="ml-auto"]//button[contains(text(), "Apply to guild")]',
            '//button[contains(text(), "Apply to guild")]'] as $selector) {
            $matches = $xpath->query($selector);
            $this->assertNotFalse($matches);
            $this->assertCount(1, $matches);
        }
        $this->guild->update(['recruitment_mode' => 'invitation_only']);
        $this->get('/guilds/'.$this->guild->id)->assertOk()->assertDontSee('Apply to guild');
        $this->guild->update(['recruitment_mode' => 'open']);
        auth()->logout();
        $this->get('/guilds/'.$this->guild->id)->assertOk()->assertDontSee('Apply to guild');
    }

    public function test_settings_and_recruitment_are_separate_and_recheck_source_permissions(): void
    {
        config()->set('game-guilds.account_burst', 100); // Independent UI/permission scenarios share one test clock.
        $this->actingAs($this->user);
        $this->get(public_route('account.guilds.recruitment', ['guildId' => $this->guild->id]))
            ->assertOk()->assertSee('Invite character');
        $settings = Livewire::test(GuildManagement::class, ['guildId' => $this->guild->id]);
        $settings->assertSee('Description')->assertDontSee('Invite character')->assertDontSee('Recruitment requests');
        $settings->set('description', 'Updated by the leader')->call('save')->assertHasNoErrors()
            ->assertSee('Guild settings saved.');
        $settings->set('description', str_repeat('a', 5001))->call('save')->assertHasErrors('description')
            ->assertSet('statusMessage', null)->assertDontSee('Guild settings saved.');
        $recruitment = Livewire::test(GuildRecruitment::class, ['guildId' => $this->guild->id]);
        $recruitment->assertSee('Invite character')->assertSee('Recruitment requests')->assertDontSee('Guild avatar');
        Livewire::test(GuildInvitationForm::class, ['guildId' => $this->guild->id])
            ->set('inviterCharacterId', $this->character->id)
            ->set('characterName', $this->character->name)->set('message', 'Hello')->call('invite')
            ->assertHasNoErrors()->assertSee('Invitation recorded.');
        $request = GuildRecruitmentRequest::query()->sole();
        $recruitment->call('openCancellation', $request->id)->set('cancelCharacterId', $this->character->id)
            ->call('cancelInvitation')->assertHasNoErrors()
            ->assertSet('feedbackRequestId', $request->id)->assertSee('Recruitment request updated.');
        $this->driver->role = 'vice_leader';
        Livewire::test(GuildManagement::class, ['guildId' => $this->guild->id])->assertForbidden();
        Livewire::test(GuildRecruitment::class, ['guildId' => $this->guild->id])->assertSuccessful();
        $this->driver->role = 'outsider';
        Livewire::test(GuildRecruitment::class, ['guildId' => $this->guild->id])->assertForbidden();
    }

    public function test_account_character_table_contains_current_guild_and_public_pages_use_avatar_placeholders(): void
    {
        GameGuildMembership::query()->create(['server_key' => 'primary', 'driver_key' => 'guild-test',
            'driver_profile' => 'test', 'external_id' => '42', 'guild_id' => '1', 'character_id' => '42',
            'data' => ['rank_id' => '10', 'nick' => ''], 'last_sync_run_id' => 1, 'observed_at' => now()]);
        $dashboard = app(ReadGameAccountDashboard::class)->forUser($this->user);
        $this->assertSame('Knights', $dashboard->characters[0]->guildName);
        $this->assertStringEndsWith('/guilds/'.$this->guild->id, $dashboard->characters[0]->guildUrl);
        $this->actingAs($this->user)->get('/guilds')->assertOk()
            ->assertDontSee('Create guild')->assertDontSee('Recruitment')
            ->assertSee('block h-full', false)->assertSee('size-32', false);
        $profile = $this->get('/guilds/'.$this->guild->id)->assertOk()->assertSee('Manage guild')
            ->assertSee('size-32', false);
        $document = new DOMDocument;
        @$document->loadHTML($profile->getContent());
        $this->assertSame(0, (new DOMXPath($document))->query("//a[normalize-space(.)='All wars']")->length);
        $html = view('themes.main.partials.account.game-account-summary', ['gameAccount' => $dashboard])->render();
        $this->assertStringContainsString('Knights', $html);
        $this->assertStringContainsString($dashboard->characters[0]->guildUrl, $html);
        config()->set('game-bridge.enabled', true);
        $this->assertSame($this->guild->id, $dashboard->characters[0]->guildId);
        $this->assertTrue($dashboard->characters[0]->isGuildLeader);
        $this->assertFalse($dashboard->characters[0]->canLeaveGuild);
        $html = view('themes.main.partials.account.game-account-summary', ['gameAccount' => $dashboard])->render();
        $this->assertStringContainsString('open-guild-member-change', $html);
        $this->assertStringContainsString('The guild leader must transfer leadership before leaving.', $html);
        Livewire::test(AccountGuilds::class)->assertDontSee('open-guild-member-change', false)
            ->assertDontSee(public_route('account.guilds.members', ['guildId' => $this->guild->id]), false);
        $this->guild->update(['leader_id' => '99']);
        $memberDashboard = app(ReadGameAccountDashboard::class)->forUser($this->user);
        $this->assertTrue($memberDashboard->characters[0]->canLeaveGuild);
        $this->character->forceFill(['deletion_pending' => true])->save();
        $this->assertFalse(app(ReadGameAccountDashboard::class)->forUser($this->user)->characters[0]->canLeaveGuild);
        config()->set('game-guilds.enabled', false);
        $this->assertNull(app(ReadGameAccountDashboard::class)->forUser($this->user)->characters[0]->guildName);
    }

    #[DataProvider('recruitmentDateCases')]
    public function test_recruitment_shows_request_creation_time(string $kind, string $role): void
    {
        $created = now('UTC')->subDays(2)->setTime(9, 37);
        GuildRecruitmentRequest::query()->create(['guild_id' => $this->guild->id, 'character_id' => '42',
            'user_id' => $this->user->id, 'kind' => $kind, 'state' => 'pending',
            'active_key' => $this->guild->id.':42', 'created_at' => $created, 'expires_at' => now()->addDays(5)]);
        $this->driver->role = $role;
        $this->actingAs($this->user);
        Livewire::test(GuildRecruitment::class, ['guildId' => $this->guild->id])
            ->assertSee($kind === 'application' ? 'Applied on' : 'Invited on')
            ->assertDontSee('Request created')->assertSee($created->format('Y-m-d H:i').' UTC')
            ->assertSee('datetime="'.$created->toIso8601String().'"', false);
    }

    /** @return list<array{string, string}> */
    public static function recruitmentDateCases(): array
    {
        return [['application', 'leader'], ['application', 'vice_leader'],
            ['invitation', 'leader'], ['invitation', 'vice_leader']];
    }

    public function test_private_recruitment_and_account_invites_use_names_and_links_instead_of_ids(): void
    {
        app(ManageGuildRecruitment::class)->invite(
            $this->user, $this->guild, $this->character->name, 'Hello', $this->character->id);
        GameGuildInvite::query()->create(['server_key' => 'primary', 'driver_key' => 'guild-test',
            'driver_profile' => 'test', 'external_id' => '42:1', 'guild_id' => '1', 'character_id' => '42',
            'data' => [], 'last_sync_run_id' => 1, 'observed_at' => now()]);
        $this->actingAs($this->user);
        $url = public_route('characters.show', ['characterName' => $this->character->name]);
        Livewire::test(GuildRecruitment::class, ['guildId' => $this->guild->id])
            ->assertSee('Test Knight')->assertSee('href="'.$url.'"', false)->assertDontSee('Game character ID');
        Livewire::test(AccountGuilds::class)->assertSee('Knights')->assertSee('Test Knight')
            ->assertSee('href="'.$url.'"', false)->assertDontSee('TFS guild ID')->assertDontSee('Game character ID');
        $this->character->forceFill(['public_visible' => false])->save();
        $names = app(ReadRecruitmentCharacters::class)->forIds(['42']);
        $this->assertSame('Test Knight', $names['42']['name']);
        $this->assertNull($names['42']['url']);
        $this->character->forceFill(['source_missing_at' => now()])->save();
        Livewire::test(GuildRecruitment::class, ['guildId' => $this->guild->id])
            ->assertSee('Character unavailable')->assertSee('Invited by')->assertSee('Test Knight')
            ->assertDontSee('Game character ID');
    }
}
