<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Consent\AgreementKey;
use App\Domain\Consent\AgreementRequirement;
use App\Domain\Consent\AgreementStatus;
use App\Domain\Content\ContentBodyFormat;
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
                'requirement' => AgreementRequirement::Optional,
                'status' => AgreementStatus::Active,
                'base_locale' => 'en',
                'sort_order' => 50,
            ],
        );

        $version = $communityUpdates->versions()->updateOrCreate(
            ['version' => '1.0'],
            [
                'status' => AgreementStatus::Active,
                'published_at' => self::COMMUNITY_UPDATES_V1_PUBLISHED_AT,
            ],
        );

        foreach ($this->translations() as $locale => $translation) {
            $version->translations()->updateOrCreate(
                ['locale' => $locale],
                [...$translation, 'body_format' => ContentBodyFormat::Html],
            );
        }
    }

    /**
     * Provide local placeholder text that is visibly optional in registration and agreement flows.
     */
    private function translations(): array
    {
        return [
            'en' => [
                'title' => 'Community Updates',
                'body' => '<p>I agree to receive optional community updates.</p>',
            ],
            'pl' => [
                'title' => 'Aktualności społeczności',
                'body' => '<p>Zgadzam się otrzymywać opcjonalne aktualności społeczności.</p>',
            ],
            'br' => [
                'title' => 'Atualizações da comunidade',
                'body' => '<p>Concordo em receber atualizações opcionais da comunidade.</p>',
            ],
        ];
    }
}
