<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Consent\AgreementKey;
use App\Domain\Consent\AgreementRequirement;
use App\Domain\Consent\AgreementStatus;
use App\Models\Consent\Agreement;
use Illuminate\Database\Seeder;

class AgreementSeeder extends Seeder
{
    private const string SERVER_RULES_V1_PUBLISHED_AT = '2026-01-01 00:00:00';

    /**
     * Seed the initial versioned public agreements required by registration and account access.
     */
    public function run(): void
    {
        $serverRules = Agreement::query()->updateOrCreate(
            ['key' => AgreementKey::SERVER_RULES],
            [
                'title' => 'Server Rules',
                'requirement' => AgreementRequirement::Required,
                'status' => AgreementStatus::Active,
                'sort_order' => 10,
            ],
        );

        $serverRules->versions()->updateOrCreate(
            ['version' => '1.0'],
            [
                'title' => 'Server Rules',
                'body' => $this->serverRulesBody(),
                'status' => AgreementStatus::Active,
                'published_at' => self::SERVER_RULES_V1_PUBLISHED_AT,
            ],
        );
    }

    /**
     * Provide local placeholder rules until the public rules page becomes editable from the admin panel.
     */
    private function serverRulesBody(): string
    {
        return <<<'RULES'
Respect other players and staff members.
Do not use automation, bots, macros, or external tools that give unfair advantage.
Do not exploit bugs or intentionally destabilize the game world.
Do not impersonate staff members or mislead other players about official decisions.
Keep account credentials private and report suspicious account activity to support.

This placeholder text is versioned so registration and post-login agreement flows can be tested locally.
RULES;
    }
}
