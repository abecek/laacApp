<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Auth\PublicUserStatus;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameDriver\GameSyncCheckpoint;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class GameAccountDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'game-driver.driver' => 'tfs',
            'game-driver.profile' => 'nekiro-1.5-8.6',
            'game-driver.server_key' => 'primary',
            'game-worlds.default' => 'primary',
            'game-worlds.worlds' => ['primary' => ['name' => 'Primary', 'server_key' => 'primary', 'public' => true]],
            'game-server-status.host' => '',
        ]);
    }

    public function test_dashboard_requires_auth_and_does_not_guess_ownership_for_an_unlinked_user(): void
    {
        $this->get('/account')->assertRedirectContains('/login');
        $owner = $this->user();
        $this->link($owner);
        $this->character('1', 'Other Account Character');

        $this->actingAs($this->user())->get('/account')->assertOk()
            ->assertSee('You do not have a linked game account.')
            ->assertDontSee('My characters')->assertDontSee('Other Account Character');
    }

    public function test_dashboard_distinguishes_unknown_active_and_expired_account_premium(): void
    {
        $user = $this->user();
        $link = $this->link($user);
        $this->actingAs($user)->get('/account')->assertOk()->assertViewHas(
            'gameAccount',
            fn ($account): bool => $account->hasActivePremium === null,
        );

        $link->update(['premium_ends_at' => now()->addDay()->getTimestamp()]);
        $this->get('/account')->assertOk()->assertSee('Premium')->assertViewHas(
            'gameAccount',
            fn ($account): bool => $account->hasActivePremium === true,
        );
        $this->travel(2)->days();
        $this->get('/account')->assertOk()->assertViewHas(
            'gameAccount',
            fn ($account): bool => $account->hasActivePremium === false,
        );
    }

    public function test_dashboard_panel_headings_use_the_shared_section_label(): void
    {
        config(['game-houses.enabled' => true, 'game-houses.mode' => 'read', 'game-guilds.enabled' => true]);

        $this->actingAs($this->user())->get('/account')->assertOk()
            ->assertSeeHtml('<h2 id="game-account-title" class="laac-section-label">')
            ->assertSeeHtml('<h2 class="laac-section-label">My houses</h2>')
            ->assertSeeHtml('<h2 class="laac-section-label">My house bids</h2>')
            ->assertSeeHtml('<h2 class="laac-section-label">Guilds</h2>');
    }

    public function test_dashboard_shows_each_nonactive_link_state_without_disclosing_characters(): void
    {
        $user = $this->user();
        $link = $this->link($user);
        $this->character('1', 'Withheld Character');
        $this->actingAs($user);

        $verificationMessage = 'Verify your email to activate your game account.';
        foreach ([
            GameAccountLinkStatus::Pending->value => 'Game account link pending',
            GameAccountLinkStatus::PendingEmailVerification->value => $verificationMessage,
            GameAccountLinkStatus::ReconciliationRequired->value => 'Your game account link needs attention.',
            GameAccountLinkStatus::Disabled->value => 'Your game account link is inactive.',
        ] as $status => $label) {
            $link->update(['status' => $status]);
            $this->get('/account')->assertOk()->assertSee($label)
                ->assertDontSee('My characters')->assertDontSee('Withheld Character');
        }
    }

    public function test_dashboard_rejects_incompatible_and_incomplete_active_links(): void
    {
        $user = $this->user();
        $link = $this->link($user);
        $this->character('1', 'Withheld Character');
        $this->actingAs($user);

        $link->update(['driver_profile' => 'old-profile']);
        $this->get('/account')->assertOk()->assertSee('Your game account link needs attention.')
            ->assertDontSee('Withheld Character');

        $link->update(['driver_profile' => 'nekiro-1.5-8.6', 'external_account_id' => null]);
        $this->get('/account')->assertOk()->assertSee('Your game account link needs attention.')
            ->assertDontSee('My characters');
    }

    public function test_dashboard_reads_only_owned_local_rows_even_before_a_full_sync(): void
    {
        $user = $this->user();
        $this->link($user);
        $this->character('1', 'Zeta Knight', ['privileged' => true]);
        $this->character('2', 'Alpha Knight');
        $this->character('3', 'Ambiguous Knight');
        $this->character('4', 'Ambiguous Knight', ['external_account_id' => 'another-account']);
        $this->character('5', 'Another Player', ['external_account_id' => 'another-account']);
        $this->character('6', 'Other World', ['server_key' => 'secondary']);
        $this->character('7', 'Other Driver', ['driver_key' => 'another-driver']);
        $this->character('8', 'Old Profile', ['driver_profile' => 'old-profile']);
        $this->character('9', 'Hidden Character', ['visible' => false]);
        $this->character('10', 'Missing Character', ['source_missing_at' => now()]);
        config([
            'game-account.enabled' => false,
            'database.connections.game.driver' => 'unavailable',
            'database.connections.game_runtime.driver' => 'unavailable',
        ]);
        DB::listen(fn ($query) => $this->assertSame('app', $query->connectionName));

        $this->actingAs($user)->get('/pl/account')->assertOk()
            ->assertSeeInOrder([
                'Konto gry powiązane', 'Moje postacie', 'Alpha Knight', 'Ambiguous Knight', 'Zeta Knight',
            ])
            ->assertSee('<table aria-labelledby="owned-characters-title"', false)
            ->assertSeeInOrder(['Postać', 'Profesja', 'Poziom', 'Alpha Knight', 'Elite Knight', '42'])
            ->assertSee('href="https://laac.test/pl/characters/Alpha%20Knight"', false)
            ->assertDontSee('/characters/Ambiguous%20Knight', false)->assertDontSee('/characters/Zeta%20Knight', false)
            ->assertDontSee('Another Player')->assertDontSee('Other World')->assertDontSee('Other Driver')
            ->assertDontSee('Old Profile')->assertDontSee('Hidden Character')->assertDontSee('Missing Character')
            ->assertDontSee('engine-account-secret')->assertDontSee('Ostatnia synchronizacja postaci');
    }

    public function test_dashboard_distinguishes_missing_data_from_a_compatible_successful_empty_sync(): void
    {
        $user = $this->user();
        $this->link($user);
        $this->actingAs($user)->get('/account')->assertOk()
            ->assertSee('Your character data is not available yet.')->assertDontSee('Last character sync');

        $checkpoint = GameSyncCheckpoint::query()->create([
            'server_key' => 'primary', 'driver_key' => 'tfs', 'driver_profile' => 'old-profile',
            'dataset' => 'characters', 'last_run_id' => 1, 'last_successful_sync_at' => '2026-11-06 18:00:00',
        ]);
        $this->get('/account')->assertOk()->assertSee('Your character data is not available yet.');

        $checkpoint->update(['driver_profile' => 'nekiro-1.5-8.6']);
        $this->get('/br/account')->assertOk()->assertSee('Meus personagens')
            ->assertSee('Nenhum personagem para exibir na última sincronização.')
            ->assertSee('Última sincronização de personagens')->assertSee('2026-11-06 18:00 UTC');
    }

    private function user(): User
    {
        return User::factory()->create(['status' => PublicUserStatus::Active, 'email_verified_at' => now()]);
    }

    private function link(User $user): UserGameAccountLink
    {
        return $user->gameAccountLinks()->create([
            'server_key' => 'primary', 'driver_key' => 'tfs', 'driver_profile' => 'nekiro-1.5-8.6',
            'external_account_id' => 'engine-account-secret', 'status' => GameAccountLinkStatus::Active,
        ]);
    }

    /** @param array<string, mixed> $overrides */
    private function character(string $id, string $name, array $overrides = []): void
    {
        GameCharacter::query()->create(array_replace([
            'server_key' => 'primary', 'driver_key' => 'tfs', 'driver_profile' => 'nekiro-1.5-8.6',
            'external_character_id' => $id, 'external_account_id' => 'engine-account-secret', 'name' => $name,
            'name_normalized' => strtolower($name), 'level' => 42, 'experience' => '100',
            'vocation_key' => '8', 'vocation_name' => 'Elite Knight', 'sex_key' => 'male',
            'visible' => true, 'privileged' => false,
        ], $overrides));
    }
}
