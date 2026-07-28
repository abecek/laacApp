<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Filament\Auth\AdminLoginResponse;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\TestCase;

class AdminPanelCustomPathTest extends TestCase
{
    use RefreshDatabase;

    private ?string $originalAdminPanelPath = null;

    private ?string $originalServerAdminPanelPath = null;

    private ?string $originalEnvAdminPanelPath = null;

    /**
     * Bootstrap Laravel with the custom admin path before Filament registers panel routes.
     */
    public function createApplication()
    {
        $this->originalAdminPanelPath = getenv('ADMIN_PANEL_PATH') === false
            ? null
            : (string) getenv('ADMIN_PANEL_PATH');
        $this->originalServerAdminPanelPath = $_SERVER['ADMIN_PANEL_PATH'] ?? null;
        $this->originalEnvAdminPanelPath = $_ENV['ADMIN_PANEL_PATH'] ?? null;

        putenv('ADMIN_PANEL_PATH=secretAdmin');
        $_SERVER['ADMIN_PANEL_PATH'] = 'secretAdmin';
        $_ENV['ADMIN_PANEL_PATH'] = 'secretAdmin';

        return parent::createApplication();
    }

    protected function tearDown(): void
    {
        if ($this->originalAdminPanelPath === null) {
            putenv('ADMIN_PANEL_PATH');
        } else {
            putenv('ADMIN_PANEL_PATH='.$this->originalAdminPanelPath);
        }

        $this->restoreEnvironmentArrayValue($_SERVER, $this->originalServerAdminPanelPath);
        $this->restoreEnvironmentArrayValue($_ENV, $this->originalEnvAdminPanelPath);

        parent::tearDown();
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_custom_admin_panel_path_changes_login_and_dashboard_urls(): void
    {
        $this->withoutVite();

        $this->get('/secretAdmin/login')
            ->assertOk();

        $this->get('/secretAdmin/dashboard')
            ->assertRedirect('/secretAdmin/login');

        $this->get('/admin/login')
            ->assertNotFound();
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_admin_login_redirect_uses_the_configured_panel_path(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $panelUrl = (string) Filament::getPanel('admin')->getUrl();
        $request = Request::create('/secretAdmin/login', 'POST');
        $request->setLaravelSession(app('session.store'));
        $request->session()->put(
            'url.intended',
            $panelUrl.'/admin-users?tableSearch=configured',
        );

        $response = app(AdminLoginResponse::class)->toResponse($request);

        $this->assertSame(
            $panelUrl.'/admin-users?tableSearch=configured',
            $response->getTargetUrl(),
        );
    }

    /**
     * Restore mutable PHP environment arrays after custom path bootstrap tests.
     *
     * @param  array<string, string>  $environment
     */
    private function restoreEnvironmentArrayValue(array &$environment, ?string $originalValue): void
    {
        if ($originalValue === null) {
            unset($environment['ADMIN_PANEL_PATH']);

            return;
        }

        $environment['ADMIN_PANEL_PATH'] = $originalValue;
    }
}
