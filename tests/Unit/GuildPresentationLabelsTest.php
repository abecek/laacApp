<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Application\GameGuild\ViewModels\GuildRecruitmentLabels;
use App\Application\GameGuild\ViewModels\GuildSettingsLabels;
use App\Application\GameGuild\ViewModels\GuildWarLabels;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GuildPresentationLabelsTest extends TestCase
{
    /** @return iterable<string, array{string, string, string}> */
    public static function labels(): iterable
    {
        $sections = [
            'war state' => ['proposed' => 'Awaiting acceptance', 'scheduled' => 'Awaiting start',
                'start_pending' => 'Awaiting game start confirmation',
                'end_pending' => 'Awaiting game end confirmation',
                'active' => 'In progress', 'ended' => 'Finished', 'withdrawn' => 'Withdrawn',
                'invalidated' => 'Invalidated', 'rejected' => 'Rejected', 'cancelled' => 'Cancelled',
                'expired' => 'Expired'],
            'war mode' => ['consensual' => 'Mutual consent', 'unilateral' => 'Unilateral'],
            'recruitment mode' => ['open' => 'Open', 'invitation_only' => 'Invitation only', 'closed' => 'Closed'],
            'invitation role' => ['leader' => 'Leader', 'vice_leader' => 'Leader and Vice-Leaders',
                'member' => 'All members'],
            'request state' => ['pending' => 'Pending', 'officer_review' => 'Officer review',
                'processing' => 'Joining in progress', 'accepted' => 'Accepted', 'rejected' => 'Rejected',
                'cancelled' => 'Cancelled', 'expired' => 'Expired', 'superseded' => 'No longer applicable'],
            'request kind' => ['application' => 'Application', 'invitation' => 'Invitation'],
        ];
        foreach ($sections as $section => $values) {
            foreach ($values as $code => $english) {
                yield $section.':'.$code => [$section, $code, $english];
            }
        }
    }

    #[DataProvider('labels')]
    public function test_feature_mappers_return_english_labels_with_non_english_translations(
        string $section, string $code, string $english,
    ): void {
        $this->assertSame($english, $this->label($section, $code));
        foreach (['pl', 'br'] as $locale) {
            $catalog = json_decode((string) file_get_contents(lang_path($locale.'.json')), true,
                flags: JSON_THROW_ON_ERROR);
            $this->assertArrayHasKey($english, $catalog);
            app()->setLocale($locale);
            $this->assertSame($catalog[$english], __($this->label($section, $code)));
        }
    }

    public function test_protocol_codes_are_not_json_translation_keys(): void
    {
        $codes = [...array_column(iterator_to_array(self::labels()), 1), 'unknown'];
        foreach (['en', 'pl', 'br'] as $locale) {
            $catalog = json_decode((string) file_get_contents(lang_path($locale.'.json')), true,
                flags: JSON_THROW_ON_ERROR);
            foreach ($codes as $code) {
                $this->assertArrayNotHasKey($code, $catalog);
            }
        }
    }

    public function test_unknown_values_and_overlapping_codes_are_context_specific(): void
    {
        $sections = ['war state', 'war mode', 'recruitment mode', 'invitation role', 'request state', 'request kind'];
        foreach ($sections as $section) {
            $this->assertNotSame('future_code', $this->label($section, 'future_code'));
        }
        $this->assertSame('Status unavailable', (new GuildWarLabels)->state('processing'));
        $this->assertSame('Joining in progress', (new GuildRecruitmentLabels)->state('processing'));
        $this->assertSame('All members', (new GuildSettingsLabels)->invitationRole('member'));
    }

    /**
     * Dispatch to the feature-specific API, not a shared cross-domain status dictionary.
     *
     * @throws InvalidArgumentException If a test fixture names an unsupported label section.
     */
    private function label(string $section, string $code): string
    {
        return match ($section) {
            'war state' => (new GuildWarLabels)->state($code),
            'war mode' => (new GuildWarLabels)->mode($code),
            'recruitment mode' => (new GuildSettingsLabels)->recruitmentMode($code),
            'invitation role' => (new GuildSettingsLabels)->invitationRole($code),
            'request state' => (new GuildRecruitmentLabels)->state($code),
            'request kind' => (new GuildRecruitmentLabels)->kind($code),
            default => throw new InvalidArgumentException('Unknown test label section.'),
        };
    }
}
