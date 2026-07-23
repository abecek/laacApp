<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Security\VerifyHumanChallenge;
use App\Domain\Security\HumanChallengePurpose;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class HumanChallengeTest extends TestCase
{
    public function test_disabled_provider_renders_no_challenge_section_and_skips_verification(): void
    {
        config()->set('human-challenge.provider', 'disabled');
        Http::fake();

        $view = $this->blade(
            '<x-human-challenge :purpose="\App\Domain\Security\HumanChallengePurpose::Registration" />',
        );

        $view->assertDontSee('CAPTCHA Placeholder');
        $view->assertDontSee('humanChallengeWidget');

        app(VerifyHumanChallenge::class)->verify(null, HumanChallengePurpose::Registration);
        Http::assertNothingSent();
    }

    public function test_captcha_provider_keeps_an_explicit_non_functional_placeholder(): void
    {
        config()->set('human-challenge.provider', 'captcha');

        $this->blade(
            '<x-human-challenge :purpose="\App\Domain\Security\HumanChallengePurpose::Registration" />',
        )
            ->assertSee('CAPTCHA Placeholder')
            ->assertSee('active security check');
    }

    public function test_turnstile_provider_renders_widget_configuration_without_the_secret(): void
    {
        $this->configureTurnstile();

        $this->blade(
            '<x-human-challenge :purpose="\App\Domain\Security\HumanChallengePurpose::Registration" />',
        )
            ->assertSee('humanChallengeWidget')
            ->assertSee('public-site-key')
            ->assertSee('registration')
            ->assertDontSee('private-secret-key');
    }

    public function test_turnstile_widget_uses_the_active_application_locale_instead_of_browser_detection(): void
    {
        $this->configureTurnstile();

        foreach ([
            'en' => 'en',
            'pl' => 'pl',
            'br' => 'pt-br',
        ] as $applicationLocale => $turnstileLanguage) {
            app()->setLocale($applicationLocale);

            $this->blade(
                '<x-human-challenge :purpose="\App\Domain\Security\HumanChallengePurpose::Registration" />',
            )->assertSee("language: '{$turnstileLanguage}'", false);
        }
    }

    public function test_turnstile_widget_uses_safe_fallback_for_an_unmapped_application_locale(): void
    {
        $this->configureTurnstile();
        app()->setLocale('de');

        $this->blade(
            '<x-human-challenge :purpose="\App\Domain\Security\HumanChallengePurpose::Registration" />',
        )->assertSee("language: 'en'", false);
    }

    public function test_protected_purpose_allowlist_controls_both_widget_and_backend_enforcement(): void
    {
        $this->configureTurnstile();
        config()->set('human-challenge.protected_purposes', ['registration']);
        Http::fake();

        $this->blade(
            '<x-human-challenge :purpose="\App\Domain\Security\HumanChallengePurpose::SupportTicketCreateAccount" />',
        )
            ->assertDontSee('humanChallengeWidget')
            ->assertDontSee('CAPTCHA Placeholder');

        app(VerifyHumanChallenge::class)->verify(null, HumanChallengePurpose::SupportTicketCreateAccount);
        Http::assertNothingSent();

        $this->blade(
            '<x-human-challenge :purpose="\App\Domain\Security\HumanChallengePurpose::Registration" />',
        )->assertSee('humanChallengeWidget');

        $this->expectException(ValidationException::class);
        app(VerifyHumanChallenge::class)->verify(null, HumanChallengePurpose::Registration);
    }

    public function test_turnstile_token_is_verified_with_expected_action_and_hostname(): void
    {
        $this->configureTurnstile();
        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
                'success' => true,
                'action' => 'registration',
                'hostname' => 'laac.test',
            ]),
        ]);

        app(VerifyHumanChallenge::class)->verify('one-time-token', HumanChallengePurpose::Registration);

        Http::assertSent(function (Request $request): bool {
            return $request->isForm()
                && $request['secret'] === 'private-secret-key'
                && $request['response'] === 'one-time-token'
                && is_string($request['idempotency_key']);
        });
    }

    public function test_turnstile_siteverify_endpoint_can_be_overridden_by_configuration(): void
    {
        $this->configureTurnstile();
        config()->set(
            'human-challenge.turnstile.siteverify_url',
            'https://turnstile-proxy.example/siteverify',
        );
        Http::fake([
            'https://turnstile-proxy.example/siteverify' => Http::response([
                'success' => true,
                'action' => 'registration',
                'hostname' => 'laac.test',
            ]),
        ]);

        app(VerifyHumanChallenge::class)->verify('one-time-token', HumanChallengePurpose::Registration);

        Http::assertSent(
            static fn (Request $request): bool => $request->url() === 'https://turnstile-proxy.example/siteverify',
        );
    }

    public function test_turnstile_testing_mode_accepts_only_a_cloudflare_test_key_response(): void
    {
        $this->configureTurnstile();
        config()->set('human-challenge.turnstile.testing_enabled', true);
        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
                'success' => true,
                'hostname' => 'example.com',
                'metadata' => ['result_with_testing_key' => true],
            ]),
        ]);

        app(VerifyHumanChallenge::class)->verify('XXXX.DUMMY.TOKEN.XXXX', HumanChallengePurpose::Registration);

        Http::assertSentCount(1);
    }

    public function test_turnstile_testing_mode_rejects_unmarked_responses(): void
    {
        $this->configureTurnstile();
        config()->set('human-challenge.turnstile.testing_enabled', true);
        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
                'success' => true,
                'action' => 'registration',
                'hostname' => 'laac.test',
            ]),
        ]);

        $this->expectException(ValidationException::class);
        app(VerifyHumanChallenge::class)->verify('unmarked-token', HumanChallengePurpose::Registration);
    }

    public function test_turnstile_testing_mode_fails_closed_outside_local_or_testing_environment(): void
    {
        $this->configureTurnstile();
        config()->set('app.env', 'production');
        config()->set('human-challenge.turnstile.testing_enabled', true);
        Http::fake();

        try {
            app(VerifyHumanChallenge::class)->verify('test-token', HumanChallengePurpose::Registration);
            $this->fail('Turnstile testing mode must not run in production.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('humanChallengeToken', $exception->errors());
        }

        Http::assertNothingSent();
    }

    public function test_turnstile_rejects_missing_tokens_and_mismatched_response_metadata(): void
    {
        $this->configureTurnstile();

        try {
            app(VerifyHumanChallenge::class)->verify('', HumanChallengePurpose::Registration);
            $this->fail('A missing Turnstile token should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('humanChallengeToken', $exception->errors());
        }

        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
                'success' => true,
                'action' => 'password-reset-request',
                'hostname' => 'foreign.example',
            ]),
        ]);

        $this->expectException(ValidationException::class);
        app(VerifyHumanChallenge::class)->verify('wrong-context-token', HumanChallengePurpose::Registration);
    }

    public function test_turnstile_http_failure_returns_a_safe_validation_error(): void
    {
        $this->configureTurnstile();
        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([], 503),
        ]);

        try {
            app(VerifyHumanChallenge::class)->verify('one-time-token', HumanChallengePurpose::Registration);
            $this->fail('An unavailable provider should fail closed.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                ['Human verification is temporarily unavailable. Please try again later.'],
                $exception->errors()['humanChallengeToken'],
            );
        }
    }

    private function configureTurnstile(): void
    {
        config()->set([
            'human-challenge.provider' => 'turnstile',
            'human-challenge.turnstile.site_key' => 'public-site-key',
            'human-challenge.turnstile.secret_key' => 'private-secret-key',
            'human-challenge.turnstile.allowed_hostnames' => ['laac.test'],
        ]);
    }
}
