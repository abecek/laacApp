<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('app')->create('game_bridge_metric_samples', function (Blueprint $table): void {
            $table->id();
            $table->string('scope_hash', 64);
            $table->string('server_key', 64);
            $table->string('driver_key', 64);
            $table->string('driver_profile', 64);
            $table->unsignedBigInteger('checked_at');
            $table->unsignedBigInteger('instance_start_ms');
            $table->dateTime('collected_at');
            $table->json('metrics');
            $table->unique(['scope_hash', 'checked_at', 'instance_start_ms'], 'bridge_metric_sample_identity');
            $table->index('collected_at');
        });
    }

    public function down(): void
    {
        Schema::connection('app')->dropIfExists('game_bridge_metric_samples');
    }
};
