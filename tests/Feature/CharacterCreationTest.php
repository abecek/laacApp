<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameAccount\Exceptions\AccountMakerSetupException;
use App\Application\GameCharacter\Creation\CharacterCreationAccess;
use App\Application\GameCharacter\Creation\CreateAccountCharacter;
use App\Application\GameCharacter\Naming\CharacterNameConfiguration;
use App\Application\GameCharacter\Profiles\ChangeCharacterPublicVisibility;
use App\Application\GameCharacter\PublicCharacterEligibility;
use App\Application\GameCharacter\SynchronizeAccountCharacters;
use App\Application\GameDriver\Data\GameCharacterData;
use App\Application\GameDriver\Data\GameCharacterTemplateData;
use App\Application\GameDriver\GameDriverRegistry;
use App\Domain\Auth\AdminRoleKey;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Filament\Resources\PublicUsers\Pages\ListPublicUsers;
use App\Filament\Resources\PublicUsers\Pages\ViewPublicUser;
use App\Filament\Resources\PublicUsers\RelationManagers\GameCharactersRelationManager;
use App\Livewire\Public\Account\CreateCharacterForm;
use App\Models\AdminUser;
use App\Models\Auth\AdminRole;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameDriver\GameCharacterCreationOperation;
use App\Models\User;
use Database\Seeders\AdminRoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\GameDriver\FakeCharacterCreator;
use Tests\TestCase;

class CharacterCreationTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private FakeCharacterCreator $driver;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set(['game-driver.driver' => 'creator', 'game-driver.profile' => 'test',
            'game-character-creation.enabled' => true]);
        $this->driver = new FakeCharacterCreator;
        app(GameDriverRegistry::class)->register('creator', fn () => $this->driver);
        $this->user = User::factory()->create();
        $this->user->gameAccountLinks()->create(['server_key' => 'primary', 'driver_key' => 'creator',
            'driver_profile' => 'test', 'external_account_id' => '42', 'status' => GameAccountLinkStatus::Active,
            'credentials_managed' => true]);
    }

    public function test_disabled_creation_reports_setup_only_on_an_explicit_request(): void
    {
        config(['game-character-creation.enabled' => false, 'game-account.enabled' => true]);
        Exceptions::fake();
        $this->assertFalse(app(CharacterCreationAccess::class)->available($this->user));
        Exceptions::assertNotReported(AccountMakerSetupException::class);
        $this->actingAs($this->user)->get(public_route('account.characters.create'))->assertForbidden();
        Exceptions::assertReported(fn (AccountMakerSetupException $exception): bool => str_contains($exception->getMessage(), 'GAME_ACCOUNTS_CHARACTERS_CHARACTER_CREATION_DELETION_CREATION_ENABLED'));
    }

    public function test_dashboard_disables_creation_at_or_above_capacity_and_enables_it_below_capacity(): void
    {
        $this->assertTrue(app(CreateAccountCharacter::class)->create(
            $this->user, (string) Str::uuid(), 'First Knight', 0, 'rook'));
        foreach ([1, 2] as $maximum) {
            config()->set('game-character-creation.maximum_per_account', $maximum);
            $response = $this->actingAs($this->user)->get('/account')->assertOk();
            if ($maximum === 1) {
                $response->assertSeeHtml('type="button" disabled aria-disabled="true"')
                    ->assertSeeHtml('aria-describedby="character-creation-limit-tooltip"')
                    ->assertSeeHtml('role="tooltip"')->assertSee('Character limit reached (1 per account).')
                    ->assertDontSeeHtml('href="'.public_route('account.characters.create').'"');
            } else {
                $response->assertSeeHtml('href="'.public_route('account.characters.create').'"')
                    ->assertDontSeeHtml('id="character-creation-limit-tooltip"');
            }
        }
        $this->assertTrue(app(CreateAccountCharacter::class)->create(
            $this->user, (string) Str::uuid(), 'Second Knight', 0, 'rook'));
        config()->set('game-character-creation.maximum_per_account', 1);
        $this->actingAs($this->user)->get('/account')->assertOk()
            ->assertSeeHtml('type="button" disabled aria-disabled="true"')
            ->assertDontSeeHtml('href="'.public_route('account.characters.create').'"');
    }

    public function test_source_limit_rejection_shows_capacity_even_with_an_empty_local_projection(): void
    {
        foreach ([10, 12] as $maximum) {
            config()->set('game-character-creation.maximum_per_account', $maximum);
            $this->driver->characters = array_fill(0, $maximum,
                new GameCharacterData('1', '42', 'Existing Knight', 8, '4200', '4', 'male', true));
            $message = 'You have reached the limit of '.$maximum.' characters per account. '
                .'Characters pending deletion still count toward this limit.';
            Livewire::actingAs($this->user)->test(CreateCharacterForm::class)
                ->set('sex', 0)->set('name', 'Extra Knight')->call('submit')->assertHasErrors(['creation_rejected'])
                ->assertSee($message)->assertDontSee(
                    'Character creation was rejected. Check the name, account limit and selected template.');
        }
        $this->assertSame(0, $this->driver->writes);
        $this->assertDatabaseCount('game_characters', 0);
        $this->assertSame(2, GameCharacterCreationOperation::query()->where('state', 'failed')->count());
    }

    public function test_creation_uses_themed_errors_for_all_input_fields_without_browser_validation_popups(): void
    {
        $this->driver->templates = [
            'knight' => new GameCharacterTemplateData('Knight'),
            'druid' => new GameCharacterTemplateData('Druid'),
        ];
        foreach (['', 'Jedenasty GM', 'Jedena sty!', 'Jedena  sty', str_repeat('A', 30)] as $name) {
            Livewire::actingAs($this->user)->test(CreateCharacterForm::class)
                ->assertSeeHtml('wire:submit="submit" novalidate')
                ->set('template', 'knight')->set('name', $name)->call('submit')->assertHasErrors(['name'])
                ->assertSeeHtml('id="creation-form-errors" role="alert"')
                ->assertSeeHtml('aria-describedby="character-name-help creation-form-errors"');
        }
        Livewire::test(CreateCharacterForm::class)->set('name', 'Valid Knight')->set('sex', 9)
            ->call('submit')->assertHasErrors(['sex', 'template'])
            ->assertSeeHtml('aria-describedby="creation-form-errors"');
        $this->assertDatabaseCount('game_character_creation_operations', 0);
        $this->assertDatabaseCount('game_characters', 0);
        $this->assertSame(0, $this->driver->writes);
    }

    public function test_creation_publishes_character_and_skills_and_duplicate_request_never_inserts_twice(): void
    {
        $request = (string) Str::uuid();
        $action = app(CreateAccountCharacter::class);
        $this->assertTrue($action->create($this->user, $request, 'Rook Player', 1, 'rook'));
        $this->assertTrue($action->create($this->user, $request, 'Rook Player', 1, 'rook'));
        $this->assertSame(1, $this->driver->writes);
        $this->assertDatabaseHas('game_characters', ['name' => 'Rook Player', 'external_account_id' => '42']);
        $this->assertDatabaseHas('game_character_skills', ['skill_key' => 'shielding', 'value' => 10]);
        $this->assertSame('completed', GameCharacterCreationOperation::query()->sole()->state);
    }

    public function test_source_success_and_sync_failure_can_retry_without_creating_another_character(): void
    {
        $request = (string) Str::uuid();
        $this->driver->failRead = true;
        $action = app(CreateAccountCharacter::class);
        $this->assertFalse($action->create($this->user, $request, 'Rook Player', 0, 'rook'));
        $this->assertSame('game_committed', GameCharacterCreationOperation::query()->sole()->state);
        $this->assertDatabaseCount('game_characters', 0);
        $this->driver->failRead = false;
        $this->assertTrue($action->create($this->user, $request, 'Rook Player', 0, 'rook'));
        $this->assertSame(1, $this->driver->writes);
    }

    public function test_unknown_commit_is_never_replayed_as_an_insert(): void
    {
        $request = (string) Str::uuid();
        $this->driver->uncertainWrite = true;
        foreach ([1, 2] as $attempt) {
            try {
                app(CreateAccountCharacter::class)->create($this->user, $request, 'Rook Player', 0, 'rook');
                $this->fail('Expected a verification requirement.');
            } catch (ValidationException) {
                $this->assertSame('review', GameCharacterCreationOperation::query()->sole()->state);
            }
        }
        $this->assertSame(1, $this->driver->writes);
    }

    public function test_unverified_banned_suspended_and_disabled_users_cannot_create(): void
    {
        foreach ([PublicUserStatus::Banned, PublicUserStatus::Suspended, PublicUserStatus::Deleted] as $status) {
            $this->user->update(['status' => $status]);
            try {
                app(CreateAccountCharacter::class)->create($this->user, (string) Str::uuid(), 'Rook Player', 0, 'rook');
                $this->fail('Expected authorization rejection.');
            } catch (AuthorizationException) {
                $this->assertSame(0, $this->driver->writes);
            }
        }
        $this->user->forceFill(['status' => PublicUserStatus::Active, 'email_verified_at' => null])->save();
        $this->expectException(AuthorizationException::class);
        app(CreateAccountCharacter::class)->create($this->user, (string) Str::uuid(), 'Rook Player', 0, 'rook');
    }

    public function test_account_snapshot_does_not_mark_another_accounts_characters_missing(): void
    {
        app(CreateAccountCharacter::class)->create($this->user, (string) Str::uuid(), 'Rook Player', 0, 'rook');
        $other = GameCharacter::query()->sole()->replicate();
        $other->forceFill(['external_character_id' => '100', 'external_account_id' => '100'])->save();
        $this->driver->characters = [];
        app(SynchronizeAccountCharacters::class)->synchronize($this->user->gameAccountLinks()->sole());
        $this->assertNull($other->refresh()->source_missing_at);
        $this->assertNotNull(GameCharacter::query()->where('external_character_id', '1')->sole()->source_missing_at);
    }

    public function test_form_is_localized_single_template_is_selected_and_submit_refreshes_dashboard(): void
    {
        $this->actingAs($this->user, 'web');
        $this->get('/account')->assertOk()->assertSee('Create character');
        $this->get('/pl/account/characters/create')->assertOk()->assertSee('Utwórz postać');
        $pattern = app(CharacterNameConfiguration::class)->constraints()['pattern'];
        Livewire::test(CreateCharacterForm::class)->assertSet('template', 'rook')
            ->assertSee('minlength="4"', false)
            ->assertSee('pattern="'.$pattern.'"', false)->assertSee(__('Back'))
            ->assertSee('name="character-sex"', false)->assertDontSee('name="character-template"', false)
            ->set('name', 'Form Player')->set('sex', 1)->call('submit')->assertHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('game_characters', ['name' => 'Form Player']);
        $this->get('/account')->assertOk()->assertSee('Form Player');
    }

    public function test_sex_is_explicitly_required_even_with_a_single_automatically_selected_template(): void
    {
        Livewire::actingAs($this->user)->test(CreateCharacterForm::class)
            ->assertSet('sex', null)->assertSet('template', 'rook')->assertDontSeeHtml(' checked')
            ->set('name', 'Explicit Knight')->call('submit')->assertHasErrors(['sex'])
            ->assertSeeHtml('id="creation-form-errors" role="alert"');
        $this->assertSame(0, $this->driver->writes);
        $this->assertDatabaseCount('game_character_creation_operations', 0);
        Livewire::test(CreateCharacterForm::class)->set('name', 'Explicit Knight')->set('sex', 0)
            ->call('submit')->assertHasNoErrors()->assertRedirect();
        $this->assertSame(1, $this->driver->writes);
    }

    public function test_professions_require_valid_sex_and_forged_selection_cannot_bypass_validation(): void
    {
        $this->driver->templates = [
            'knight' => new GameCharacterTemplateData('Knight'), 'druid' => new GameCharacterTemplateData('Druid'),
        ];
        $component = Livewire::actingAs($this->user)->test(CreateCharacterForm::class)
            ->assertSet('sex', null)->assertSet('template', '')->assertDontSeeHtml(' checked')
            ->assertSeeHtml('value="knight" disabled')->assertSeeHtml('value="druid" disabled');
        foreach ([null, -1, 2] as $sex) {
            $component->set('sex', $sex)->set('name', 'Forged Knight')->set('template', 'knight')
                ->call('submit')->assertHasErrors(['sex'])->assertSeeHtml('value="knight" disabled');
        }
        $this->assertSame(0, $this->driver->writes);
        $this->assertDatabaseCount('game_character_creation_operations', 0);
        $component->set('sex', 1)->assertDontSeeHtml('value="knight" disabled')
            ->set('sex', null)->assertSeeHtml('value="knight" disabled')
            ->call('submit')->assertHasErrors(['sex']);
        $component->set('sex', 1)->set('template', '')->call('submit')->assertHasErrors(['template']);
        $this->assertSame(0, $this->driver->writes);
    }

    public function test_preview_follows_sex_and_template_without_creating_a_character(): void
    {
        $this->driver->templates = [
            'knight' => new GameCharacterTemplateData('Knight', imgSrcBySex: [
                'female' => '/images/starters/knight-female.png', 'male' => '/images/starters/knight.png',
            ]),
            'druid' => new GameCharacterTemplateData('Druid', imgSrcBySex: [
                'female' => '/images/starters/druid-female.png', 'male' => '/images/starters/druid.png',
            ]),
        ];
        Livewire::actingAs($this->user)->test(CreateCharacterForm::class)
            ->assertSeeHtml('wire:model.live="sex"')->assertSet('sex', null)->set('sex', 0)->set('template', 'knight')
            ->assertSeeHtml('src="'.asset('images/starters/knight-female.png').'"')
            ->set('sex', 1)->assertSeeHtml('src="'.asset('images/starters/knight.png').'"')
            ->assertDontSeeHtml('src="'.asset('images/starters/knight-female.png').'"')
            ->set('template', 'druid')->assertSeeHtml('src="'.asset('images/starters/druid.png').'"')
            ->set('sex', 0)->assertSeeHtml('src="'.asset('images/starters/druid-female.png').'"')
            ->set('sex', 2)->assertDontSeeHtml('<img');
        $this->assertSame(0, $this->driver->writes);
        $this->assertDatabaseCount('game_character_creation_operations', 0);
    }

    public function test_form_builds_radio_choices_and_updates_only_the_selected_starter_preview(): void
    {
        $this->driver->templates = [
            'knight' => new GameCharacterTemplateData('Knight', 'Close combat.', '/images/starters/knight.gif'),
            'druid' => new GameCharacterTemplateData('Druid', 'Healing magic.', '/images/starters/druid.png'),
        ];
        $this->actingAs($this->user, 'web');
        Livewire::test(CreateCharacterForm::class)
            ->assertSet('template', '')
            ->assertSee('name="character-template"', false)->assertSee('wire:model.live="template"', false)
            ->assertDontSee('<select', false)
            ->assertSet('sex', null)->assertSee('Choose a sex before selecting a starting character.')
            ->set('sex', 1)->assertSee('Choose a starting character to see its details.')
            ->assertDontSee('Close combat.')->assertDontSee('Healing magic.')
            ->set('template', 'knight')->assertSee('Close combat.')
            ->assertSee('/images/starters/knight.gif')->assertDontSee('Healing magic.')
            ->assertSee('width="64" height="64"', false)
            ->set('template', 'druid')->assertSee('Healing magic.')->assertDontSee('Close combat.')
            ->assertSee('/images/starters/druid.png')->assertDontSee('/images/starters/knight.gif');
        $this->assertSame(0, $this->driver->writes);
    }

    public function test_form_escapes_operator_description_and_supports_starters_without_optional_metadata(): void
    {
        $this->driver->templates = [
            'rook' => new GameCharacterTemplateData('Rook', '<script>alert("unsafe")</script>'),
        ];
        $this->actingAs($this->user, 'web');
        Livewire::test(CreateCharacterForm::class)->assertSet('template', 'rook')
            ->set('sex', 0)
            ->assertSee('<script>alert("unsafe")</script>')
            ->assertDontSee('<script>alert("unsafe")</script>', false)
            ->assertDontSee('<img', false);
        $this->driver->templates = ['rook' => new GameCharacterTemplateData('Rook')];
        Livewire::test(CreateCharacterForm::class)->assertSet('template', 'rook')->set('sex', 0)->assertSee('Rook');
    }

    public function test_tampered_input_reserved_names_and_rate_limit_do_not_create_extra_rows(): void
    {
        foreach (["Bad'; DROP TABLE players", 'Online'] as $name) {
            try {
                app(CreateAccountCharacter::class)->create($this->user, (string) Str::uuid(), $name, 0, 'rook');
                $this->fail('Expected invalid name rejection.');
            } catch (ValidationException) {
                $this->assertSame(0, $this->driver->writes);
            }
        }
        config()->set('game-character-creation.requests_per_minute', 1);
        app(CreateAccountCharacter::class)->create($this->user, (string) Str::uuid(), 'Valid Player', 0, 'rook');
        $this->expectException(ValidationException::class);
        app(CreateAccountCharacter::class)->create($this->user, (string) Str::uuid(), 'Second Player', 0, 'rook');
    }

    public function test_invalid_character_names_are_rejected_before_any_journal_or_game_write(): void
    {
        $names = ['', '    ', 'A', 'Ab', 'Abc', 'A B C', '1234', 'Abcd1', 'Abcd!', 'Ab-cd', "Ab'cd", 'Ab_cd',
            'AA BB C D', 'Ab Cd', 'Abc De', 'Abc Def Ghi Jkl Mno Pqr',
            'Ab  Cd', "Ab\tCd", "Ab\nCd", "Abcd\n", "Ab\rCd", "Ab\0Cd", 'Żaba', 'Аbcd',
            "Ab\u{00A0}Cd", "Ab\u{200B}Cd", str_repeat('A', 30), "Abcd'; DROP TABLE players"];
        foreach ($names as $name) {
            try {
                app(CreateAccountCharacter::class)->create($this->user, (string) Str::uuid(), $name, 0, 'rook');
                $this->fail('Expected name rejection: '.json_encode($name));
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('name', $exception->errors());
                $this->assertSame(0, $this->driver->writes);
                $this->assertDatabaseCount('game_character_creation_operations', 0);
            }
        }
    }

    public function test_names_require_four_letters_excluding_spaces_and_allow_the_length_boundaries(): void
    {
        config()->set('game-character-creation.requests_per_minute', 10);
        foreach (['Abcd', 'Sir Aldor', 'One Two Six Ten Cat', str_repeat('A', 29)] as $name) {
            $this->assertTrue(app(CreateAccountCharacter::class)->create(
                $this->user, (string) Str::uuid(), $name, 0, 'rook'));
            $this->assertDatabaseHas('game_characters', ['name' => $name]);
        }
        $this->assertSame(4, $this->driver->writes);
    }

    public function test_edge_spaces_are_trimmed_before_validation_and_idempotency_fingerprinting(): void
    {
        $key = (string) Str::uuid();
        $creation = app(CreateAccountCharacter::class);
        $this->assertTrue($creation->create($this->user, $key, '  Sir Aldor  ', 0, 'rook'));
        $this->assertTrue($creation->create($this->user, $key, 'Sir Aldor', 0, 'rook'));
        $this->assertSame(1, $this->driver->writes);
        $this->assertDatabaseHas('game_characters', ['name' => 'Sir Aldor']);
    }

    public function test_reserved_fragments_are_case_insensitive_and_blocked_before_any_write(): void
    {
        config()->set('game-character-creation.name_forbidden_fragments', ['god', 'tutor', 'custom']);
        foreach (['God Piotrek', 'GOD Piotrek', 'Tutor Piotr', 'Piotr TUTOR', 'Verygodlike', 'Sir Custom'] as $name) {
            try {
                app(CreateAccountCharacter::class)->create($this->user, (string) Str::uuid(), $name, 0, 'rook');
                $this->fail('Expected forbidden fragment rejection.');
            } catch (ValidationException $exception) {
                $this->assertSame([__('This character name is reserved.')], $exception->errors()['name']);
            }
        }
        $this->assertSame(0, $this->driver->writes);
        $this->assertDatabaseCount('game_character_creation_operations', 0);
        $constraints = app(CharacterNameConfiguration::class)->constraints();
        foreach (['God Piotrek', 'GOD Piotrek', 'Tutor Piotr', 'Verygodlike'] as $name) {
            $this->assertSame(0, preg_match('/^'.$constraints['pattern'].'$/D', $name));
        }
        config()->set('game-character-creation.name_forbidden_fragments', []);
        $this->assertTrue(app(CreateAccountCharacter::class)->create(
            $this->user, (string) Str::uuid(), 'God Piotrek', 0, 'rook'));
    }

    public function test_dashboard_places_creation_after_characters_and_shows_inactive_delete_actions(): void
    {
        app(CreateAccountCharacter::class)->create($this->user, (string) Str::uuid(), 'Sir Aldor', 0, 'rook');
        $this->actingAs($this->user)->get('/account')->assertOk()
            ->assertSeeInOrder(['My characters', 'Sir Aldor', 'Actions for Sir Aldor',
                'View', 'Set Avatar', 'Set Background', 'Delete', 'Create character'])
            ->assertSeeHtml('href="'.public_route('characters.show', ['characterName' => 'Sir Aldor']).'"')
            ->assertSee('details name="owned-character-actions"', false)
            ->assertSee('button type="button" disabled', false)->assertSee('Not available yet')
            ->assertDontSee('wire:click="delete', false);
    }

    public function test_hidden_character_view_is_disabled_and_cosmetic_menu_entries_are_placeholders(): void
    {
        app(CreateAccountCharacter::class)->create($this->user, (string) Str::uuid(), 'Hidden Knight', 0, 'rook');
        GameCharacter::query()->update(['public_visible' => false]);
        $this->actingAs($this->user)->get('/account')->assertOk()
            ->assertSeeInOrder(['View', 'Set Avatar', 'Set Background', 'Delete'])
            ->assertSeeHtml('title="Public profile unavailable"')
            ->assertSee('edit-character-image')
            ->assertDontSeeHtml('href="'.public_route('characters.show', ['characterName' => 'Hidden Knight']).'"')
            ->assertDontSeeHtml('wire:click="setAvatar')->assertDontSeeHtml('wire:click="setBackground');
    }

    public function test_custom_limits_apply_to_the_form_and_cannot_be_bypassed_on_the_backend(): void
    {
        config()->set(['game-character-creation.name_minimum_letters' => 8,
            'game-character-creation.name_maximum_length' => 12]);
        $this->actingAs($this->user, 'web');
        Livewire::test(CreateCharacterForm::class)->assertSee('minlength="8"', false)
            ->assertSee('maxlength="12"', false)->set('name', 'Sir Alan')->call('submit')
            ->assertHasErrors(['name']);
        $this->assertSame(0, $this->driver->writes);
        $this->assertTrue(app(CreateAccountCharacter::class)->create(
            $this->user, (string) Str::uuid(), 'Great Aldor', 0, 'rook'));
        $this->expectException(ValidationException::class);
        app(CreateAccountCharacter::class)->create($this->user, (string) Str::uuid(), 'Greater Aldor', 0, 'rook');
    }

    public function test_staff_default_is_hidden_and_admin_toggle_filter_are_scope_correct(): void
    {
        $this->seed(AdminRoleSeeder::class);
        $admin = AdminUser::factory()->create();
        $admin->roles()->attach(AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->sole());
        $this->driver->characters = [new GameCharacterData('10', '42', 'Staff Account Rook', 1, '0', '0',
            'male', true, vocationName: 'None', defaultPublicVisible: false)];
        app(SynchronizeAccountCharacters::class)->synchronize($this->user->gameAccountLinks()->sole());
        $character = GameCharacter::query()->sole();
        $this->assertFalse($character->public_visible);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin, 'admin');
        Livewire::test(ListPublicUsers::class)->filterTable('hidden_characters', true)
            ->assertCanSeeTableRecords([$this->user]);
        Livewire::test(GameCharactersRelationManager::class, [
            'ownerRecord' => $this->user, 'pageClass' => ViewPublicUser::class,
        ])->assertCanSeeTableRecords([$character])
            ->call('updateTableColumnState', 'public_visible', (string) $character->id, true);
        $this->assertTrue($character->refresh()->public_visible);
        app(SynchronizeAccountCharacters::class)->synchronize($this->user->gameAccountLinks()->sole());
        $this->assertTrue($character->refresh()->public_visible);
        $this->assertSame(1, app(PublicCharacterEligibility::class)->queryForServer('primary')->count());
    }

    public function test_visibility_changes_require_dedicated_permission(): void
    {
        app(CreateAccountCharacter::class)->create($this->user, (string) Str::uuid(), 'Rook Player', 0, 'rook');
        $admin = AdminUser::factory()->create();
        $this->expectException(AuthorizationException::class);
        app(ChangeCharacterPublicVisibility::class)->change($admin, GameCharacter::query()->sole(), false);
    }

    public function test_visibility_override_is_audited_and_preserved_after_account_sync(): void
    {
        $this->seed(AdminRoleSeeder::class);
        $admin = AdminUser::factory()->create();
        $admin->roles()->attach(AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->sole());
        app(CreateAccountCharacter::class)->create($this->user, (string) Str::uuid(), 'Rook Player', 0, 'rook');
        $character = GameCharacter::query()->sole();
        app(ChangeCharacterPublicVisibility::class)->change($admin, $character, false);
        app(SynchronizeAccountCharacters::class)->synchronize($this->user->gameAccountLinks()->sole());
        $this->assertFalse($character->refresh()->public_visible);
        $this->assertSame(0, app(PublicCharacterEligibility::class)->queryForServer('primary')->count());
        $this->assertDatabaseCount('game_character_visibility_audit', 1);
        $this->assertSame(1, $this->user->gameCharacters()->count());
    }
}
