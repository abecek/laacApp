<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameAccount\CreateGameAccountReconstructionToken;
use App\Domain\GameAccount\GameAccountReconstructionStatus;
use App\Models\GameAccount\GameAccountReconstruction;
use App\Models\GameAccount\GameAccountReconstructionToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GameAccountReconstructionTokenTest extends TestCase
{
    use RefreshDatabase;

    public function test_issued_link_stores_only_a_digest_and_expires_on_the_configured_window(): void
    {
        config()->set('game-account.reconstruction.token_ttl_hours', 72);
        $record = $this->record();

        $created = $this->app->make(CreateGameAccountReconstructionToken::class)->create($record);

        $this->assertSame(64, mb_strlen($created->rawToken));
        $this->assertSame(hash('sha256', $created->rawToken), $created->token->token_hash);
        $this->assertStringNotContainsString(
            $created->rawToken,
            (string) json_encode($created->token->toArray()),
            'A serialized token row must never expose the raw value.',
        );
        $this->assertSame(72, (int) round(now()->diffInHours($created->token->expires_at, absolute: true)));
        $this->assertNull($created->token->used_at);
        $this->assertNull($created->token->revoked_at);
    }

    public function test_reissuing_a_link_revokes_the_previous_one(): void
    {
        $record = $this->record();
        $issuer = $this->app->make(CreateGameAccountReconstructionToken::class);

        $first = $issuer->create($record);
        $second = $issuer->create($record);

        $this->assertNotSame($first->rawToken, $second->rawToken);
        $this->assertNotNull($first->token->refresh()->revoked_at);
        $this->assertNull($second->token->refresh()->revoked_at);
        $this->assertSame(
            1,
            GameAccountReconstructionToken::query()
                ->where('reconstruction_id', $record->getKey())
                ->whereNull('revoked_at')
                ->whereNull('used_at')
                ->count(),
            'Exactly one link may be usable per record.',
        );
    }

    public function test_revoking_active_links_leaves_used_and_expired_rows_untouched(): void
    {
        $record = $this->record();
        $issuer = $this->app->make(CreateGameAccountReconstructionToken::class);
        $used = $issuer->create($record)->token;
        $used->forceFill(['used_at' => now()])->save();
        $active = $issuer->create($record)->token;

        $revoked = $issuer->revokeActiveTokens($record);

        $this->assertSame(1, $revoked);
        $this->assertNull($used->refresh()->revoked_at, 'A consumed link must keep its audit trail.');
        $this->assertNotNull($active->refresh()->revoked_at);
    }

    private function record(): GameAccountReconstruction
    {
        return GameAccountReconstruction::query()->create([
            'server_key' => 'primary',
            'driver_key' => 'tfs',
            'driver_profile' => 'nekiro-1.5-8.6',
            'external_account_id' => '42',
            'account_name' => 'Legacyplayer',
            'account_name_normalized' => 'legacyplayer',
            'email' => 'legacy@example.com',
            'email_normalized' => 'legacy@example.com',
            'privileged' => false,
            'status' => GameAccountReconstructionStatus::Ready,
            'imported_at' => now(),
            'last_imported_at' => now(),
        ]);
    }
}
