<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'app';

    /** Preserve existing managed links while allowing read-only migration links. */
    public function up(): void
    {
        Schema::table('user_game_account_links', function (Blueprint $table): void {
            $table->boolean('credentials_managed')->default(true);
        });
    }

    public function down(): void
    {
        if (DB::connection('app')->table('user_game_account_links')->where('credentials_managed', false)->exists()) {
            throw new RuntimeException('Remove read-only links before reverting credential management support.');
        }

        Schema::table('user_game_account_links', function (Blueprint $table): void {
            $table->dropColumn('credentials_managed');
        });
    }
};
