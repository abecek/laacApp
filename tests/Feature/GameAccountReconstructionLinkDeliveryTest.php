<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameAccount\Notifications\GameAccountReconstructionLinkNotification;
use App\Application\GameAccount\SendGameAccountReconstructionLinks;
use App\Domain\GameAccount\GameAccountReconstructionConflict;
use App\Domain\GameAccount\GameAccountReconstructionStatus;
use App\Models\GameAccount\GameAccountReconstruction;
use App\Models\GameAccount\GameAccountReconstructionToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class GameAccountReconstructionLinkDeliveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('game-account.enabled', true);
        config()->set('game-driver.server_key', 'primary');
    }

    public function test_only_deliverable_records_receive_a_link(): void
    {
        Notification::fake();
        $ready = $this->record('1', GameAccountReconstructionStatus::Ready);
        $expired = $this->record('2', GameAccountReconstructionStatus::Expired);
        $this->record('3', GameAccountReconstructionStatus::Conflict, GameAccountReconstructionConflict::DuplicateEmail);
        $this->record('4', GameAccountReconstructionStatus::NoContact, email: null);
        $this->record('5', GameAccountReconstructionStatus::Excluded);
        $this->record('6', GameAccountReconstructionStatus::Completed);
        $this->record('7', GameAccountReconstructionStatus::Revoked);
        $this->record('8', GameAccountReconstructionStatus::Imported);

        $result = $this->app->make(SendGameAccountReconstructionLinks::class)->send();

        $this->assertSame(2, $result->selected);
        $this->assertSame(2, $result->sent);
        $this->assertSame(0, $result->failed);
        Notification::assertCount(2);
        Notification::assertSentOnDemand(GameAccountReconstructionLinkNotification::class);

        foreach ([$ready, $expired] as $record) {
            $record->refresh();
            $this->assertSame(GameAccountReconstructionStatus::LinkSent, $record->status);
            $this->assertNotNull($record->link_sent_at);
            $this->assertSame(1, $record->link_send_count);
        }

        $this->assertSame(GameAccountReconstructionStatus::Imported, $this->find('8')->status);
    }

    public function test_batch_is_bounded_and_prefers_records_never_contacted(): void
    {
        Notification::fake();
        config()->set('game-account.reconstruction.send_batch_size', 2);
        $this->record('1', GameAccountReconstructionStatus::Expired, linkSentAt: now()->subDay());
        $this->record('2', GameAccountReconstructionStatus::Expired, linkSentAt: now()->subWeek());
        $this->record('3', GameAccountReconstructionStatus::Ready);

        $result = $this->app->make(SendGameAccountReconstructionLinks::class)->send();

        $this->assertSame(2, $result->selected);
        $this->assertSame(GameAccountReconstructionStatus::LinkSent, $this->find('3')->status);
        $this->assertSame(GameAccountReconstructionStatus::LinkSent, $this->find('2')->status);
        $this->assertSame(
            GameAccountReconstructionStatus::Expired,
            $this->find('1')->status,
            'The most recently contacted record must wait for the next batch.',
        );
    }

    public function test_send_attempts_are_capped(): void
    {
        Notification::fake();
        config()->set('game-account.reconstruction.max_send_attempts', 2);
        $this->record('1', GameAccountReconstructionStatus::Expired, sendCount: 2);
        $this->record('2', GameAccountReconstructionStatus::Expired, sendCount: 1);

        $result = $this->app->make(SendGameAccountReconstructionLinks::class)->send();

        $this->assertSame(1, $result->selected);
        $this->assertSame(GameAccountReconstructionStatus::Expired, $this->find('1')->status);
        $this->assertSame(2, $this->find('2')->link_send_count);
    }

    public function test_issuing_a_link_revokes_the_previous_one(): void
    {
        Notification::fake();
        $record = $this->record('1', GameAccountReconstructionStatus::Expired);
        $stale = GameAccountReconstructionToken::query()->create([
            'reconstruction_id' => $record->getKey(),
            'token_hash' => hash('sha256', 'stale-token'),
            'expires_at' => now()->addHours(2),
        ]);

        $this->app->make(SendGameAccountReconstructionLinks::class)->send();

        $this->assertNotNull($stale->refresh()->revoked_at);
        $this->assertSame(
            1,
            GameAccountReconstructionToken::query()
                ->where('reconstruction_id', $record->getKey())
                ->whereNull('revoked_at')
                ->whereNull('used_at')
                ->count(),
        );
    }

    public function test_lapsed_links_return_to_the_queue(): void
    {
        Notification::fake();
        $record = $this->record('1', GameAccountReconstructionStatus::LinkSent, linkSentAt: now()->subDays(5));
        GameAccountReconstructionToken::query()->create([
            'reconstruction_id' => $record->getKey(),
            'token_hash' => hash('sha256', 'lapsed-token'),
            'expires_at' => now()->subDay(),
        ]);

        $result = $this->app->make(SendGameAccountReconstructionLinks::class)->send();

        $this->assertSame(1, $result->expiredSwept);
        $this->assertSame(1, $result->selected);
        $this->assertSame(GameAccountReconstructionStatus::LinkSent, $record->refresh()->status);
        $this->assertSame(1, $record->link_send_count);
    }

    public function test_a_record_with_a_usable_link_is_not_mailed_again(): void
    {
        Notification::fake();
        $record = $this->record('1', GameAccountReconstructionStatus::LinkSent, linkSentAt: now()->subHour());
        GameAccountReconstructionToken::query()->create([
            'reconstruction_id' => $record->getKey(),
            'token_hash' => hash('sha256', 'live-token'),
            'expires_at' => now()->addDay(),
        ]);

        $result = $this->app->make(SendGameAccountReconstructionLinks::class)->send();

        $this->assertSame(0, $result->expiredSwept);
        $this->assertSame(0, $result->selected);
        Notification::assertNothingSent();
    }

    public function test_dry_run_neither_issues_nor_mails_anything(): void
    {
        Notification::fake();
        $this->record('1', GameAccountReconstructionStatus::Ready);

        $result = $this->app->make(SendGameAccountReconstructionLinks::class)->send(dryRun: true);

        $this->assertTrue($result->dryRun);
        $this->assertSame(1, $result->selected);
        $this->assertSame(0, $result->sent);
        Notification::assertNothingSent();
        $this->assertSame(GameAccountReconstructionStatus::Ready, $this->find('1')->status);
        $this->assertSame(0, GameAccountReconstructionToken::query()->count());
    }

    private function find(string $externalAccountId): GameAccountReconstruction
    {
        return GameAccountReconstruction::query()
            ->where('external_account_id', $externalAccountId)
            ->sole();
    }

    private function record(
        string $externalAccountId,
        GameAccountReconstructionStatus $status,
        ?GameAccountReconstructionConflict $conflict = null,
        ?string $email = 'player@example.com',
        ?\DateTimeInterface $linkSentAt = null,
        int $sendCount = 0,
    ): GameAccountReconstruction {
        return GameAccountReconstruction::query()->create([
            'server_key' => 'primary',
            'driver_key' => 'tfs',
            'driver_profile' => 'nekiro-1.5-8.6',
            'external_account_id' => $externalAccountId,
            'account_name' => 'Account'.$externalAccountId,
            'account_name_normalized' => 'account'.$externalAccountId,
            'email' => $email,
            'email_normalized' => $email === null ? null : $externalAccountId.$email,
            'privileged' => false,
            'status' => $status,
            'conflict_reason' => $conflict,
            'imported_at' => now(),
            'last_imported_at' => now(),
            'link_sent_at' => $linkSentAt,
            'link_send_count' => $sendCount,
        ]);
    }
}
