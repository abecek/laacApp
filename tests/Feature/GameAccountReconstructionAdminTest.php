<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameAccount\Exceptions\GameAccountOperationException;
use App\Application\GameAccount\Notifications\GameAccountReconstructionLinkNotification;
use App\Application\GameAccount\ResendGameAccountReconstructionLink;
use App\Application\GameAccount\RevokeGameAccountReconstruction;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminRoleKey;
use App\Domain\Auth\AdminUserActivityType;
use App\Domain\GameAccount\GameAccountFailureCategory;
use App\Domain\GameAccount\GameAccountReconstructionConflict;
use App\Domain\GameAccount\GameAccountReconstructionStatus;
use App\Filament\Resources\GameAccountReconstructions\GameAccountReconstructionResource;
use App\Filament\Resources\GameAccountReconstructions\Pages\ViewGameAccountReconstruction;
use App\Models\AdminUser;
use App\Models\Auth\AdminPermission;
use App\Models\Auth\AdminRole;
use App\Models\Auth\AdminUserActivityEvent;
use App\Models\GameAccount\GameAccountReconstruction;
use App\Models\GameAccount\GameAccountReconstructionToken;
use Database\Seeders\AdminRoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GameAccountReconstructionAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AdminRoleSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        config()->set('game-driver.server_key', 'primary');
    }

    public function test_the_grid_requires_its_own_view_permission(): void
    {
        $this->actingAs($this->adminWithPermissions([]), 'admin');
        $this->assertFalse(GameAccountReconstructionResource::canAccess());
        $this->assertFalse(GameAccountReconstructionResource::canManage());

        $this->actingAs(
            $this->adminWithPermissions([AdminPermissionKey::GameAccountsReconstructionView]),
            'admin',
        );
        $this->assertTrue(GameAccountReconstructionResource::canAccess());
        $this->assertFalse(
            GameAccountReconstructionResource::canManage(),
            'Reading the grid must not authorize resend or revoke.',
        );

        $this->actingAs(
            $this->adminWithPermissions([
                AdminPermissionKey::GameAccountsReconstructionView,
                AdminPermissionKey::GameAccountsReconstructionManage,
            ]),
            'admin',
        );
        $this->assertTrue(GameAccountReconstructionResource::canManage());
    }

    public function test_the_resource_never_creates_edits_or_deletes_records(): void
    {
        $this->actingAs($this->superAdmin(), 'admin');
        $record = $this->record(GameAccountReconstructionStatus::Ready);

        $this->assertFalse(GameAccountReconstructionResource::canCreate());
        $this->assertFalse(GameAccountReconstructionResource::canEdit($record));
        $this->assertFalse(GameAccountReconstructionResource::canDelete($record));
    }

    public function test_the_view_page_renders_record_details_and_management_actions(): void
    {
        $this->actingAs($this->superAdmin(), 'admin');
        $record = $this->record(GameAccountReconstructionStatus::LinkSent);

        Livewire::test(ViewGameAccountReconstruction::class, ['record' => $record->getKey()])
            ->assertSee('Legacyplayer')
            ->assertSee('legacy@example.com')
            ->assertSee('nekiro-1.5-8.6')
            ->assertSee('42')
            ->assertActionVisible('resendLink')
            ->assertActionVisible('revoke')
            ->callAction('revoke');

        $this->assertSame(GameAccountReconstructionStatus::Revoked, $record->refresh()->status);
    }

    public function test_the_view_page_hides_management_actions_from_read_only_operators(): void
    {
        $this->actingAs(
            $this->adminWithPermissions([AdminPermissionKey::GameAccountsReconstructionView]),
            'admin',
        );
        $record = $this->record(GameAccountReconstructionStatus::LinkSent);

        Livewire::test(ViewGameAccountReconstruction::class, ['record' => $record->getKey()])
            ->assertSee('Legacyplayer')
            ->assertActionHidden('resendLink')
            ->assertActionHidden('revoke');
    }

    public function test_resending_rotates_the_link_and_records_sanitized_activity(): void
    {
        Notification::fake();
        $actor = $this->superAdmin();
        $record = $this->record(GameAccountReconstructionStatus::Expired);
        $stale = GameAccountReconstructionToken::query()->create([
            'reconstruction_id' => $record->getKey(),
            'token_hash' => hash('sha256', 'stale'),
            'expires_at' => now()->addHours(3),
        ]);

        $this->app->make(ResendGameAccountReconstructionLink::class)->resend($actor, $record);

        $this->assertNotNull($stale->refresh()->revoked_at);
        $record->refresh();
        $this->assertSame(GameAccountReconstructionStatus::LinkSent, $record->status);
        $this->assertSame(1, $record->link_send_count);
        Notification::assertSentOnDemand(GameAccountReconstructionLinkNotification::class);

        $this->assertActivityContext(
            AdminUserActivityType::GameAccountReconstructionLinkResent,
            ['game_account_reconstruction_id', 'external_account_id', 'link_send_count'],
        );
    }

    public function test_revoking_is_terminal_and_kills_every_usable_link(): void
    {
        $actor = $this->superAdmin();
        $record = $this->record(GameAccountReconstructionStatus::LinkSent);
        $token = GameAccountReconstructionToken::query()->create([
            'reconstruction_id' => $record->getKey(),
            'token_hash' => hash('sha256', 'live'),
            'expires_at' => now()->addDay(),
        ]);

        $this->app->make(RevokeGameAccountReconstruction::class)->revoke($actor, $record);

        $record->refresh();
        $this->assertSame(GameAccountReconstructionStatus::Revoked, $record->status);
        $this->assertNotNull($record->revoked_at);
        $this->assertSame($actor->getKey(), $record->revoked_by_admin_user_id);
        $this->assertNotNull($token->refresh()->revoked_at);

        $this->assertActivityContext(
            AdminUserActivityType::GameAccountReconstructionRevoked,
            ['game_account_reconstruction_id', 'external_account_id', 'reconstruction_status'],
        );
    }

    public function test_a_record_without_a_contact_address_cannot_be_resent(): void
    {
        $actor = $this->superAdmin();
        $record = $this->record(GameAccountReconstructionStatus::NoContact, email: null);

        $this->expectExceptionMessage('no usable contact address');

        $this->app->make(ResendGameAccountReconstructionLink::class)->resend($actor, $record);
    }

    #[DataProvider('nonResendableStatusProvider')]
    public function test_an_unclassified_or_ineligible_record_cannot_be_resent(
        GameAccountReconstructionStatus $status,
    ): void {
        Notification::fake();
        $actor = $this->superAdmin();
        $record = $this->record($status);

        try {
            $this->app->make(ResendGameAccountReconstructionLink::class)->resend($actor, $record);
            $this->fail("Expected a reconstruction in status [{$status->value}] to reject resend.");
        } catch (GameAccountOperationException) {
            // The exact category is an implementation detail; the security boundary is rejection.
        }

        $this->assertSame($status, $record->refresh()->status);
        $this->assertSame(0, $record->link_send_count);
        $this->assertFalse($record->tokens()->exists());
        Notification::assertNothingSent();
    }

    /** @return array<string, array{GameAccountReconstructionStatus}> */
    public static function nonResendableStatusProvider(): array
    {
        return [
            'excluded privileged account' => [GameAccountReconstructionStatus::Excluded],
            'conflicting account' => [GameAccountReconstructionStatus::Conflict],
            'account without confirmed contact eligibility' => [GameAccountReconstructionStatus::NoContact],
            'unclassified imported account' => [GameAccountReconstructionStatus::Imported],
        ];
    }

    public function test_an_in_flight_completion_cannot_be_revoked(): void
    {
        $actor = $this->superAdmin();
        $record = $this->record(GameAccountReconstructionStatus::Completing);

        try {
            $this->app->make(RevokeGameAccountReconstruction::class)->revoke($actor, $record);
            $this->fail('Expected an in-flight completion to reject revocation.');
        } catch (GameAccountOperationException $exception) {
            $this->assertSame(GameAccountFailureCategory::OperationInProgress, $exception->failureCategory);
        }

        $this->assertSame(GameAccountReconstructionStatus::Completing, $record->refresh()->status);
    }

    /** @param list<string> $expectedKeys */
    private function assertActivityContext(AdminUserActivityType $type, array $expectedKeys): void
    {
        $event = AdminUserActivityEvent::query()
            ->where('activity_type', $type->value)
            ->sole();
        /** @var array<string, mixed> $context */
        $context = $event->context ?? [];

        foreach ($expectedKeys as $key) {
            $this->assertArrayHasKey(
                $key,
                $context,
                "The sanitizer dropped [{$key}]; its allowlist and forbidden substrings must both permit it.",
            );
        }

        $this->assertSame('game_account_reconstruction', $event->target_type);
    }

    private function record(
        GameAccountReconstructionStatus $status,
        ?string $email = 'legacy@example.com',
    ): GameAccountReconstruction {
        return GameAccountReconstruction::query()->create([
            'server_key' => 'primary',
            'driver_key' => 'tfs',
            'driver_profile' => 'nekiro-1.5-8.6',
            'external_account_id' => '42',
            'account_name' => 'Legacyplayer',
            'account_name_normalized' => 'legacyplayer',
            'email' => $email,
            'email_normalized' => $email,
            'privileged' => false,
            'status' => $status,
            'conflict_reason' => $status === GameAccountReconstructionStatus::Conflict
                ? GameAccountReconstructionConflict::DuplicateEmail
                : null,
            'imported_at' => now(),
            'last_imported_at' => now(),
        ]);
    }

    private function superAdmin(): AdminUser
    {
        $admin = AdminUser::factory()->create();
        $admin->roles()->attach(
            AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->valueOrFail('id'),
        );

        return $admin;
    }

    /** @param list<AdminPermissionKey> $permissions */
    private function adminWithPermissions(array $permissions): AdminUser
    {
        $role = AdminRole::query()->create([
            'key' => 'reconstruction-test-'.str()->random(8),
            'name' => 'Reconstruction test role',
            'description' => null,
        ]);
        $role->permissions()->attach(
            AdminPermission::query()
                ->whereIn('key', array_map(
                    static fn (AdminPermissionKey $permission): string => $permission->value,
                    $permissions,
                ))
                ->pluck('id')
                ->all(),
        );
        $admin = AdminUser::factory()->create();
        $admin->roles()->attach($role);

        return $admin;
    }
}
