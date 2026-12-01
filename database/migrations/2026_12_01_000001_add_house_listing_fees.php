<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'app';

    public function up(): void
    {
        Schema::connection('app')->table('house_auctions', function (Blueprint $table): void {
            $table->json('listing_fee')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection('app')->table('house_auctions', function (Blueprint $table): void {
            $table->dropColumn('listing_fee');
        });
    }
};
