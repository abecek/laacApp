<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Auth\Validation\AdminUserCreationValidator;
use App\Application\Auth\Validation\PublicUserRegistrationValidator;
use App\Domain\Auth\AdminUserStatus;
use App\Models\AdminUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AuthValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_user_registration_validator_accepts_required_registration_fields(): void
    {
        $validatedInput = $this->publicUserValidator()->validate([
            'nickname' => 'Knight_2026',
            'email' => 'knight@example.com',
            'password' => 'CorrectHorseBatteryStaple123!',
            'password_confirmation' => 'CorrectHorseBatteryStaple123!',
            'country_code' => 'PL',
            'gender' => 'male',
            'phone_country_code' => '+48',
            'phone_number' => '123 456 789',
            'viewed_agreement_versions' => [1],
            'accepted_agreement_versions' => [1],
        ]);

        $this->assertSame('Knight_2026', $validatedInput['nickname']);
        $this->assertSame('knight@example.com', $validatedInput['email']);
        $this->assertSame('CorrectHorseBatteryStaple123!', $validatedInput['password']);
        $this->assertSame([1], $validatedInput['viewed_agreement_versions']);
        $this->assertSame([1], $validatedInput['accepted_agreement_versions']);
        $this->assertArrayNotHasKey('password_confirmation', $validatedInput);
    }

    public function test_public_user_registration_normalizes_nickname_before_unique_validation(): void
    {
        User::factory()->create(['nickname' => 'TakenKnight']);

        try {
            $this->publicUserValidator()->validate([
                'nickname' => '  takenKnight  ',
                'email' => 'normalized-nickname@example.com',
                'password' => 'CorrectHorseBatteryStaple123!',
                'password_confirmation' => 'CorrectHorseBatteryStaple123!',
                'country_code' => 'PL',
                'gender' => 'male',
                'viewed_agreement_versions' => [1],
                'accepted_agreement_versions' => [1],
            ]);

            $this->fail('The canonical duplicate nickname should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('nickname', $exception->errors());
        }

        $validatedInput = $this->publicUserValidator()->validate([
            'nickname' => '  freshKnight  ',
            'email' => 'fresh-nickname@example.com',
            'password' => 'CorrectHorseBatteryStaple123!',
            'password_confirmation' => 'CorrectHorseBatteryStaple123!',
            'country_code' => 'PL',
            'gender' => 'male',
            'viewed_agreement_versions' => [1],
            'accepted_agreement_versions' => [1],
        ]);

        $this->assertSame('FreshKnight', $validatedInput['nickname']);
    }

    public function test_public_user_registration_validator_rejects_duplicate_identity_and_invalid_profile(): void
    {
        User::factory()->create([
            'nickname' => 'TakenKnight',
            'email' => 'taken@example.com',
        ]);

        $this->expectException(ValidationException::class);

        $this->publicUserValidator()->validate([
            'nickname' => 'TakenKnight',
            'email' => 'taken@example.com',
            'password' => 'short',
            'password_confirmation' => 'different',
            'country_code' => 'pol',
            'gender' => 'unknown',
            'viewed_agreement_versions' => [1],
            'accepted_agreement_versions' => [1],
        ]);
    }

    public function test_public_user_registration_validator_rejects_unknown_country_code(): void
    {
        $this->expectException(ValidationException::class);

        $this->publicUserValidator()->validate([
            'nickname' => 'UnknownCountryKnight',
            'email' => 'unknown-country@example.com',
            'password' => 'CorrectHorseBatteryStaple123!',
            'password_confirmation' => 'CorrectHorseBatteryStaple123!',
            'country_code' => 'ZZ',
            'gender' => 'male',
            'viewed_agreement_versions' => [1],
            'accepted_agreement_versions' => [1],
        ]);
    }

    public function test_phone_validation_uses_global_rules_when_no_prefix_override_exists(): void
    {
        config()->set([
            'accounts.phone.global_rules.minimum_national_digits' => 6,
            'accounts.phone.global_rules.maximum_national_digits' => 12,
            'accounts.phone.global_rules.maximum_total_digits' => 15,
            'accounts.phone.global_rules.use_numbering_plan_metadata' => false,
            'accounts.phone.prefix_rules' => [],
        ]);

        try {
            $this->publicUserValidator()->validate($this->registrationInput([
                'phone_country_code' => '+48',
                'phone_number' => '12345',
            ]));
            $this->fail('The global minimum should reject a short national number.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('phone_number', $exception->errors());
        }

        $validatedInput = $this->publicUserValidator()->validate($this->registrationInput([
            'phone_country_code' => '+48',
            'phone_number' => '123456',
        ]));

        $this->assertSame('123456', $validatedInput['phone_number']);
    }

    public function test_phone_validation_can_override_global_rules_by_prefix(): void
    {
        config()->set([
            'accounts.phone.global_rules.minimum_national_digits' => 8,
            'accounts.phone.global_rules.maximum_national_digits' => 14,
            'accounts.phone.global_rules.use_numbering_plan_metadata' => false,
            'accounts.phone.prefix_rules.+48' => [
                'minimum_national_digits' => 5,
                'maximum_national_digits' => 5,
            ],
        ]);

        $validatedInput = $this->publicUserValidator()->validate($this->registrationInput([
            'phone_country_code' => '+48',
            'phone_number' => '12345',
        ]));

        $this->assertSame('+48', $validatedInput['phone_country_code']);
        $this->assertSame('12345', $validatedInput['phone_number']);
    }

    public function test_phone_validation_rejects_unknown_prefix_and_impossible_number_length(): void
    {
        foreach ([
            ['phone_country_code' => '+999999', 'phone_number' => '123456789'],
            ['phone_country_code' => '+48', 'phone_number' => '123'],
        ] as $phoneInput) {
            try {
                $this->publicUserValidator()->validate($this->registrationInput($phoneInput));
                $this->fail('Unknown prefixes and impossible phone lengths should be rejected.');
            } catch (ValidationException $exception) {
                $this->assertTrue(
                    isset($exception->errors()['phone_country_code'])
                    || isset($exception->errors()['phone_number']),
                );
            }
        }
    }

    public function test_admin_user_creation_validator_accepts_safe_creation_statuses(): void
    {
        $validatedInput = $this->adminUserValidator()->validate([
            'nickname' => 'Admin_One',
            'email' => 'admin@example.com',
            'password' => 'CorrectHorseBatteryStaple123!',
            'password_confirmation' => 'CorrectHorseBatteryStaple123!',
            'status' => AdminUserStatus::PendingActivation->value,
        ]);

        $this->assertSame('Admin_One', $validatedInput['nickname']);
        $this->assertSame(AdminUserStatus::PendingActivation->value, $validatedInput['status']);
        $this->assertArrayNotHasKey('password_confirmation', $validatedInput);
    }

    public function test_admin_user_creation_validator_rejects_duplicate_identity_and_deleted_status(): void
    {
        AdminUser::factory()->create([
            'nickname' => 'TakenAdmin',
            'email' => 'admin@example.com',
        ]);

        $this->expectException(ValidationException::class);

        $this->adminUserValidator()->validate([
            'nickname' => 'TakenAdmin',
            'email' => 'admin@example.com',
            'password' => 'CorrectHorseBatteryStaple123!',
            'password_confirmation' => 'CorrectHorseBatteryStaple123!',
            'status' => AdminUserStatus::Deleted->value,
        ]);
    }

    /**
     * Resolve the public validator through Laravel's container so dependencies match production use.
     */
    private function publicUserValidator(): PublicUserRegistrationValidator
    {
        return $this->app->make(PublicUserRegistrationValidator::class);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function registrationInput(array $overrides = []): array
    {
        return array_replace([
            'nickname' => 'PhoneValidationKnight',
            'email' => 'phone-validation@example.com',
            'password' => 'CorrectHorseBatteryStaple123!',
            'password_confirmation' => 'CorrectHorseBatteryStaple123!',
            'country_code' => 'PL',
            'gender' => 'male',
            'viewed_agreement_versions' => [1],
            'accepted_agreement_versions' => [1],
        ], $overrides);
    }

    /**
     * Resolve the admin validator through Laravel's container so dependencies match production use.
     */
    private function adminUserValidator(): AdminUserCreationValidator
    {
        return $this->app->make(AdminUserCreationValidator::class);
    }
}
