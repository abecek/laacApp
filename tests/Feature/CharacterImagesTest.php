<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameCharacter\Images\ManageCharacterImages;
use App\Domain\Auth\AdminRoleKey;
use App\Domain\Auth\PublicUserStatus;
use App\Filament\Resources\PublicUsers\Pages\ViewPublicUser;
use App\Filament\Resources\PublicUsers\RelationManagers\GameCharactersRelationManager;
use App\Livewire\Public\Account\CharacterImageForm;
use App\Models\AdminUser;
use App\Models\Auth\AdminRole;
use App\Models\GameDriver\CharacterProfileImage;
use App\Models\GameDriver\GameCharacter;
use App\Models\User;
use Database\Seeders\AdminRoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Filesystem\Factory;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Mockery;
use Mockery\Expectation;
use RuntimeException;
use Tests\TestCase;

class CharacterImagesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private GameCharacter $character;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config()->set(['character-images.enabled' => true, 'game-driver.driver' => 'tfs',
            'game-driver.profile' => 'nekiro-1.5-8.6', 'character-images.requests_per_minute' => 100]);
        $this->user = User::factory()->create();
        $this->user->gameAccountLinks()->create(['server_key' => 'primary', 'driver_key' => 'tfs',
            'driver_profile' => 'nekiro-1.5-8.6', 'external_account_id' => '42', 'status' => 'active']);
        $this->character = GameCharacter::query()->create(['server_key' => 'primary', 'driver_key' => 'tfs',
            'driver_profile' => 'nekiro-1.5-8.6', 'external_character_id' => '123', 'external_account_id' => '42',
            'name' => 'Image Knight', 'name_normalized' => 'image knight', 'level' => 8, 'experience' => '4200',
            'vocation_key' => '4', 'vocation_name' => 'Knight', 'sex_key' => 'male', 'visible' => true,
            'privileged' => false]);
    }

    public function test_pixels_are_reencoded_and_profile_displays_both_images_with_private_delivery(): void
    {
        $file = UploadedFile::fake()->image('avatar.png', 64, 64);
        file_put_contents($file->getPathname(), '<?php malicious trailing metadata ?>', FILE_APPEND);
        $this->upload('avatar', $file);
        $this->upload('background', UploadedFile::fake()->image('background.jpg', 326, 150));
        $images = CharacterProfileImage::query()->whereNotNull('game_character_id')->get()->keyBy('kind');
        $avatar = $images['avatar'];
        $this->assertStringNotContainsString('<?php', Storage::disk('local')->get($avatar->path));
        $this->get(route('character-images.show', ['image' => $avatar->id]))->assertOk()
            ->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get('/characters/Image%20Knight')->assertOk()
            ->assertSeeHtml('src="'.route('character-images.show', ['image' => $avatar->id]).'"')
            ->assertSeeHtml('src="'.route('character-images.show', ['image' => $images['background']->id]).'"')
            ->assertSeeHtml('data-character-profile-background')
            ->assertSeeHtml('relative z-10 min-w-0 drop-shadow-sm')
            ->assertDontSeeHtml('opacity-50 brightness-50')
            ->assertDontSeeHtml('absolute inset-0 -z-10');
        $this->assertDatabaseCount('character_image_audit', 2);
    }

    public function test_private_previews_and_public_visibility_do_not_leak_hidden_or_transferred_images(): void
    {
        $this->upload('avatar', UploadedFile::fake()->image('avatar.png', 64, 64));
        $image = CharacterProfileImage::query()->sole();
        $this->character->forceFill(['public_visible' => false])->save();
        $this->get(route('character-images.show', ['image' => $image->id]))->assertNotFound();
        $this->actingAs($this->user)->get(route('account.character-images.show', ['image' => $image->id]))->assertOk();
        $this->actingAs(User::factory()->create())
            ->get(route('account.character-images.show', ['image' => $image->id]))->assertForbidden();
        $this->character->forceFill(['public_visible' => true, 'external_account_id' => '99'])->save();
        $this->get(route('character-images.show', ['image' => $image->id]))->assertNotFound();
    }

    public function test_invalid_formats_dimensions_bytes_and_animation_never_replace_the_current_image(): void
    {
        $this->upload('avatar', UploadedFile::fake()->image('valid.png', 64, 64));
        $original = CharacterProfileImage::query()->sole();
        foreach ([UploadedFile::fake()->image('small.png', 63, 64),
            UploadedFile::fake()->image('large.png', 65, 64), UploadedFile::fake()->image('animated.gif', 64, 64),
            UploadedFile::fake()->create('fake.png', 1, 'image/png'),
            UploadedFile::fake()->createWithContent('fake.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'),
            UploadedFile::fake()->image('big.png', 64, 64)->size(257)] as $file) {
            try {
                $this->upload('avatar', $file);
                $this->fail('Unsafe image was accepted.');
            } catch (ValidationException) {
                $this->assertSame($this->character->id, $original->refresh()->game_character_id);
            }
        }
        $animated = UploadedFile::fake()->image('animated.png', 64, 64);
        file_put_contents($animated->getPathname(), 'acTL', FILE_APPEND);
        $this->expectException(ValidationException::class);
        $this->upload('avatar', $animated);
    }

    public function test_replacement_removal_and_hard_deletion_cleanup_preserve_active_files(): void
    {
        $this->upload('avatar', UploadedFile::fake()->image('first.png', 64, 64));
        $old = CharacterProfileImage::query()->sole();
        $this->upload('avatar', UploadedFile::fake()->image('second.png', 64, 64));
        $this->assertNull($old->refresh()->game_character_id);
        $current = CharacterProfileImage::query()->whereNotNull('game_character_id')->sole();
        $this->travel(2)->hours();
        $this->artisan('game:characters:cleanup-images')->assertSuccessful();
        Storage::disk('local')->assertMissing($old->path);
        Storage::disk('local')->assertExists($current->path);
        app(ManageCharacterImages::class)->remove($this->user, $this->character->id, 'avatar');
        $this->get(route('character-images.show', ['image' => $current->id]))->assertNotFound();
        $this->travel(2)->hours();
        $this->artisan('game:characters:cleanup-images')->assertSuccessful();
        Storage::disk('local')->assertMissing($current->path);
        $this->upload('background', UploadedFile::fake()->image('background.png', 326, 150));
        $background = CharacterProfileImage::query()->sole();
        $this->character->delete();
        $this->travel(2)->hours();
        $this->artisan('game:characters:cleanup-images')->assertSuccessful();
        Storage::disk('local')->assertMissing($background->path);
    }

    public function test_ownership_bans_verification_pending_deletion_and_missing_source_reject_changes(): void
    {
        $users = [User::factory()->create(), $this->user];
        foreach ($users as $index => $actor) {
            if ($index === 1) {
                $this->user->forceFill(['status' => PublicUserStatus::Banned])->save();
            }
            try {
                app(ManageCharacterImages::class)->upload($actor, $this->character->id, 'avatar',
                    UploadedFile::fake()->image('avatar.png', 64, 64));
                $this->fail('Expected restricted-user rejection.');
            } catch (AuthorizationException) {
                $this->assertDatabaseCount('character_profile_images', 0);
            }
        }
        $this->user->forceFill(['status' => PublicUserStatus::Active, 'email_verified_at' => null])->save();
        $this->assertBlockedUpload();
        $this->user->forceFill(['email_verified_at' => now()])->save();
        $this->character->forceFill(['deletion_pending' => true])->save();
        $this->assertBlockedUpload();
        $this->character->forceFill(['deletion_pending' => false, 'source_missing_at' => now()])->save();
        $this->assertBlockedUpload();
    }

    public function test_modal_has_preview_and_themed_validation_and_can_remove_the_saved_image(): void
    {
        $component = Livewire::actingAs($this->user)->test(CharacterImageForm::class)
            ->call('open', $this->character->id, 'avatar')->assertSet('showModal', true)
            ->assertSeeHtml('novalidate')->assertSee('64 × 64')->call('save')->assertHasErrors(['upload'])
            ->assertNotDispatched('character-image-saved');
        $component->set('upload', UploadedFile::fake()->image('avatar.png', 64, 64))
            ->call('save')->assertHasNoErrors()->assertSee('Image saved.')->assertSee('Current image')
            ->assertDispatched('character-image-saved')
            ->call('remove')->assertSee('Image removed.')->call('closeModal')->assertSet('showModal', false);
        $this->assertNull(CharacterProfileImage::query()->sole()->game_character_id);
    }

    public function test_admin_previews_and_removal_are_permission_controlled_and_audited(): void
    {
        $this->upload('avatar', UploadedFile::fake()->image('avatar.png', 64, 64));
        $image = CharacterProfileImage::query()->sole();
        $this->seed(AdminRoleSeeder::class);
        $denied = AdminUser::factory()->create();
        $this->actingAs($denied, 'admin')->get(route('admin.character-images.show', ['image' => $image->id]))
            ->assertForbidden();
        try {
            app(ManageCharacterImages::class)->removeAsAdmin($denied, $this->character, 'avatar');
            $this->fail('Expected moderation permission rejection.');
        } catch (AuthorizationException) {
            $this->assertNotNull($image->refresh()->game_character_id);
        }
        $admin = AdminUser::factory()->create();
        $admin->roles()->attach(AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->valueOrFail('id'));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin, 'admin')->get(route('admin.character-images.show', ['image' => $image->id]))
            ->assertOk();
        $this->character->forceFill(['deletion_pending' => true])->save();
        Livewire::test(GameCharactersRelationManager::class, ['ownerRecord' => $this->user,
            'pageClass' => ViewPublicUser::class])->assertTableActionVisible('removeAvatar', $this->character)
            ->callTableAction('removeAvatar', $this->character)->assertHasNoTableActionErrors();
        $this->assertDatabaseHas('character_image_audit', ['admin_id' => $admin->id, 'action' => 'admin_remove']);
        $this->assertNull($image->refresh()->game_character_id);
    }

    public function test_operator_dimensions_formats_feature_disable_and_mutation_throttling_are_enforced(): void
    {
        config()->set(['character-images.avatar_size' => 80, 'character-images.allowed_formats' => 'png',
            'character-images.requests_per_minute' => 1]);
        $this->upload('avatar', UploadedFile::fake()->image('avatar.png', 80, 80));
        $image = CharacterProfileImage::query()->sole();
        try {
            app(ManageCharacterImages::class)->remove($this->user, $this->character->id, 'avatar');
            $this->fail('Expected upload/remove shared rate limit.');
        } catch (ValidationException) {
            $this->assertNotNull($image->refresh()->game_character_id);
        }
        config()->set('character-images.enabled', false);
        $this->get(route('character-images.show', ['image' => $image->id]))->assertNotFound();
        $this->get('/characters/Image%20Knight')->assertOk()
            ->assertDontSeeHtml('src="'.route('character-images.show', ['image' => $image->id]).'"');
        config()->set(['character-images.enabled' => true, 'character-images.requests_per_minute' => 100]);
        $this->expectException(ValidationException::class);
        $this->upload('background', UploadedFile::fake()->image('disallowed.jpg', 326, 150));
    }

    public function test_storage_failure_never_retires_the_saved_image(): void
    {
        $this->upload('avatar', UploadedFile::fake()->image('avatar.png', 64, 64));
        $saved = CharacterProfileImage::query()->sole();
        $disk = Mockery::mock(Filesystem::class);
        /** @var Expectation $write */
        $write = $disk->shouldReceive('put');
        $write->once()->andReturnFalse();
        $factory = Mockery::mock(Factory::class);
        $factory->shouldReceive('disk')->andReturn($disk);
        $this->app->instance(Factory::class, $factory);
        try {
            $this->upload('avatar', UploadedFile::fake()->image('new.png', 64, 64));
            $this->fail('Expected failed storage publication.');
        } catch (RuntimeException) {
            $this->assertSame($this->character->id, $saved->refresh()->game_character_id);
            $this->assertSame(1, CharacterProfileImage::query()->whereNull('game_character_id')->count());
        }
    }

    public function test_account_banned_during_upload_cannot_publish_the_staged_file(): void
    {
        $this->upload('avatar', UploadedFile::fake()->image('avatar.png', 64, 64));
        $saved = CharacterProfileImage::query()->sole();
        $disk = Mockery::mock(Filesystem::class);
        /** @var Expectation $write */
        $write = $disk->shouldReceive('put');
        $write->once()->andReturnUsing(function (): bool {
            $this->user->forceFill(['status' => PublicUserStatus::Banned])->save();

            return true;
        });
        $factory = Mockery::mock(Factory::class);
        $factory->shouldReceive('disk')->andReturn($disk);
        $this->app->instance(Factory::class, $factory);
        try {
            $this->upload('avatar', UploadedFile::fake()->image('new.png', 64, 64));
            $this->fail('Expected ownership/lifecycle revalidation after storage.');
        } catch (AuthorizationException) {
            $this->assertSame($this->character->id, $saved->refresh()->game_character_id);
            $this->assertSame(1, CharacterProfileImage::query()->whereNull('game_character_id')->count());
        }
    }

    public function test_six_generated_functional_test_assets_pass_the_actual_upload_validator(): void
    {
        foreach (glob(__DIR__.'/../Fixtures/character-images/*.png') as $path) {
            $kind = str_starts_with(basename($path), 'avatar-') ? 'avatar' : 'background';
            $this->upload($kind, new UploadedFile($path, basename($path), 'image/png', null, true));
        }
        $this->assertDatabaseCount('character_profile_images', 6);
        $this->assertSame(2, CharacterProfileImage::query()->whereNotNull('game_character_id')->count());
    }

    /** Seed an upload through the same application boundary used by Livewire. */
    private function upload(string $kind, UploadedFile $file): void
    {
        app(ManageCharacterImages::class)->upload($this->user, $this->character->id, $kind, $file);
    }

    /** Confirm source/lifecycle restrictions do not leave staged image records. */
    private function assertBlockedUpload(): void
    {
        try {
            $this->upload('avatar', UploadedFile::fake()->image('avatar.png', 64, 64));
            $this->fail('Expected character image access rejection.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('character_profile_images', 0);
        }
    }
}
