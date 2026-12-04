<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('app')->table('shop_orders', function (Blueprint $table): void {
            $table->string('delivery_backend', 20)->default('bridge');
            $table->index(['delivery_backend', 'state', 'id']);
        });
    }

    public function down(): void
    {
        Schema::connection('app')->table('shop_orders', function (Blueprint $table): void {
            $table->dropIndex(['delivery_backend', 'state', 'id']);
            $table->dropColumn('delivery_backend');
        });
    }
};
