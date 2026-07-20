<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Consent\AgreementKey;
use App\Domain\Consent\AgreementRequirement;
use App\Domain\Consent\AgreementStatus;
use App\Domain\Content\ContentBodyFormat;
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
                'requirement' => AgreementRequirement::Required,
                'status' => AgreementStatus::Active,
                'base_locale' => 'en',
                'sort_order' => 10,
            ],
        );

        $version = $serverRules->versions()->updateOrCreate(
            ['version' => '1.0'],
            [
                'status' => AgreementStatus::Active,
                'published_at' => self::SERVER_RULES_V1_PUBLISHED_AT,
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
     * Provide local placeholder rules until the public rules page becomes editable from the admin panel.
     */
    private function translations(): array
    {
        return [
            'en' => [
                'title' => 'Server Rules',
                'body' => '<h2>Fair play</h2><p>Respect other players and staff members.</p>'
                    .'<ul><li>Do not use automation or tools that give an unfair advantage.</li>'
                    .'<li>Do not exploit bugs or intentionally destabilize the game world.</li>'
                    .'<li>Keep account credentials private and report suspicious activity.</li></ul>',
            ],
            'pl' => [
                'title' => 'Regulamin serwera',
                'body' => '<h2>Uczciwa gra</h2><p>Szanuj innych graczy i członków zespołu.</p>'
                    .'<ul><li>Nie używaj automatyzacji ani narzędzi dających nieuczciwą przewagę.</li>'
                    .'<li>Nie wykorzystuj błędów i nie destabilizuj świata gry.</li>'
                    .'<li>Chroń dane konta i zgłaszaj podejrzaną aktywność.</li></ul>',
            ],
            'br' => [
                'title' => 'Regras do servidor',
                'body' => '<h2>Jogo justo</h2><p>Respeite outros jogadores e a equipe.</p>'
                    .'<ul><li>Não use automação ou ferramentas que ofereçam vantagem injusta.</li>'
                    .'<li>Não explore falhas nem desestabilize o mundo do jogo.</li>'
                    .'<li>Proteja os dados da conta e denuncie atividades suspeitas.</li></ul>',
            ],
        ];
    }
}
