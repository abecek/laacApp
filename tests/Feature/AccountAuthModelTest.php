<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Auth\AdminUserStatus;
use App\Domain\Auth\PublicUserStatus;
use App\Models\AdminUser;
use App\Models\Auth\AdminUserActivityEvent;
use App\Models\Auth\UserLoginEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AccountAuthModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_user_account_columns_live_on_the_app_database(): void
    {
        $schema = Schema::connection('app');

        $this->assertTrue($schema->hasColumns('users', [
            'auth_session_version',
            'status',
            'country_code',
            'gender',
            'phone_country_code',
            'phone_number',
            'phone_e164',
            'two_factor_enabled_at',
            'two_factor_confirmed_at',
            'two_factor_secret',
            'two_factor_recovery_codes',
            'two_factor_last_verified_timestep',
            'recovery_key_hash',
            'recovery_key_lookup_key_id',
            'recovery_key_lookup_digest',
            'recovery_key_generated_at',
            'recovery_key_last_used_at',
            'recovery_key_revoked_at',
            'created_at',
            'updated_at',
        ]));
        $this->assertFalse($schema->hasColumn('users', 'tfs_account_id'));
    }

    public function test_game_account_links_and_operation_journal_are_engine_neutral(): void
    {
        $schema = Schema::connection('app');

        $this->assertTrue($schema->hasColumns('user_game_account_links', [
            'user_id',
            'server_key',
            'driver_key',
            'driver_profile',
            'external_account_id',
            'status',
            'last_reconciled_at',
        ]));
        $this->assertTrue($schema->hasColumns('game_account_operations', [
            'operation_uuid',
            'idempotency_key',
            'user_id',
            'game_account_link_id',
            'server_key',
            'driver_key',
            'driver_profile',
            'operation_type',
            'status',
            'failure_category',
            'duration_ms',
        ]));
    }

    public function test_admin_users_are_stored_separately_from_public_users(): void
    {
        $schema = Schema::connection('app');

        $this->assertTrue($schema->hasColumns('admin_users', [
            'id',
            'nickname',
            'email',
            'email_verified_at',
            'password',
            'status',
            'remember_token',
            'two_factor_enabled_at',
            'two_factor_confirmed_at',
            'two_factor_secret',
            'two_factor_recovery_codes',
            'created_at',
            'updated_at',
        ]));
    }

    public function test_login_event_tables_have_separate_public_and_admin_storage(): void
    {
        $schema = Schema::connection('app');

        $this->assertTrue($schema->hasColumns('users_login_events', [
            'id',
            'user_id',
            'ip_address',
            'user_agent',
            'logged_in_at',
            'created_at',
            'updated_at',
        ]));

        $this->assertTrue($schema->hasColumns('admin_user_activity_events', [
            'id',
            'actor_admin_user_id',
            'activity_type',
            'target_type',
            'target_id',
            'context',
            'ip_address_hash',
            'user_agent_hash',
            'created_at',
        ]));

        $this->assertFalse($schema->hasColumn('admin_user_activity_events', 'logged_in_at'));
        $this->assertFalse($schema->hasColumn('admin_user_activity_events', 'updated_at'));
    }

    public function test_email_change_methods_share_one_request_table_without_legacy_storage(): void
    {
        $schema = Schema::connection('app');

        $this->assertTrue($schema->hasColumns('user_email_change_requests', [
            'user_id',
            'method',
            'old_email',
            'new_email',
            'status',
            'requested_at',
            'expires_at',
            'confirmed_at',
            'cancelled_at',
            'support_ticket_id',
            'reported_at',
        ]));
        $this->assertSame(0, DB::connection('app')->table('user_email_change_history')->count());
        $this->assertFalse($schema->hasTable('user_recovery_key_email_changes'));
    }

    public function test_models_use_the_application_database_connection(): void
    {
        $this->assertSame('app', (new User)->getConnectionName());
        $this->assertSame('app', (new AdminUser)->getConnectionName());
        $this->assertSame('app', (new UserLoginEvent)->getConnectionName());
        $this->assertSame('app', (new AdminUserActivityEvent)->getConnectionName());
    }

    public function test_factories_create_public_and_admin_users_with_typed_statuses(): void
    {
        $publicUser = User::factory()->create();
        $adminUser = AdminUser::factory()->create();

        $this->assertInstanceOf(PublicUserStatus::class, $publicUser->getAttribute('status'));
        $this->assertSame(PublicUserStatus::Active, $publicUser->getAttribute('status'));
        $this->assertInstanceOf(AdminUserStatus::class, $adminUser->status);
        $this->assertSame(AdminUserStatus::Active, $adminUser->status);
    }

    public function test_login_event_models_relate_to_their_own_identity_tables(): void
    {
        $publicLoginEvent = UserLoginEvent::factory()->create();
        $adminActivityEvent = AdminUserActivityEvent::factory()->create();

        $this->assertInstanceOf(User::class, $publicLoginEvent->user);
        $this->assertInstanceOf(AdminUser::class, $adminActivityEvent->actorAdminUser);
    }

    public function test_status_enums_define_the_planned_account_states(): void
    {
        $this->assertSame([
            'pending_email_verification',
            'active',
            'suspended',
            'banned',
            'deleted',
        ], array_column(PublicUserStatus::cases(), 'value'));

        $this->assertSame([
            'pending_activation',
            'active',
            'disabled',
            'deleted',
        ], array_column(AdminUserStatus::cases(), 'value'));
    }

    public function test_auth_configuration_defines_the_future_admin_provider(): void
    {
        $this->assertSame(AdminUser::class, config('auth.providers.admin_users.model'));
        $this->assertSame('admin_users', config('auth.guards.admin.provider'));
    }
}
