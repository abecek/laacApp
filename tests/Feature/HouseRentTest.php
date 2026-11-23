<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameBridge\Contracts\GameBridgeProviderInterface;
use App\Application\GameBridge\Contracts\GameBridgeTransportInterface;
use App\Application\GameBridge\ReconcileGameBridgeOperation;
use App\Application\GameDriver\GameDriverRegistry;
use App\Application\GameHouse\Data\HouseSnapshotData;
use App\Application\GameHouse\Notifications\GuildHouseRentReviewNotification;
use App\Application\GameHouse\Notifications\HousePremiumExpiryNotification;
use App\Application\GameHouse\Notifications\HouseRentRepossessionNotification;
use App\Application\GameHouse\Rent\AdvanceHousePossession;
use App\Application\GameHouse\Rent\AdvanceHouseRent;
use App\Application\GameHouse\Rent\FinalizeHouseDisposition;
use App\Application\GameHouse\Rent\NotifyHousePremiumExpiry;
use App\Application\GameHouse\Rent\QueueHouseDisposition;
use App\Application\GameHouse\Rent\ResolveGuildHousePremiumReview;
use App\Application\GameHouse\Rent\ResolveGuildHouseRentReview;
use App\Application\GameHouse\Rent\SendHouseRentWarnings;
use App\Domain\Auth\AdminRoleKey;
use App\Domain\GameAccount\Contracts\GameAccountLookupInterface as AccountLookup;
use App\Domain\GameAccount\GameAccountRecordData;
use App\Domain\GameDriver\Contracts\GameDriverInterface;
use App\Domain\GameDriver\GameDriverApiVersion;
use App\Domain\GameDriver\GameDriverCapability;
use App\Domain\GameDriver\GameDriverDescriptor;
use App\Filament\Resources\GameHouses\Pages\ViewGameHouse;
use App\Livewire\Public\GameHouse\AccountHouses;
use App\Livewire\Public\GameHouse\AccountHouseWarnings;
use App\Livewire\Public\GameHouse\HouseRentPanel;
use App\Models\AdminUser;
use App\Models\Auth\AdminRole;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GameGuildMembership;
use App\Models\GameGuild\GameGuildRank;
use App\Models\GameGuild\GuildActivity;
use App\Models\GameHouse\GameHouse;
use App\Models\GameHouse\HousePossessionCase;
use App\Models\GameHouse\HouseRentBill;
use App\Models\GameHouse\HouseRentMail;
use App\Models\User;
use Database\Seeders\AdminRoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use RuntimeException;
use Tests\Support\GameDriver\FakeGameBridgeTransport;
use Tests\Support\GameDriver\FakeGuildDriver;
use Tests\Support\GameDriver\FakeHouseDriver;
use Tests\TestCase;

final class HouseRentTest extends TestCase
{
    use RefreshDatabase;

    private const array SCOPE = ['server_key' => 'primary', 'driver_key' => 'guild-test', 'driver_profile' => 'test'];

    public function test_bulk_override_respects_town_zero_and_force(): void
    {
        config()->set(['game-driver.driver' => 'guild-test', 'game-driver.profile' => 'test']);
        $house = $this->makeHouse(['rent_override' => 0]);
        $other = $this->makeHouse(['external_id' => '20', 'town_id' => '2']);

        $this->artisan('game:houses:set-rent', ['rate' => '5', '--town' => '1'])->assertSuccessful();
        $this->assertSame(0, $house->refresh()->rent_override);
        $this->artisan('game:houses:set-rent', [
            'rate' => '5', '--town' => '1', '--force' => true, '--dry-run' => true,
        ])->assertSuccessful();
        $this->assertSame(0, $house->refresh()->rent_override);
        $this->artisan('game:houses:set-rent', ['rate' => '5', '--town' => '1', '--force' => true])
            ->assertSuccessful();
        $this->assertSame(100, $house->refresh()->rent_override);
        $this->assertNull($other->refresh()->rent_override);
        $this->assertDatabaseCount('game_house_audits', 1);
    }

    public function test_failed_debit_counts_once_and_retries_the_frozen_bill(): void
    {
        config()->set(['game-driver.driver' => 'guild-test', 'game-driver.profile' => 'test',
            'game-houses.mode' => 'read_write', 'game-houses.rent.enabled' => true, 'game-bridge.enabled' => true,
            'game-houses.rent.interval' => '2m', 'game-houses.rent.retry' => '1m', 'game-houses.rent.grace' => '5m',
            'game-houses.rent.maximum_attempts' => 3, 'game-houses.rent.maximum_warnings' => 1,
            'game-houses.rent.mail_enabled' => true]);
        $fake = new FakeGameBridgeTransport;
        $fake->additionalOperations = [AdvanceHouseRent::OPERATION];
        $driver = new FakeGuildDriver;
        $driver->bridge = $fake;
        app(GameDriverRegistry::class)->register('guild-test', fn () => $driver);
        GameCharacter::query()->create([...self::SCOPE, 'name' => 'Rent Payer', 'name_normalized' => 'rent payer',
            'external_character_id' => '42', 'external_account_id' => '10', 'level' => 50, 'experience' => '10000',
            'vocation_key' => '4', 'sex_key' => 'male', 'visible' => true, 'privileged' => false]);
        $user = User::factory()->create();
        $user->gameAccountLinks()->create([...self::SCOPE, 'external_account_id' => '10', 'status' => 'active']);
        $house = $this->makeHouse(['next_rent_at' => time() - 1, 'rent_ownership_key' => 'character:42:3']);
        $rent = app(AdvanceHouseRent::class);
        $rent->run();
        $rent->run();
        $first = GameBridgeOperation::query()->sole();
        $this->assertSame(1, $fake->sends);

        $fake->states[$first->id] = 'rejected';
        $fake->resultCodes[$first->id] = 'insufficient_funds';
        $this->assertSame('1:60', json_decode($first->payload, true, flags: JSON_THROW_ON_ERROR)['warn']);
        $nextAttemptAt = time() + 42;
        $fake->resultData[$first->id] = ['nextAttemptAt' => (string) $nextAttemptAt];
        $reconcile = app(ReconcileGameBridgeOperation::class);
        $reconcile->run($first);
        $reconcile->run($first->refresh());
        $bill = HouseRentBill::query()->sole();
        $this->assertSame('overdue', $bill->state);
        $this->assertSame(1, $bill->failures);
        $this->assertSame($nextAttemptAt, $bill->next_attempt_at);

        config()->set(['game-houses.enabled' => true, 'game-houses.rent.maximum_attempts' => 5]);
        $this->actingAs($user);
        Livewire::test(AccountHouseWarnings::class)
            ->assertSee('Remaining attempts before the limit: 2 of 3.')
            ->assertSee('the house becomes available again')
            ->assertSee('payment protection ends (5 minutes).');
        Mail::shouldReceive('html')->once()->andThrow(new RuntimeException('Mail transport unavailable.'));
        Mail::shouldReceive('html')->twice()->withArgs(
            fn (string $html): bool => str_contains($html, 'Test House (Rent Payer) has overdue rent of 200 gold.')
                && str_contains($html, 'Sign in to pay the overdue rent on the house page')
                && str_contains($html, public_route('houses.show', ['houseId' => $house->id]).'#house-rent')
                && str_contains($html, 'Pay overdue rent'),
        );
        $mailer = app(SendHouseRentWarnings::class);
        $mailer->run();
        $this->assertNull($bill->attempts()->sole()->mail_dispatched_at);
        $mailer->run();
        $mailer->run();
        $this->assertNotNull($bill->attempts()->sole()->mail_dispatched_at);

        $house->update(['market_held' => true]);
        Livewire::test(HouseRentPanel::class, ['houseId' => $house->id])
            ->assertDontSeeHtml('wire:click="payOverdueRent"')
            ->call('payOverdueRent')->assertSee('There is no overdue rent available to pay.');
        $this->assertDatabaseCount('game_bridge_operations', 1);
        $house->update(['market_held' => false]);

        $bill->update(['next_attempt_at' => null]);
        Livewire::test(AccountHouses::class)
            ->assertSeeInOrder(['Manage house', 'Protection ends:', 'Pay the overdue rent by this date'])
            ->assertSeeHtml('aria-describedby="house-rent-protection-'.$house->id.'"')
            ->assertSeeHtml('role="tooltip"');

        RateLimiter::hit('house-rent:manual:'.$user->id.':'.$house->id, 60);
        $paymentButton = 'wire:click="payOverdueRent" disabled="disabled"';
        $panel = Livewire::test(HouseRentPanel::class, ['houseId' => $house->id]);
        $panel->assertSeeInOrder(['Protection ends:', 'Pay the overdue rent by this date'])
            ->assertSeeHtml('aria-describedby="house-detail-rent-protection-'.$house->id.'"')
            ->assertSee(AdvanceHouseRent::PAYMENT_COOLDOWN_MESSAGE)
            ->assertSeeHtml($paymentButton)
            ->assertSeeHtml('wire:poll.5s="$refresh"');
        $panel->call('payOverdueRent')->assertSeeHtml($paymentButton);
        $this->assertDatabaseCount('game_bridge_operations', 1);
        $this->travel(61)->seconds();
        $panel->call('$refresh')->assertDontSee(AdvanceHouseRent::PAYMENT_COOLDOWN_MESSAGE)
            ->assertSeeHtml('wire:click="payOverdueRent"')->assertDontSeeHtml($paymentButton);
        $this->travelBack();

        $currentDue = $house->next_rent_at;
        config()->set('game-houses.rent.interval', '7m');
        $house->update(['rent_override' => 900]);
        $bill->update(['next_attempt_at' => time() - 1]);
        $rent->run();
        $retry = GameBridgeOperation::query()->findOrFail($bill->refresh()->pending_command_id);
        $payload = json_decode($retry->payload, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('200', $payload['amount']);
        $this->assertSame('420', $payload['intervalSeconds']);
        $this->assertSame(120, $bill->interval_seconds);
        $this->assertSame($currentDue, $house->refresh()->next_rent_at);
        $this->assertSame('0', $payload['warn']);
        $fake->states[$retry->id] = 'rejected';
        $fake->resultCodes[$retry->id] = 'insufficient_funds';
        $reconcile->run($retry);
        $reconcile->run($retry->refresh());
        $this->assertSame(2, $bill->refresh()->failures);
        $mailer->run();
        $mailer->run();
        $this->assertSame(2, $bill->attempts()->whereNotNull('mail_dispatched_at')->count());

        $bill->update(['next_attempt_at' => time() - 1]);
        $rent->run();
        $retry = GameBridgeOperation::query()->findOrFail($bill->refresh()->pending_command_id);
        $this->assertSame('1:0', json_decode($retry->payload, true, flags: JSON_THROW_ON_ERROR)['warn']);
        $fake->states[$retry->id] = 'applied';
        $fake->resultCodes[$retry->id] = 'rent_paid';
        $due = time() + (int) $payload['intervalSeconds'];
        $fake->resultData[$retry->id] = ['amount' => '200', 'houseId' => '10', 'playerId' => '42',
            'paidUntil' => (string) $due];
        $reconcile->run($retry);
        $this->assertSame('paid', $bill->refresh()->state);
        $this->assertSame($due, $house->refresh()->next_rent_at);
    }

    public function test_only_current_owner_sees_premium_warning_on_house_page_with_rent_disabled(): void
    {
        $this->withoutVite();
        config()->set([
            'game-driver.driver' => 'guild-test', 'game-driver.profile' => 'test',
            'game-houses.enabled' => true, 'game-houses.mode' => 'read_write',
            'game-houses.rent.enabled' => false, 'game-houses.rent.premium_required' => true,
        ]);
        app(GameDriverRegistry::class)->register('guild-test', fn () => new FakeGuildDriver);
        GameCharacter::query()->create([...self::SCOPE, 'name' => 'House Owner', 'name_normalized' => 'house owner',
            'external_character_id' => '42', 'external_account_id' => '10', 'level' => 50, 'experience' => '10000',
            'vocation_key' => '4', 'sex_key' => 'male', 'visible' => true, 'privileged' => false]);
        $owner = User::factory()->create();
        $owner->gameAccountLinks()->create([...self::SCOPE, 'external_account_id' => '10', 'status' => 'active']);
        $house = $this->makeHouse([]);
        $deadline = time() + 600;
        $case = HousePossessionCase::query()->create(['house_id' => $house->id, 'ownership_key' => 'character:42:3',
            'reason' => 'premium', 'event_at' => time() - 60, 'protected_until' => $deadline, 'state' => 'protected']);
        $path = public_route('houses.show', ['houseId' => $house->id]);
        $warning = __('Premium has expired. Renew it before :date UTC to keep this house.', [
            'date' => gmdate('Y-m-d H:i', $deadline),
        ]);

        $this->get($path)->assertOk()->assertDontSee($warning);
        $this->actingAs(User::factory()->create())->get($path)->assertOk()->assertDontSee($warning);
        $this->actingAs($owner)->get($path)->assertOk()->assertSee($warning)->assertSeeHtml('id="house-rent"');
        $case->update(['state' => 'resolved']);
        $this->get($path)->assertOk()->assertDontSee($warning);
    }

    public function test_guild_premium_review_is_visible_and_preserves_rent_collection_until_renewal(): void
    {
        $this->withoutVite();
        config()->set([
            'game-driver.driver' => 'guild-test', 'game-driver.profile' => 'test',
            'game-houses.mode' => 'read_write', 'game-bridge.enabled' => true,
            'game-houses.enabled' => true, 'game-guilds.enabled' => true,
            'game-houses.rent.interval' => '2m', 'game-houses.rent.retry' => '1m', 'game-houses.rent.grace' => '5m',
            'game-houses.rent.maximum_attempts' => 3, 'game-houses.rent.maximum_warnings' => 1,
            'game-houses.rent.enabled' => false, 'game-houses.rent.mail_enabled' => true,
            'game-houses.rent.premium_required' => true, 'game-houses.rent.premium_grace' => '7m',
            'game-houses.rent.premium_reminder_interval' => '2m',
        ]);
        Notification::fake();
        $bridge = new FakeGameBridgeTransport;
        $bridge->additionalOperations = [AdvanceHouseRent::OPERATION, NotifyHousePremiumExpiry::OPERATION];
        $driver = new class($bridge) implements AccountLookup, GameBridgeProviderInterface, GameDriverInterface
        {
            public int $expiry;

            public function __construct(private readonly FakeGameBridgeTransport $bridge) {}

            public function bridgeTransport(): GameBridgeTransportInterface
            {
                return $this->bridge;
            }

            public function descriptor(): GameDriverDescriptor
            {
                return new GameDriverDescriptor(
                    'guild-test', 'Premium test driver', 'built-in', '1.0.0', GameDriverApiVersion::CURRENT, 'test',
                    [GameDriverCapability::AccountLookup],
                );
            }

            public function findGameAccountByExternalId(string $externalAccountId): GameAccountRecordData
            {
                return new GameAccountRecordData($externalAccountId, 'owner', 'owner@example.com', $this->expiry);
            }

            public function findGameAccountByNickname(string $nickname): ?GameAccountRecordData
            {
                return null;
            }
        };
        $driver->expiry = time() - 120;
        app(GameDriverRegistry::class)->register('guild-test', fn () => $driver);
        $guild = GameGuild::query()->create([...self::SCOPE, 'name' => 'Knights', 'name_normalized' => 'knights',
            'external_id' => '7', 'leader_id' => '42', 'data' => ['creationdata' => 1000],
            'last_sync_run_id' => 1, 'observed_at' => now()]);
        $privateHouse = $this->makeHouse(['local_type' => 'house']);
        $due = time() - 300;
        $guildHouse = $this->makeHouse(['external_id' => '11', 'local_type' => 'guild_house',
            'guild_external_id' => $guild->external_id, 'rent_ownership_key' => 'guild:7:', 'next_rent_at' => $due]);
        GameGuildRank::query()->create([...self::SCOPE, 'external_id' => '2', 'guild_id' => $guild->external_id,
            'data' => ['level' => 2], 'last_sync_run_id' => 1, 'observed_at' => now()]);

        $users = [];
        foreach (['42', '43', '44'] as $characterId) {
            $user = User::factory()->create();
            $users[] = $user;
            $user->gameAccountLinks()->create([
                ...self::SCOPE, 'external_account_id' => $characterId, 'status' => 'active',
            ]);
            GameCharacter::query()->create([...self::SCOPE, 'external_character_id' => $characterId,
                'external_account_id' => $characterId, 'name' => 'Knight '.$characterId,
                'name_normalized' => 'knight '.$characterId, 'level' => 50, 'experience' => '10000',
                'vocation_key' => '4', 'sex_key' => 'male', 'visible' => true, 'privileged' => false]);
        }
        GameGuildMembership::query()->create([...self::SCOPE, 'guild_id' => $guild->external_id,
            'external_id' => '43', 'character_id' => '43', 'data' => ['rank_id' => '2'],
            'last_sync_run_id' => 1, 'observed_at' => now()]);

        $possession = app(AdvanceHousePossession::class);
        $possession->run();
        $possession->run();
        $this->assertDatabaseCount('game_bridge_operations', 2);
        Notification::assertSentToTimes($users[0], HousePremiumExpiryNotification::class, 2);
        Notification::assertSentToTimes($users[1], HousePremiumExpiryNotification::class, 1);
        Notification::assertNotSentTo($users[2], HousePremiumExpiryNotification::class);
        $this->assertSame('informational', $guildHouse->possessionCases()->sole()->state);

        HousePossessionCase::query()->update(['next_premium_notice_at' => time() - 1]);
        $possession->run();
        $this->assertSame(4, GameBridgeOperation::query()->where('operation', NotifyHousePremiumExpiry::OPERATION)
            ->count());
        Notification::assertSentToTimes($users[0], HousePremiumExpiryNotification::class, 4);
        Notification::assertSentToTimes($users[1], HousePremiumExpiryNotification::class, 2);

        $case = $guildHouse->possessionCases()->sole();
        $case->update(['protected_until' => time() - 1]);
        $possession->run();
        $possession->run();
        $this->assertSame('review', $case->refresh()->state);
        $this->assertDatabaseCount('game_bridge_operations', 5);
        $bridge->unsupportedOperations = [NotifyHousePremiumExpiry::OPERATION];
        $notice = GameBridgeOperation::query()->where('operation', NotifyHousePremiumExpiry::OPERATION)->firstOrFail();
        $notice->update(['expires_at' => time() - 1]);
        app(ReconcileGameBridgeOperation::class)->run($notice);
        $this->assertSame('notice_expired_unconfirmed', $notice->refresh()->result_code);
        $this->assertNotNull($notice->finalized_at);
        Notification::assertSentToTimes($users[0], HousePremiumExpiryNotification::class, 5);
        Notification::assertSentToTimes($users[1], HousePremiumExpiryNotification::class, 3);
        HousePossessionCase::query()->where('state', 'protected')->update(['next_premium_notice_at' => time() - 1]);
        $possession->run();
        $this->assertDatabaseCount('game_bridge_operations', 5);
        Notification::assertSentToTimes($users[0], HousePremiumExpiryNotification::class, 6);

        $housePath = '/pl/houses/'.$guildHouse->id;
        $guildPath = '/pl/guilds/'.$guild->id;
        $warning = 'Administrator weryfikuje dom gildii, ponieważ lider nie odnowił premium w terminie.';
        $this->actingAs($users[0])->get('/pl/account')->assertOk()->assertSee($warning);
        $this->actingAs($users[1])->get($housePath)->assertOk()->assertSee($warning);
        $this->get($guildPath)->assertOk()->assertSee($warning);
        $this->actingAs($users[2])->get($housePath)->assertOk()->assertDontSee($warning);
        $this->get($guildPath)->assertOk()->assertDontSee($warning);

        config()->set('game-houses.rent.enabled', true);
        app(AdvanceHouseRent::class)->run();
        $bill = $guildHouse->activeRentBill()->sole();
        $this->assertSame($due, $bill->due_at);
        $this->assertNotNull($bill->pending_command_id);
        $this->assertFalse($guildHouse->refresh()->market_held);
        $this->assertSame('review', $case->refresh()->state);

        $this->seed(AdminRoleSeeder::class);
        $admin = AdminUser::factory()->create();
        $admin->roles()->attach(AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->valueOrFail('id'));
        $this->actingAs($admin, 'admin');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $adminHousePath = '/admin/game-houses/'.$guildHouse->id.'?relation=2';
        $this->get($adminHousePath)->assertOk()->assertSee('Review guild house premium')
            ->assertSee('Premium protection ends (UTC)')->assertSee(gmdate('Y-m-d H:i', $case->protected_until));
        config()->set('game-houses.rent.premium_required', false);
        $this->get($adminHousePath)->assertOk()->assertDontSee('Premium protection ends (UTC)');
        config()->set('game-houses.rent.premium_required', true);
        app(ResolveGuildHousePremiumReview::class)->resolve($guildHouse->id, $case->id, 'extend', 'Allow renewal');
        $this->assertSame('informational', $case->refresh()->state);
        $this->assertSame($due, $guildHouse->refresh()->next_rent_at);
        $this->assertSame($bill->pending_command_id, $bill->refresh()->pending_command_id);

        $driver->expiry = time() + 86400;
        $possession->run();
        $this->assertSame('resolved', $case->refresh()->state);
        $this->assertSame('resolved', $privateHouse->possessionCases()->sole()->state);
        $this->assertNotNull($bill->refresh()->pending_command_id);

        $driver->expiry = time() - 1000;
        $possession->run();
        $guildCase = $guildHouse->possessionCases()->where('event_at', $driver->expiry)->sole();
        $privateCase = $privateHouse->possessionCases()->where('event_at', $driver->expiry)->sole();
        foreach ([$guildCase, $privateCase] as $premiumCase) {
            $premiumCase->update(['protected_until' => time() - 1]);
        }

        config()->set('game-houses.rent.premium_required', false);
        $possession->run();
        $this->assertSame(HousePossessionCase::PREMIUM_DISABLED, $guildCase->refresh()->result_code);
        $this->assertSame(HousePossessionCase::PREMIUM_DISABLED, $privateCase->refresh()->result_code);
        $privateCase->update(['result_code' => null]); // Existing rows had no disable-specific reason.
        config()->set('game-houses.rent.premium_required', true);
        $possession->run();
        $this->assertSame('informational', $guildCase->refresh()->state);
        $this->assertSame('protected', $privateCase->refresh()->state);
        $this->assertGreaterThanOrEqual(time() + 410, $guildCase->protected_until);
        $this->assertGreaterThanOrEqual(time() + 410, $privateCase->protected_until);

        $guildCase->update(['protected_until' => time() - 1]);
        $possession->run();
        Livewire::test(ViewGameHouse::class, ['record' => $guildHouse->id])
            ->assertSee('Review guild house premium')
            ->callAction(
                'reviewGuildPremium',
                data: ['decision' => 'close', 'reason' => 'Reviewed by operations'],
                arguments: ['caseId' => $guildCase->id],
            )
            ->assertHasNoActionErrors()
            ->assertDontSee('Review guild house premium')
            ->assertDontSee('The guild leader has no active premium');
        $this->assertSame('admin_closed', $guildCase->refresh()->result_code);

        config()->set('game-houses.rent.premium_required', false);
        $possession->run();
        config()->set('game-houses.rent.premium_required', true);
        $possession->run();
        $this->assertSame('resolved', $guildCase->refresh()->state);
        $this->assertSame('admin_closed', $guildCase->result_code);
    }

    public function test_guild_members_see_rent_status_on_both_pages_without_payment_controls(): void
    {
        $this->withoutVite();
        config()->set([
            'game-driver.driver' => 'guild-test', 'game-driver.profile' => 'test',
            'game-guilds.enabled' => true, 'game-houses.enabled' => true,
            'game-houses.mode' => 'read_write', 'game-houses.rent.enabled' => true,
        ]);
        $driver = new FakeGuildDriver;
        app(GameDriverRegistry::class)->register('guild-test', fn () => $driver);
        $guild = GameGuild::query()->create([...self::SCOPE, 'name' => 'Knights', 'name_normalized' => 'knights',
            'external_id' => '7', 'leader_id' => '42', 'data' => ['creationdata' => 1000],
            'last_sync_run_id' => 1, 'observed_at' => now()]);
        $house = $this->makeHouse(['local_type' => 'guild_house', 'guild_external_id' => $guild->external_id]);
        $member = User::factory()->create();
        $member->gameAccountLinks()->create([...self::SCOPE, 'external_account_id' => '10', 'status' => 'active']);
        GameCharacter::query()->create([...self::SCOPE, 'name' => 'Guild Member', 'name_normalized' => 'guild member',
            'external_character_id' => '43', 'external_account_id' => '10', 'level' => 50, 'experience' => '10000',
            'vocation_key' => '4', 'sex_key' => 'male', 'privileged' => false]);
        $membership = GameGuildMembership::query()->create([...self::SCOPE, 'guild_id' => $guild->external_id,
            'external_id' => '43', 'character_id' => '43', 'data' => ['rank_id' => '1'],
            'last_sync_run_id' => 1, 'observed_at' => now()]);
        $housePath = '/pl/houses/'.$house->id;
        $guildPath = '/pl/guilds/'.$guild->id;
        $this->actingAs($member)->get($housePath)->assertOk()->assertSee('Brak zaległości w czynszu.');
        $this->get($guildPath)->assertOk()->assertSee('Brak zaległości w czynszu.');

        HouseRentBill::query()->create(['house_id' => $house->id, 'active_house_id' => $house->id,
            'state' => 'overdue', 'ownership_key' => 'guild:7:', 'amount' => 29260, 'due_at' => time() - 60,
            'protected_until' => time() + 240, 'interval_seconds' => 120, 'retry_seconds' => 60,
            'grace_seconds' => 300, 'maximum_attempts' => 2, 'maximum_warnings' => 2, 'failures' => 2]);
        $this->get($housePath)->assertOk()->assertSee('Zaległy czynsz: 29,260 szt. złota')
            ->assertDontSee('Brak zaległości w czynszu.')->assertDontSeeHtml('wire:click="payOverdueRent"');
        $this->get($guildPath)->assertOk()->assertSee('Zaległy czynsz: 29,260 szt. złota')
            ->assertDontSee('Brak zaległości w czynszu.')->assertDontSeeHtml('wire:click="payOverdueRent"');

        $membership->update(['source_missing_at' => now()]);
        $this->get($housePath)->assertOk()->assertDontSee('Zaległy czynsz:')->assertDontSee('Brak zaległości');
        $this->get($guildPath)->assertOk()->assertDontSee('Zaległy czynsz:')->assertDontSee('Brak zaległości');
    }

    public function test_guild_rent_review_emails_current_officers_once(): void
    {
        config()->set([
            'game-driver.driver' => 'guild-test', 'game-driver.profile' => 'test', 'game-bridge.enabled' => true,
            'game-houses.mode' => 'read_write', 'game-houses.rent.enabled' => true,
            'game-houses.rent.mail_enabled' => true, 'game-houses.rent.interval' => '2m',
            'game-houses.rent.retry' => '1m', 'game-houses.rent.grace' => '5m',
            'game-houses.rent.maximum_attempts' => 2, 'game-houses.rent.maximum_warnings' => 0,
        ]);
        Notification::fake();
        $driver = new FakeGuildDriver;
        $driver->bridge = new FakeGameBridgeTransport;
        $driver->bridge->additionalOperations = [AdvanceHouseRent::OPERATION];
        app(GameDriverRegistry::class)->register('guild-test', fn () => $driver);
        $guild = GameGuild::query()->create([...self::SCOPE, 'name' => 'Knights', 'name_normalized' => 'knights',
            'external_id' => '7', 'leader_id' => '42', 'data' => ['creationdata' => 1000],
            'last_sync_run_id' => 1, 'observed_at' => now()]);
        $house = $this->makeHouse(['local_type' => 'guild_house', 'guild_external_id' => $guild->external_id,
            'next_rent_at' => time() - 600, 'rent_ownership_key' => 'guild:7:']);
        foreach ([1, 2] as $level) {
            GameGuildRank::query()->create([...self::SCOPE, 'external_id' => (string) $level,
                'guild_id' => $guild->external_id, 'data' => ['level' => $level],
                'last_sync_run_id' => 1, 'observed_at' => now()]);
        }
        $users = [];
        foreach ([['42', null], ['43', '2'], ['44', '1']] as [$characterId, $rankId]) {
            $user = User::factory()->create();
            $users[] = $user;
            $user->gameAccountLinks()->create([
                ...self::SCOPE, 'external_account_id' => $characterId, 'status' => 'active',
            ]);
            GameCharacter::query()->create([...self::SCOPE, 'external_character_id' => $characterId,
                'external_account_id' => $characterId, 'name' => 'Knight '.$characterId,
                'name_normalized' => 'knight '.$characterId, 'level' => 50, 'experience' => '10000',
                'vocation_key' => '4', 'sex_key' => 'male', 'privileged' => false]);
            if ($rankId !== null) {
                GameGuildMembership::query()->create([...self::SCOPE, 'guild_id' => $guild->external_id,
                    'external_id' => $characterId, 'character_id' => $characterId, 'data' => ['rank_id' => $rankId],
                    'last_sync_run_id' => 1, 'observed_at' => now()]);
            }
        }
        $bill = HouseRentBill::query()->create(['house_id' => $house->id, 'active_house_id' => $house->id,
            'state' => 'overdue', 'ownership_key' => 'guild:7:', 'amount' => 29260, 'due_at' => time() - 600,
            'protected_until' => time() - 1, 'interval_seconds' => 120, 'retry_seconds' => 60,
            'grace_seconds' => 300, 'maximum_attempts' => 2, 'maximum_warnings' => 0, 'failures' => 2]);

        $rent = app(AdvanceHouseRent::class);
        $rent->run();
        $rent->run();

        $this->assertSame('review', $bill->refresh()->state);
        $this->assertDatabaseCount('game_bridge_operations', 0);
        $this->assertDatabaseCount('house_rent_mail', 2);
        Notification::assertNothingSent();

        $cache = Cache::getFacadeRoot();
        Cache::shouldReceive('lock')->twice()->andThrow(new RuntimeException('Redis unavailable.'));
        try {
            $this->artisan('game:houses:deliver-rent-mail')->assertSuccessful();
        } finally {
            Cache::swap($cache);
        }
        $this->assertSame(2, HouseRentMail::query()->whereNull('sent_at')->count());
        Notification::assertNothingSent();

        HouseRentMail::query()->update(['next_attempt_at' => time() - 1]);
        config()->set('game-houses.mode', 'read');
        $this->artisan('game:houses:deliver-rent-mail')->assertSuccessful();
        $this->artisan('game:houses:deliver-rent-mail')->assertSuccessful();
        $this->assertSame(2, HouseRentMail::query()->whereNotNull('sent_at')->count());
        Notification::assertCount(2);
        Notification::assertSentTo([$users[0], $users[1]], GuildHouseRentReviewNotification::class);
        Notification::assertNotSentTo($users[2], GuildHouseRentReviewNotification::class);
        $activity = GuildActivity::query()->sole();
        $this->assertSame($guild->id, $activity->guild_id);
        $this->assertSame('house_rent_review', $activity->payload['event']);
        $this->assertSame($house->name, $activity->payload['character']);
    }

    public function test_admin_repossession_is_reviewed_audited_and_closed_only_after_tfs_confirmation(): void
    {
        $this->withoutVite();
        config()->set([
            'game-driver.driver' => 'house-test', 'game-driver.profile' => 'test', 'game-bridge.enabled' => true,
            'game-houses.mode' => 'read_write', 'game-houses.rent.enabled' => true,
            'game-houses.rent.mail_enabled' => true,
        ]);
        Notification::fake();
        $scope = [...self::SCOPE, 'driver_key' => 'house-test'];
        $bridge = new FakeGameBridgeTransport;
        $driver = new FakeHouseDriver;
        $driver->bridge = $bridge;
        app(GameDriverRegistry::class)->register('house-test', fn () => $driver);

        $owner = User::factory()->create();
        $owner->gameAccountLinks()->create([...$scope, 'external_account_id' => '10', 'status' => 'active']);
        GameCharacter::query()->create([...$scope, 'name' => 'Guild Leader', 'name_normalized' => 'guild leader',
            'external_character_id' => '42', 'external_account_id' => '10', 'level' => 50, 'experience' => '10000',
            'vocation_key' => '4', 'sex_key' => 'male', 'privileged' => false]);
        GameGuild::query()->create([...$scope, 'name' => 'Knights', 'name_normalized' => 'knights',
            'external_id' => '7', 'leader_id' => '42', 'data' => [], 'last_sync_run_id' => 1, 'observed_at' => now()]);
        $house = $this->makeHouse([...$scope, 'local_type' => 'guild_house', 'guild_external_id' => '7',
            'rent_ownership_key' => 'guild:7:', 'next_rent_at' => time() - 600]);
        $bill = HouseRentBill::query()->create(['house_id' => $house->id, 'active_house_id' => $house->id,
            'state' => 'review', 'ownership_key' => 'guild:7:', 'amount' => 29260, 'due_at' => time() - 600,
            'protected_until' => time() - 1, 'interval_seconds' => 120, 'retry_seconds' => 60,
            'grace_seconds' => 300, 'maximum_attempts' => 2, 'maximum_warnings' => 1, 'failures' => 2]);
        $this->seed(AdminRoleSeeder::class);
        $admin = AdminUser::factory()->create();
        $this->actingAs($admin, 'admin');
        $review = app(ResolveGuildHouseRentReview::class);
        try {
            $review->resolve($house->id, 'repossess', 'Confirmed arrears', $bill->id);
            $this->fail('An unprivileged admin could repossess a guild house.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('game_bridge_operations', 0);
        }
        $admin->roles()->attach(AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->valueOrFail('id'));
        $this->actingAs($admin->fresh(), 'admin');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $arguments = ['billId' => $bill->id];
        $data = ['decision' => 'repossess', 'reason' => 'Confirmed arrears'];
        $view = Livewire::test(ViewGameHouse::class, ['record' => $house->id]);
        $view->callAction('reviewGuildRent', $data + ['confirm_repossession' => false], arguments: $arguments)
            ->assertHasActionErrors(['confirm_repossession' => 'accepted']);
        $this->assertDatabaseCount('game_bridge_operations', 0);
        $view->call('unmountAction');
        $view->callAction('reviewGuildRent', $data + ['confirm_repossession' => true], arguments: $arguments)
            ->assertNotified('The game server has not enabled guild house repossession.');
        $this->assertDatabaseCount('game_bridge_operations', 0);
        $view->call('unmountAction');

        $bridge->additionalOperations = [QueueHouseDisposition::GUILD_OPERATION];
        $view->callAction('reviewGuildRent', $data + ['confirm_repossession' => true], arguments: $arguments)
            ->assertHasNoActionErrors()
            ->assertSee('Guild house repossession is awaiting TFS confirmation.');
        $command = GameBridgeOperation::query()->sole();
        $this->assertSame(QueueHouseDisposition::GUILD_OPERATION, $command->operation);
        $this->assertSame(['houseId' => '10', 'reason' => 'guild_rent', 'playerId' => '42', 'accountId' => '10',
            'ownershipRevision' => '3', 'eventAt' => (string) $bill->due_at, 'guildId' => '7'],
            json_decode($command->payload, true, flags: JSON_THROW_ON_ERROR));
        $this->assertDatabaseHas('game_house_audits', ['house_id' => $house->id, 'admin_id' => $admin->id,
            'reason' => 'Confirmed arrears',
            'data->bridge_operation_id' => $command->id, 'data->rent_review_decision' => 'repossess']);
        $this->assertSame('42', $house->refresh()->owner_id);
        $this->assertSame('review', $bill->refresh()->state);
        Notification::assertNothingSent();

        try {
            $review->resolve($house->id, 'waive', 'Another admin', $bill->id);
            $this->fail('A pending repossession allowed a conflicting decision.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('game_house_audits', 1);
        }

        $reconcile = app(ReconcileGameBridgeOperation::class);
        $bridge->states[$command->id] = 'rejected';
        $bridge->resultCodes[$command->id] = 'ownership_changed';
        $reconcile->run($command);
        $this->assertSame('review', $bill->refresh()->state);
        $this->assertSame('42', $house->refresh()->owner_id);

        $retry = $review->resolve($house->id, 'repossess', 'Confirmed again after checking leadership', $bill->id);
        $this->assertNotNull($retry);
        $driver->snapshot = new HouseSnapshotData([[
            'external_id' => '10', 'name' => 'Test House', 'town_id' => '1', 'town_name' => 'Thais',
            'size' => 20, 'beds' => 1, 'rent' => 200, 'owner_kind' => 'character', 'owner_id' => null,
            'representative_id' => null, 'source_type' => null, 'ownership_revision' => '4',
            'native_bid' => 0, 'native_bid_end' => 0, 'paid_until' => 0, 'warnings' => 0,
        ]]);
        $bridge->states[$retry->id] = 'applied';
        $bridge->resultCodes[$retry->id] = 'repossessed';
        $bridge->resultData[$retry->id] = ['houseId' => '10', 'playerId' => '42', 'ownershipRevision' => '3'];
        $reconcile->run($retry);
        $reconcile->run($retry->refresh());

        $this->assertNull($house->refresh()->owner_id);
        $this->assertNull($house->next_rent_at);
        $this->assertSame('closed', $bill->refresh()->state);
        $this->assertDatabaseHas('house_possession_cases', ['house_id' => $house->id, 'state' => 'completed',
            'reason' => 'guild_rent', 'bridge_operation_id' => $retry->id]);
        $this->assertDatabaseCount('house_rent_mail', 1);
        $this->artisan('game:houses:deliver-rent-mail')->assertSuccessful();
        Notification::assertSentToTimes($owner, HouseRentRepossessionNotification::class, 1);
    }

    public function test_confirmed_rent_repossession_notifies_only_the_former_owner_once(): void
    {
        config()->set([
            'game-driver.driver' => 'house-test', 'game-driver.profile' => 'test',
            'game-houses.rent.mail_enabled' => true,
        ]);
        Notification::fake();
        $scope = [...self::SCOPE, 'driver_key' => 'house-test'];
        $driver = new FakeHouseDriver;
        $driver->snapshot = new HouseSnapshotData([[
            'external_id' => '10', 'name' => 'Test House', 'town_id' => '1', 'town_name' => 'Thais',
            'size' => 20, 'beds' => 1, 'rent' => 200, 'owner_kind' => 'character', 'owner_id' => null,
            'representative_id' => null, 'source_type' => null, 'ownership_revision' => '4',
            'native_bid' => 0, 'native_bid_end' => 0,
            'paid_until' => 0, 'warnings' => 0,
        ]]);
        app(GameDriverRegistry::class)->register('house-test', fn () => $driver);
        $house = $this->makeHouse($scope);
        $character = GameCharacter::query()->create([...$scope, 'name' => 'Former Owner',
            'name_normalized' => 'former owner', 'external_character_id' => '42', 'external_account_id' => '10',
            'level' => 50, 'experience' => '10000', 'vocation_key' => '4', 'sex_key' => 'male',
            'visible' => true, 'privileged' => false]);
        $owner = User::factory()->create();
        $owner->gameAccountLinks()->create([...$scope, 'external_account_id' => '10', 'status' => 'active']);
        $case = HousePossessionCase::query()->create(['house_id' => $house->id, 'ownership_key' => 'character:42:3',
            'reason' => 'rent', 'event_at' => time() - 120, 'protected_until' => time() - 60, 'state' => 'protected']);

        $command = app(QueueHouseDisposition::class)->queue($house, $case, $character, $owner->id);
        $this->assertNotNull($command);
        Notification::assertNothingSent();
        $command->update(['state' => 'applied', 'result_code' => 'repossessed',
            'result_payload' => ['houseId' => '10', 'playerId' => '42', 'ownershipRevision' => '3']]);
        $finalizer = app(FinalizeHouseDisposition::class);
        $mailCreated = 'eloquent.created: '.HouseRentMail::class;
        Event::listen($mailCreated, static function (): never {
            throw new RuntimeException('Fail after recording the mail intent.');
        });
        try {
            $finalizer->consume($command);
            $this->fail('The simulated transaction failure did not escape finalization.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Fail after recording the mail intent.', $exception->getMessage());
        } finally {
            Event::forget($mailCreated);
        }
        $this->assertDatabaseCount('house_rent_mail', 0);
        $this->assertNull($command->refresh()->finalized_at);
        $this->assertSame('pending', $case->refresh()->state);

        $finalizer->consume($command);
        $finalizer->consume($command->refresh());

        $this->assertNull($house->refresh()->owner_id);
        $this->assertSame('completed', $case->refresh()->state);
        $this->assertNotNull($command->refresh()->finalized_at);
        $outbox = HouseRentMail::query()->sole();
        Notification::assertNothingSent();

        $cache = Cache::getFacadeRoot();
        Cache::shouldReceive('lock')->once()->andThrow(new RuntimeException('Redis unavailable.'));
        try {
            $this->artisan('game:houses:deliver-rent-mail')->assertSuccessful();
        } finally {
            Cache::swap($cache);
        }
        $this->assertNull($outbox->refresh()->sent_at);
        $outbox->update(['next_attempt_at' => time() - 1]);
        $this->artisan('game:houses:deliver-rent-mail')->assertSuccessful();
        $this->artisan('game:houses:deliver-rent-mail')->assertSuccessful();
        $this->assertNotNull($outbox->refresh()->sent_at);
        Notification::assertCount(1);
        Notification::assertSentTo($owner, HouseRentRepossessionNotification::class,
            function (HouseRentRepossessionNotification $notification, array $channels) use ($owner): bool {
                return $channels === ['mail'] && $notification->afterCommit === true
                    && str_contains($notification->toMail($owner)->introLines[0], 'Test House (Former Owner)');
            });
    }

    public function test_confirmed_premium_repossession_emails_guild_officers_once(): void
    {
        config()->set([
            'game-driver.driver' => 'house-test', 'game-driver.profile' => 'test',
            'game-houses.rent.mail_enabled' => true,
        ]);
        Notification::fake();
        $scope = [...self::SCOPE, 'driver_key' => 'house-test'];
        $driver = new FakeHouseDriver;
        $driver->snapshot = new HouseSnapshotData([[
            'external_id' => '10', 'name' => 'Test House', 'town_id' => '1', 'town_name' => 'Thais',
            'size' => 20, 'beds' => 1, 'rent' => 200, 'owner_kind' => 'character', 'owner_id' => null,
            'representative_id' => null, 'source_type' => 'guild_house', 'ownership_revision' => '4',
            'native_bid' => 0, 'native_bid_end' => 0, 'paid_until' => 0, 'warnings' => 0,
        ]]);
        app(GameDriverRegistry::class)->register('house-test', fn () => $driver);
        $house = $this->makeHouse([...$scope, 'local_type' => 'guild_house', 'guild_external_id' => '7']);
        $guild = GameGuild::query()->create([...$scope, 'name' => 'Knights', 'name_normalized' => 'knights',
            'external_id' => '7', 'leader_id' => '42', 'data' => [], 'last_sync_run_id' => 1, 'observed_at' => now()]);
        GameGuildRank::query()->create([...$scope, 'external_id' => '2', 'guild_id' => $guild->external_id,
            'data' => ['level' => 2], 'last_sync_run_id' => 1, 'observed_at' => now()]);

        $users = [];
        $characters = [];
        foreach (['42', '43', '44'] as $characterId) {
            $user = User::factory()->create();
            $users[$characterId] = $user;
            $user->gameAccountLinks()->create([...$scope, 'external_account_id' => $characterId, 'status' => 'active']);
            $characters[$characterId] = GameCharacter::query()->create([
                ...$scope, 'external_character_id' => $characterId, 'external_account_id' => $characterId,
                'name' => 'Knight '.$characterId, 'name_normalized' => 'knight '.$characterId,
                'level' => 50, 'experience' => '10000', 'vocation_key' => '4', 'sex_key' => 'male',
                'visible' => true, 'privileged' => false,
            ]);
        }
        $membership = [...$scope, 'guild_id' => $guild->external_id, 'last_sync_run_id' => 1, 'observed_at' => now()];
        GameGuildMembership::query()->create([...$membership, 'external_id' => '43', 'character_id' => '43',
            'data' => ['rank_id' => '2']]);
        GameGuildMembership::query()->create([...$membership, 'external_id' => '44', 'character_id' => '44',
            'data' => ['rank_id' => '1']]);
        $case = $house->possessionCases()->create(['ownership_key' => 'guild:7:42:3', 'reason' => 'guild_premium',
            'event_at' => time() - 120, 'protected_until' => time() - 60, 'state' => 'review']);

        $command = app(QueueHouseDisposition::class)->queueGuildPremium(
            $house, $case, $characters['42'], $users['42']->id, $guild->external_id,
        );
        Notification::assertNothingSent();
        $command->update(['state' => 'applied', 'result_code' => 'repossessed',
            'result_payload' => ['houseId' => '10', 'playerId' => '42', 'ownershipRevision' => '3']]);
        $finalizer = app(FinalizeHouseDisposition::class);
        $finalizer->consume($command);
        $finalizer->consume($command->refresh());

        $this->assertNull($house->refresh()->owner_id);
        $this->assertSame('completed', $case->refresh()->state);
        $this->assertDatabaseCount('house_rent_mail', 2);
        $this->artisan('game:houses:deliver-rent-mail')->assertSuccessful();
        Notification::assertCount(2);
        Notification::assertNotSentTo($users['44'], HouseRentRepossessionNotification::class);
        foreach (['42', '43'] as $characterId) {
            $recipient = $users[$characterId];
            Notification::assertSentToTimes($recipient, HouseRentRepossessionNotification::class, 1);
            Notification::assertSentTo($recipient, HouseRentRepossessionNotification::class,
                function (HouseRentRepossessionNotification $notice, array $channels) use (
                    $recipient, $characterId,
                ): bool {
                    $mail = $notice->toMail($recipient);

                    return $channels === ['mail'] && $notice->afterCommit === true
                        && str_contains($mail->introLines[0], 'the guild leader did not renew premium')
                        && (count($mail->outroLines) === 1) === ((string) $characterId === '42');
                });
        }
    }

    /** @param array<string, mixed> $attributes */
    private function makeHouse(array $attributes): GameHouse
    {
        return GameHouse::query()->create([...self::SCOPE, 'external_id' => '10', 'name' => 'Test House',
            'town_id' => '1', 'size' => 20, 'beds' => 1, 'rent' => 200, 'owner_kind' => 'character',
            'owner_id' => '42', 'ownership_revision' => '3', 'native_bid' => 0, 'native_bid_end' => 0,
            'paid_until' => 0, 'warnings' => 0, 'last_sync_run_id' => 1, 'observed_at' => now(), ...$attributes]);
    }
}
