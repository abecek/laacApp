<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'app';

    public function up(): void
    {
        Schema::connection('app')->table('house_auctions', function (Blueprint $table): void {
            $table->string('listing_account_id', 20)->nullable();
            $table->index(['listing_account_id', 'created_at'], 'house_sale_account_listings');
            $table->index(['seller_guild_id', 'created_at'], 'house_sale_guild_listings');
        });
        DB::connection('app')->table('house_auctions')->where('market', 'resale')
            ->update(['listing_account_id' => DB::raw('seller_account_id')]);
    }

    public function down(): void
    {
        Schema::connection('app')->table('house_auctions', function (Blueprint $table): void {
            $table->dropIndex('house_sale_account_listings');
            $table->dropIndex('house_sale_guild_listings');
            $table->dropColumn('listing_account_id');
        });
    }
};
