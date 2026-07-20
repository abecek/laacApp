<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Consent\AgreementKey;
use App\Domain\Consent\AgreementRequirement;
use App\Domain\Consent\AgreementStatus;
use App\Domain\Content\ContentBodyFormat;
use App\Models\Consent\Agreement;
use Illuminate\Database\Seeder;

class AgreementVersionDemoSeeder extends Seeder
{
    private const string SERVER_RULES_V2_PUBLISHED_AT = '2026-01-02 00:00:00';

    /**
     * Seed a newer required Server Rules version for local agreement flow testing.
     */
    public function run(): void
    {
        $serverRules = Agreement::query()->updateOrCreate(
            ['key' => AgreementKey::SERVER_RULES],
            [
                'requirement' => AgreementRequirement::Required,
                'status' => AgreementStatus::Active,
                'base_locale' => 'en',
                'sort_order' => 10,
            ],
        );

        $version = $serverRules->versions()->updateOrCreate(
            ['version' => '2.0'],
            [
                'status' => AgreementStatus::Active,
                'published_at' => self::SERVER_RULES_V2_PUBLISHED_AT,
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
     * Provide visibly changed local rules text so manual testing can distinguish v2 from v1.
     */
    private function translations(): array
    {
        return [
            'en' => ['title' => 'Server Rules v2', 'body' => '<p>Updated local Server Rules preview.</p>'],
            'pl' => ['title' => 'Regulamin serwera v2', 'body' => '<p>Zaktualizowany regulamin testowy.</p>'],
            'br' => ['title' => 'Regras do servidor v2', 'body' => '<p>Regras locais atualizadas.</p>'],
        ];
    }
}
