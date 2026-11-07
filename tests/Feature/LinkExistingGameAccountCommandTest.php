<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameAccount\SynchronizeLinkedGameAccountCredentials;
use App\Domain\Auth\PublicUserStatus;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class LinkExistingGameAccountCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'game-driver.driver' => 'tfs',
            'game-driver.profile' => 'nekiro-1.5-8.6',
            'game-driver.server_key' => 'primary',
            'database.connections.game' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'database.connections.game_runtime.driver' => 'unavailable',
        ]);
        DB::purge('game');
        Schema::connection('game')->create('accounts', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->string('password');
            $table->integer('type');
        });
    }

    protected function tearDown(): void
    {
        DB::purge('game');
        parent::tearDown();
    }

    public function test_id_mode_previews_then_links_a_god_account_without_managing_credentials(): void
    {
        $user = $this->user();
        $this->gameAccount(2);
        $arguments = ['mode' => 'id', 'identity' => (string) $user->id, 'tfs-account-id' => '2'];

        $this->artisan('game:accounts:link-existing', $arguments + ['--dry-run' => true])
            ->expectsOutputToContain('Dry run: verified')->assertSuccessful();
        $this->assertDatabaseCount('user_game_account_links', 0);
        $this->assertDatabaseCount('game_account_operations', 0);

        $this->artisan('game:accounts:link-existing', $arguments)->assertSuccessful();
        $this->assertDatabaseHas('user_game_account_links', [
            'user_id' => $user->id, 'external_account_id' => '2', 'status' => 'active', 'credentials_managed' => false,
        ]);
        $this->assertDatabaseHas('game_account_operations', [
            'user_id' => $user->id, 'external_account_id' => '2', 'operation_type' => 'link_existing',
            'status' => 'completed',
        ]);

        config(['game-account.enabled' => true]);
        $credentials = app(SynchronizeLinkedGameAccountCredentials::class);
        $credentials->ensurePasswordCanBeUpdated($user);
        $this->assertNull($credentials->updatePassword($user, 'new-portal-password'));
        $this->assertNull($credentials->updateEmail($user, 'new-portal@example.test'));
        $this->assertDatabaseHas('accounts', [
            'id' => 2, 'password' => 'engine-password-hash', 'email' => 'legacy@example.test', 'type' => 6,
        ], 'game');
        $this->assertDatabaseCount('game_account_operations', 1);

        $this->artisan('game:accounts:link-existing', $arguments)
            ->expectsOutputToContain('already has a link')->assertFailed();
    }

    public function test_single_value_modes_require_a_unique_match_on_both_sides(): void
    {
        $this->user();
        $this->gameAccount(2);

        $this->artisan('game:accounts:link-existing', [
            'mode' => 'nickname', 'identity' => 'LEGACY', '--dry-run' => true,
        ])->assertSuccessful();
        $this->artisan('game:accounts:link-existing', [
            'mode' => 'email', 'identity' => 'LEGACY@example.test', '--dry-run' => true,
        ])->assertSuccessful();

        $this->gameAccount(3, 'OTHER');
        $this->artisan('game:accounts:link-existing', ['mode' => 'email', 'identity' => 'legacy@example.test'])
            ->expectsOutputToContain('exactly one game account')->assertFailed();
        $this->assertDatabaseCount('user_game_account_links', 0);
    }

    public function test_explicit_ids_do_not_override_identity_mismatches_and_arguments_are_strict(): void
    {
        $user = $this->user();
        $this->gameAccount(2, 'OTHER');
        $this->artisan('game:accounts:link-existing', [
            'mode' => 'id', 'identity' => (string) $user->id, 'tfs-account-id' => '2',
        ])->expectsOutputToContain('nickname and email must both match')->assertFailed();
        $this->artisan('game:accounts:link-existing', ['mode' => 'id', 'identity' => (string) $user->id])
            ->expectsOutputToContain('requires a positive LAAC user ID and TFS account ID')->assertFailed();
        $this->assertDatabaseCount('user_game_account_links', 0);
        $this->assertDatabaseCount('game_account_operations', 0);
    }

    private function user(): User
    {
        return User::factory()->create([
            'nickname' => 'legacy', 'email' => 'legacy@example.test', 'status' => PublicUserStatus::Active,
            'email_verified_at' => now(),
        ]);
    }

    private function gameAccount(int $id, string $nickname = 'LEGACY'): void
    {
        DB::connection('game')->table('accounts')->insert([
            'id' => $id, 'name' => $nickname, 'email' => 'legacy@example.test',
            'password' => 'engine-password-hash', 'type' => 6,
        ]);
    }
}
