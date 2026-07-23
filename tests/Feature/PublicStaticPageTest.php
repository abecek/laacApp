<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\AgreementSeeder;
use Database\Seeders\AgreementVersionDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicStaticPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_server_rules_page_renders_current_agreement_version(): void
    {
        $this->withoutVite();
        $this->seed(AgreementSeeder::class);

        $this->get(route('server.rules'))
            ->assertOk()
            ->assertSee('Server Rules')
            ->assertSee('Version 1.0')
            ->assertSee('Respect other players and staff members.')
            ->assertDontSee('Future Consent Flow');
    }

    public function test_server_rules_page_keeps_newer_demo_version_after_base_seeder_is_rerun(): void
    {
        $this->withoutVite();
        $this->seed(AgreementSeeder::class);
        $this->seed(AgreementVersionDemoSeeder::class);
        $this->seed(AgreementSeeder::class);

        $this->get(route('server.rules'))
            ->assertOk()
            ->assertSee('Version 2.0')
            ->assertSee('Updated local Server Rules preview')
            ->assertDontSee('Respect other players and staff members');
    }

    public function test_server_rules_page_uses_real_localized_agreement_content(): void
    {
        $this->withoutVite();
        $this->seed(AgreementSeeder::class);

        $this->get('/pl/server-rules')
            ->assertOk()
            ->assertSee('Regulamin serwera')
            ->assertSee('Uczciwa gra')
            ->assertDontSee('Fair play');

        $this->get('/br/server-rules')
            ->assertOk()
            ->assertSee('Regras do servidor')
            ->assertSee('Jogo justo');
    }

    public function test_support_page_renders_public_ticket_form(): void
    {
        $this->withoutVite();

        $this->get(route('support.index'))
            ->assertOk()
            ->assertSee('Support')
            ->assertSee('Create Ticket')
            ->assertDontSee('CAPTCHA Placeholder')
            ->assertSee('Optional Game Position');
    }

    public function test_authenticated_user_is_redirected_from_public_support_to_account_support(): void
    {
        $this->withoutVite();

        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('support.index'))
            ->assertRedirect(route('account.support.index'));
    }

    public function test_public_navigation_links_to_server_rules_and_support(): void
    {
        $this->withoutVite();

        $this->get(route('home'))
            ->assertOk()
            ->assertSee(route('support.index'), false)
            ->assertSee(route('server.rules'), false);

        $this->get(route('register.show'))
            ->assertOk()
            ->assertSee(route('server.rules'), false);
    }

    public function test_authenticated_public_navigation_links_to_account_support(): void
    {
        $this->withoutVite();

        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('home'))
            ->assertOk()
            ->assertSee(route('account.support.index'), false);
    }
}
