<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Consent\AgreementKey;
use App\Domain\Consent\AgreementRequirement;
use App\Domain\Consent\AgreementStatus;
use App\Models\Consent\Agreement;
use Illuminate\Database\Seeder;

class OptionalAgreementDemoSeeder extends Seeder
{
    private const string COMMUNITY_UPDATES_V1_PUBLISHED_AT = '2026-01-01 00:00:00';

    /**
     * Seed an optional agreement so local flows can test non-blocking consent acceptance.
     */
    public function run(): void
    {
        $communityUpdates = Agreement::query()->updateOrCreate(
            ['key' => AgreementKey::COMMUNITY_UPDATES],
            [
                'title' => 'Community Updates',
                'requirement' => AgreementRequirement::Optional,
                'status' => AgreementStatus::Active,
                'sort_order' => 50,
            ],
        );

        $communityUpdates->versions()->updateOrCreate(
            ['version' => '1.0'],
            [
                'title' => 'Community Updates',
                'body' => $this->communityUpdatesBody(),
                'status' => AgreementStatus::Active,
                'published_at' => self::COMMUNITY_UPDATES_V1_PUBLISHED_AT,
            ],
        );
    }

    /**
     * Provide local placeholder text that is visibly optional in registration and agreement flows.
     */
    private function communityUpdatesBody(): string
    {
        return <<<'AGREEMENT'
I agree to receive optional community updates about events, server announcements, and account maker changes.
This agreement is optional and should never block registration, login, or account access.

This placeholder text exists only for local testing of optional agreement UI and persistence.
AGREEMENT;
    }
}
