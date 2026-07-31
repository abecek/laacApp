<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\AdminUser;
use App\Models\Auth\AdminRole;
use Database\Seeders\AdminRoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\TestCase;

class AdminRequiredTwoFactorTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Bootstrap the panel with mandatory admin MFA instead of the suite-wide disabled setting.
     */
    public function createApplication()
    {
        putenv('ADMIN_TWO_FACTOR_ENABLED=true');
        putenv('ADMIN_TWO_FACTOR_REQUIRED=true');
        $_SERVER['ADMIN_TWO_FACTOR_ENABLED'] = 'true';
        $_SERVER['ADMIN_TWO_FACTOR_REQUIRED'] = 'true';
        $_ENV['ADMIN_TWO_FACTOR_ENABLED'] = 'true';
        $_ENV['ADMIN_TWO_FACTOR_REQUIRED'] = 'true';

        return parent::createApplication();
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_every_unenrolled_admin_including_super_admin_is_redirected_to_setup(): void
    {
        $this->withoutVite();
        $this->seed(AdminRoleSeeder::class);

        $adminUser = AdminUser::factory()->create();
        $adminUser->roles()->attach(AdminRole::query()->where('key', 'super_admin')->sole());

        $this->actingAs($adminUser, 'admin')
            ->get('/admin/dashboard')
            ->assertRedirect(Filament::getSetUpRequiredMultiFactorAuthenticationUrl());

        $this->get(Filament::getSetUpRequiredMultiFactorAuthenticationUrl())
            ->assertOk();
    }
}
