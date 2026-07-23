<?php

declare(strict_types=1);

use App\Application\Auth\PublicPhoneNumberNormalizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'app';

    /**
     * Add a searchable canonical phone representation and backfill valid existing numbers.
     */
    public function up(): void
    {
        Schema::connection('app')->table('users', function (Blueprint $table): void {
            $table->string('phone_e164', 16)->nullable()->after('phone_number')->index();
        });

        $normalizer = app(PublicPhoneNumberNormalizer::class);

        DB::connection('app')
            ->table('users')
            ->select(['id', 'phone_country_code', 'phone_number'])
            ->whereNotNull('phone_country_code')
            ->whereNotNull('phone_number')
            ->orderBy('id')
            ->chunkById(200, function ($users) use ($normalizer): void {
                foreach ($users as $user) {
                    $phone = $normalizer->normalize(
                        is_string($user->phone_country_code) ? $user->phone_country_code : null,
                        is_string($user->phone_number) ? $user->phone_number : null,
                    );

                    if ($phone === null) {
                        continue;
                    }

                    DB::connection('app')
                        ->table('users')
                        ->where('id', $user->id)
                        ->update(['phone_e164' => $phone->e164]);
                }
            });
    }

    /**
     * Remove only the derived representation while preserving the original phone fields.
     */
    public function down(): void
    {
        Schema::connection('app')->table('users', function (Blueprint $table): void {
            $table->dropIndex(['phone_e164']);
            $table->dropColumn('phone_e164');
        });
    }
};
