<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameDriver\GameDriverRegistry;
use App\Application\GameGuild\Avatars\CleanupGuildAvatars;
use App\Application\GameGuild\Avatars\ManageGuildAvatar;
use App\Application\GameGuild\Data\GameGuildSnapshotData;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GuildImageFile;
use App\Models\GameGuild\GuildOperation;
use App\Models\User;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Support\GameDriver\FakeGuildDriver;
use Tests\TestCase;

class GuildAvatarsTest extends TestCase
{
    use RefreshDatabase;

    private FakeGuildDriver $driver;

    private GameGuild $guild;

    private User $leader;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config()->set(['game-driver.driver' => 'guild-test', 'game-driver.profile' => 'test']);
        $this->driver = new FakeGuildDriver;
        app(GameDriverRegistry::class)->register('guild-test', fn () => $this->driver);
        $this->driver->guilds = new GameGuildSnapshotData(['guilds' => [['external_id' => '1', 'name' => 'Knights',
            'leader_id' => '42', 'creationdata' => 1000]], 'ranks' => [], 'memberships' => [], 'invites' => []]);
        $this->artisan('game:sync:guilds')->assertSuccessful();
        $this->guild = GameGuild::query()->sole();
        $this->leader = User::factory()->create();
        $this->leader->gameAccountLinks()->create(['server_key' => 'primary', 'driver_key' => 'guild-test',
            'driver_profile' => 'test', 'external_account_id' => '100', 'status' => 'active']);
    }

    public function test_sanitized_private_avatar_replacement_removal_and_orphan_cleanup(): void
    {
        $action = app(ManageGuildAvatar::class);
        $action->change($this->leader, $this->guild, UploadedFile::fake()->image('avatar.jpg', 128, 128));
        $first = GuildImageFile::query()->sole();
        $this->get('/guilds/images/'.$first->id)->assertOk()->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $action->change($this->leader, $this->guild->refresh(), UploadedFile::fake()->image('next.png', 128, 128));
        $this->get('/guilds/images/'.$first->id)->assertNotFound();
        $this->assertNull($first->refresh()->guild_id);
        $second = GuildImageFile::query()->whereNotNull('guild_id')->sole();
        $action->change($this->leader, $this->guild->refresh(), null);
        $audit = GuildOperation::query()->where('action', 'avatar_remove')->sole()->payload;
        $this->assertSame($second->id, $audit['before']['image_id']);
        $this->assertNull($audit['after']['image_id']);
        $this->assertNull($this->guild->refresh()->avatar_path);
        $this->get('/guilds/images/'.$second->id)->assertNotFound();
        $this->travel(2)->hours();
        app(CleanupGuildAvatars::class)->run();
        $this->assertDatabaseCount('guild_image_files', 0);
        Storage::disk('local')->assertMissing($first->path);
        Storage::disk('local')->assertMissing($second->path);
    }

    public function test_dimensions_and_disguised_svg_are_rejected_without_changing_the_attachment(): void
    {
        foreach ([UploadedFile::fake()->image('wrong.png', 129, 128),
            UploadedFile::fake()->createWithContent('fake.png', '<svg onload="alert(1)"></svg>')] as $file) {
            try {
                app(ManageGuildAvatar::class)->change($this->leader, $this->guild, $file);
                $this->fail('Unsafe or incorrectly sized image was accepted.');
            } catch (ValidationException) {
                $this->assertNull($this->guild->refresh()->avatar_path);
            }
        }
        $this->assertDatabaseCount('guild_image_files', 0);
    }

    public function test_lost_source_leadership_denies_avatar_mutations(): void
    {
        $this->driver->role = 'vice_leader';
        $this->expectException(AuthorizationException::class);
        app(ManageGuildAvatar::class)->change($this->leader, $this->guild,
            UploadedFile::fake()->image('avatar.png', 128, 128));
    }

    public function test_cleanup_propagates_transaction_listener_failure_without_removing_retry_metadata(): void
    {
        $id = (string) Str::ulid();
        $image = GuildImageFile::query()->create(['id' => $id, 'path' => 'guild-images/'.$id.'.png',
            'size_bytes' => 123, 'updated_at' => now()->subHours(2)]);
        $connection = DB::connection('app');
        $level = $connection->transactionLevel();
        $failure = new DomainException('Injected transaction lifecycle listener failure.');
        $failOnce = true;
        $connection->beforeStartingTransaction(static function () use (&$failOnce, $failure): void {
            if ($failOnce) {
                $failOnce = false;
                throw $failure;
            }
        });
        try {
            app(CleanupGuildAvatars::class)->run();
            $this->fail('A transaction lifecycle failure was silently swallowed.');
        } catch (DomainException $caught) {
            $this->assertSame($failure, $caught);
            $this->assertSame($level, $connection->transactionLevel());
            $this->assertDatabaseHas('guild_image_files', ['id' => $image->id, 'guild_id' => null]);
        }
    }
}
