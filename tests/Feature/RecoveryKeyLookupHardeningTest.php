<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Account\RecoveryKeyLookupDigester;
use App\Application\Account\RequestEmailChangeWithRecoveryKey;
use App\Domain\Auth\PublicUserStatus;
use App\Models\User;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\TestCase;

class RecoveryKeyLookupHardeningTest extends TestCase
{
    use RefreshDatabase;

    private const string CURRENT_KEY = 'base64:VFRUVFRUVFRUVFRUVFRUVFRUVFRUVFRUVFRUVFRUVFQ=';

    private const string PREVIOUS_KEY = 'base64:UFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFA=';

    private const string RECOVERY_KEY = 'RK1-AAAA-BBBB-CCCC-DDDD-EEEE-FFFF';

    public function test_well_formed_invalid_key_runs_two_bounded_queries_and_no_bcrypt_checks(): void
    {
        User::factory()->count(100)->create();
        $queries = [];
        DB::connection('app')->listen(static function ($query) use (&$queries): void {
            $queries[] = strtolower($query->sql);
        });

        $hasher = Mockery::mock(Hasher::class);
        $hasher->shouldNotReceive('check');
        $this->app->instance(Hasher::class, $hasher);

        try {
            app(RequestEmailChangeWithRecoveryKey::class)->request(
                'RK1-ZZZZ-ZZZZ-ZZZZ-ZZZZ-ZZZZ-ZZZZ',
                'new@example.com',
                '127.0.0.1',
                'Cost Test Browser',
            );
            $this->fail('An unknown recovery key should have been rejected.');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }

        $lookupQueries = array_values(array_filter(
            $queries,
            static fn (string $query): bool => str_contains($query, 'from "users"')
                || str_contains($query, 'from "user_recovery_key_change_requests"'),
        ));

        $this->assertCount(2, $lookupQueries);
        $this->assertStringContainsString('limit 2', $lookupQueries[0]);
        $this->assertStringContainsString('limit 2', $lookupQueries[1]);
    }

    public function test_valid_candidate_performs_exactly_one_bcrypt_check(): void
    {
        Notification::fake();
        $lookup = app(RecoveryKeyLookupDigester::class)->current(self::RECOVERY_KEY);
        $storedHash = Hash::make(self::RECOVERY_KEY);
        User::factory()->create([
            'status' => PublicUserStatus::Active,
            'email' => 'one-check-old@example.com',
            'recovery_key_hash' => $storedHash,
            'recovery_key_lookup_key_id' => $lookup->keyId,
            'recovery_key_lookup_digest' => $lookup->digest,
            'recovery_key_generated_at' => now()->subDay(),
        ]);

        $hasher = Mockery::mock(Hasher::class);
        /** @var Mockery\Expectation $expectation */
        $expectation = $hasher->shouldReceive('check');
        $expectation
            ->once()
            ->with(self::RECOVERY_KEY, $storedHash)
            ->andReturnTrue();
        $this->app->instance(Hasher::class, $hasher);

        app(RequestEmailChangeWithRecoveryKey::class)->request(
            self::RECOVERY_KEY,
            'one-check-new@example.com',
            '127.0.0.1',
            'One Check Browser',
        );

        $this->assertDatabaseHas('user_email_change_requests', [
            'new_email' => 'one-check-new@example.com',
        ]);
    }

    public function test_previous_pepper_is_upgraded_after_use_without_changing_recovery_key_hash(): void
    {
        Notification::fake();
        config()->set('accounts.recovery_key.lookup.current_key_id', 'previous');
        config()->set(
            'accounts.recovery_key.lookup.keys',
            'current:'.self::CURRENT_KEY.',previous:'.self::PREVIOUS_KEY,
        );
        $previousLookup = app(RecoveryKeyLookupDigester::class)->current(self::RECOVERY_KEY);
        $storedHash = Hash::make(self::RECOVERY_KEY);
        $user = User::factory()->create([
            'status' => PublicUserStatus::Active,
            'email' => 'rotation-old@example.com',
            'recovery_key_hash' => $storedHash,
            'recovery_key_lookup_key_id' => $previousLookup->keyId,
            'recovery_key_lookup_digest' => $previousLookup->digest,
            'recovery_key_generated_at' => now()->subDay(),
        ]);

        config()->set('accounts.recovery_key.lookup.current_key_id', 'current');
        $currentLookup = app(RecoveryKeyLookupDigester::class)->current(self::RECOVERY_KEY);

        app(RequestEmailChangeWithRecoveryKey::class)->request(
            strtolower(self::RECOVERY_KEY),
            'rotation-new@example.com',
            '127.0.0.1',
            'Rotation Browser',
        );

        $user->refresh();

        $this->assertSame($storedHash, $user->getRawOriginal('recovery_key_hash'));
        $this->assertSame('current', $user->getRawOriginal('recovery_key_lookup_key_id'));
        $this->assertSame($currentLookup->digest, $user->getRawOriginal('recovery_key_lookup_digest'));
        $this->assertNotSame($previousLookup->digest, $user->getRawOriginal('recovery_key_lookup_digest'));
    }
}
