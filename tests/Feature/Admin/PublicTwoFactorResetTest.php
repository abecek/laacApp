<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminUserActivityType;
use App\Filament\Resources\PublicUsers\Pages\ViewPublicUser;
use App\Models\AdminUser;
use App\Models\Auth\AdminPermission;
use App\Models\Auth\AdminRole;
use App\Models\User;
use Database\Seeders\AdminRoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

final class PublicTwoFactorResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_dedicated_permission_can_reset_one_public_users_mfa(): void
    {
        Notification::fake();
        config()->set('public-two-factor.enabled', true);
        $this->seed(AdminRoleSeeder::class);
        $admin = $this->adminWithPermissions([
            AdminPermissionKey::AdminAccess,
            AdminPermissionKey::PublicUsersView,
            AdminPermissionKey::PublicUsersTwoFactorReset,
        ]);
        $publicUser = User::factory()->create([
            'two_factor_secret' => 'PUBLICTOTPSECRET',
            'two_factor_recovery_codes' => [],
            'two_factor_enabled_at' => now(),
            'two_factor_confirmed_at' => now(),
            'auth_session_version' => 4,
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin, 'admin');

        Livewire::test(ViewPublicUser::class, ['record' => $publicUser->getKey()])
            ->assertActionVisible('resetTwoFactor')
            ->callAction('resetTwoFactor')
            ->assertHasNoActionErrors();

        $publicUser->refresh();
        $this->assertFalse($publicUser->hasPublicTwoFactorAuthentication());
        $this->assertSame(5, $publicUser->auth_session_version);
        $this->assertAuthenticatedAs($admin, 'admin');
        $this->assertDatabaseHas('admin_user_activity_events', [
            'actor_admin_user_id' => $admin->getKey(),
            'activity_type' => AdminUserActivityType::PublicUserTwoFactorReset->value,
            'target_type' => 'public_user',
            'target_id' => $publicUser->getKey(),
        ], 'app');
    }

    public function test_reset_action_is_hidden_without_permission_or_while_public_mfa_is_disabled(): void
    {
        $this->seed(AdminRoleSeeder::class);
        $admin = $this->adminWithPermissions([
            AdminPermissionKey::AdminAccess,
            AdminPermissionKey::PublicUsersView,
        ]);
        $publicUser = User::factory()->create([
            'two_factor_secret' => 'PUBLICTOTPSECRET',
            'two_factor_enabled_at' => now(),
            'two_factor_confirmed_at' => now(),
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin, 'admin');

        config()->set('public-two-factor.enabled', true);
        Livewire::test(ViewPublicUser::class, ['record' => $publicUser->getKey()])
            ->assertActionHidden('resetTwoFactor');

        $admin->roles()->firstOrFail()->permissions()->attach(
            AdminPermission::query()->where('key', AdminPermissionKey::PublicUsersTwoFactorReset->value)->sole(),
        );
        config()->set('public-two-factor.enabled', false);

        Livewire::test(ViewPublicUser::class, ['record' => $publicUser->getKey()])
            ->assertActionHidden('resetTwoFactor');
    }

    /**
     * @param  list<AdminPermissionKey>  $permissions
     */
    private function adminWithPermissions(array $permissions): AdminUser
    {
        $role = AdminRole::query()->create([
            'key' => 'public_two_factor_operator',
            'name' => 'Public two-factor operator',
        ]);
        $role->permissions()->sync(AdminPermission::query()
            ->whereIn('key', array_map(static fn (AdminPermissionKey $key): string => $key->value, $permissions))
            ->pluck('id'));

        $admin = AdminUser::factory()->create();
        $admin->roles()->attach($role);

        return $admin;
    }
}
