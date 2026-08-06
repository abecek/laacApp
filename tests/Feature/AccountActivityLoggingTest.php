<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Account\AccountActivityLogger;
use App\Application\Account\RegisterPublicUser;
use App\Application\Auth\ConfirmPublicUserPasswordChange;
use App\Application\Auth\CreatePasswordChangeToken;
use App\Application\Auth\CreatePasswordResetToken;
use App\Application\Auth\RequestPublicUserPasswordReset;
use App\Application\Auth\ResetPublicUserPassword;
use App\Domain\Auth\PublicUserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\TestCase;

class AccountActivityLoggingTest extends TestCase
{
    use RefreshDatabase;

    private string $accountLogPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->accountLogPath = storage_path('logs/testing-accounts.log');
        config()->set('logging.channels.accounts.path', $this->accountLogPath);
        Log::forgetChannel('accounts');

        if (file_exists($this->accountLogPath)) {
            unlink($this->accountLogPath);
        }
    }

    protected function tearDown(): void
    {
        Log::forgetChannel('accounts');

        if (file_exists($this->accountLogPath)) {
            unlink($this->accountLogPath);
        }

        parent::tearDown();
    }

    public function test_registration_and_email_verification_write_account_activity_log_entries(): void
    {
        Notification::fake();

        $user = $this->app->make(RegisterPublicUser::class)->register([
            'nickname' => 'LoggedKnight',
            'email' => 'logged-knight@example.com',
            'password' => 'CorrectHorseBatteryStaple123!',
            'password_confirmation' => 'CorrectHorseBatteryStaple123!',
            'country_code' => 'PL',
            'gender' => 'male',
        ]);

        $logContents = $this->accountLogContents();

        $this->assertStringContainsString('public_user.registered', $logContents);
        $this->assertStringContainsString('public_user.email_verification_sent', $logContents);
        $this->assertStringContainsString('ACCOUNTS_LOGGER[pid:', $logContents);
        $this->assertStringContainsString('correlationId:', $logContents);
        $this->assertStringContainsString('userId: '.$user->getKey(), $logContents);
        $this->assertStringContainsString((string) $user->getKey(), $logContents);
    }

    public function test_password_change_and_reset_write_account_activity_log_entries_without_raw_tokens(): void
    {
        Notification::fake();

        $user = $this->activeUser();
        $passwordChangeToken = $this->app->make(CreatePasswordChangeToken::class)->create(
            $user,
            Hash::make('ChangedPassword123!'),
        );

        $this->app->make(ConfirmPublicUserPasswordChange::class)
            ->confirm($user, $passwordChangeToken->rawToken, 'ChangedPassword123!', request());
        $this->app->make(RequestPublicUserPasswordReset::class)->request('logging-reset@example.com');

        $passwordResetToken = $this->app->make(CreatePasswordResetToken::class)->create($user->refresh());

        $this->app->make(ResetPublicUserPassword::class)->reset(
            $user,
            $passwordResetToken->rawToken,
            'ResetPassword123!',
        );

        $logContents = $this->accountLogContents();

        $this->assertStringContainsString('public_user.password_changed', $logContents);
        $this->assertStringContainsString('public_user.password_reset_requested', $logContents);
        $this->assertStringContainsString('public_user.password_reset_completed', $logContents);
        $this->assertStringNotContainsString($passwordChangeToken->rawToken, $logContents);
        $this->assertStringNotContainsString($passwordResetToken->rawToken, $logContents);
    }

    public function test_unexpected_password_flow_errors_write_account_activity_log_entries(): void
    {
        $user = $this->activeUser();
        $logger = $this->app->make(AccountActivityLogger::class);

        $logger->passwordChangeConfirmationFailed($user, new RuntimeException('Synthetic change failure'));
        $logger->passwordResetPageFailed($user, new RuntimeException('Synthetic reset failure'));

        $logContents = $this->accountLogContents();

        $this->assertStringContainsString('public_user.password_change_confirmation_failed', $logContents);
        $this->assertStringContainsString('public_user.password_reset_page_failed', $logContents);
        $this->assertStringContainsString(RuntimeException::class, $logContents);
        $this->assertStringContainsString('userId: '.$user->getKey(), $logContents);
    }

    /**
     * Read the isolated account log file created for this test case.
     */
    private function accountLogContents(): string
    {
        $this->assertFileExists($this->accountLogPath);

        return (string) file_get_contents($this->accountLogPath);
    }

    /**
     * Create a verified active user with a known password for account activity tests.
     */
    private function activeUser(): User
    {
        return User::factory()->create([
            'email' => 'logging-reset@example.com',
            'email_verified_at' => now(),
            'password' => Hash::make('CurrentPassword123!'),
            'status' => PublicUserStatus::Active,
        ]);
    }
}
