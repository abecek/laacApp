<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Consent\AgreementKey;
use App\Domain\Consent\AgreementRequirement;
use App\Domain\Consent\AgreementStatus;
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
                'title' => 'Server Rules',
                'requirement' => AgreementRequirement::Required,
                'status' => AgreementStatus::Active,
                'sort_order' => 10,
            ],
        );

        $serverRules->versions()->updateOrCreate(
            ['version' => '2.0'],
            [
                'title' => 'Server Rules',
                'body' => $this->serverRulesBody(),
                'status' => AgreementStatus::Active,
                'published_at' => self::SERVER_RULES_V2_PUBLISHED_AT,
            ],
        );
    }

    /**
     * Provide visibly changed local rules text so manual testing can distinguish v2 from v1.
     */
    private function serverRulesBody(): string
    {
        return <<<'RULES'
Respect other players and staff members.
Do not use automation, bots, macros, or external tools that give unfair advantage.
Do not exploit bugs or intentionally destabilize the game world.
Do not impersonate staff members or mislead other players about official decisions.
Keep account credentials private and report suspicious account activity to support.

Version 2.0 adds a local test note: players must review updated rules before accessing account pages.
This text is intentionally different from version 1.0 so the agreement update flow is easy to verify.
RULES;
    }
}
