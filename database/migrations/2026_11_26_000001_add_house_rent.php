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
        $schema = Schema::connection('app');
        $schema->table('game_houses', function (Blueprint $table): void {
            $table->unsignedBigInteger('rent_override')->nullable();
            $table->unsignedBigInteger('next_rent_at')->nullable()->index();
            $table->string('rent_ownership_key', 160)->nullable();
        });
        $schema->table('game_house_audits', function (Blueprint $table): void {
            $table->unsignedBigInteger('admin_id')->nullable()->change();
        });
        $schema->create('house_rent_bills', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('house_id')->constrained('game_houses');
            $table->unsignedBigInteger('active_house_id')->nullable()->unique();
            $table->string('ownership_key', 160);
            $table->string('state', 24);
            $table->unsignedBigInteger('amount');
            $table->unsignedBigInteger('due_at');
            $table->unsignedBigInteger('next_attempt_at')->nullable()->index();
            $table->unsignedBigInteger('protected_until')->nullable();
            $table->unsignedBigInteger('interval_seconds');
            $table->unsignedBigInteger('retry_seconds');
            $table->unsignedBigInteger('grace_seconds');
            $table->unsignedInteger('maximum_attempts');
            $table->unsignedInteger('maximum_warnings');
            $table->unsignedInteger('failures')->default(0);
            $table->string('pending_command_id', 26)->nullable()->unique();
            $table->timestamps();
        });
        $schema->create('house_rent_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bill_id')->constrained('house_rent_bills');
            $table->string('bridge_operation_id', 26)->unique();
            $table->string('payer_id', 128);
            $table->string('payer_name');
            $table->string('payer_account_id', 128);
            $table->unsignedBigInteger('public_user_id')->nullable();
            $table->string('result_code', 64)->nullable();
            $table->string('state', 24);
            $table->boolean('mail_eligible')->default(false);
            $table->timestamp('mail_dispatched_at')->nullable();
            $table->timestamps();
        });
        $schema->create('house_possession_cases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('house_id')->constrained('game_houses');
            $table->string('ownership_key', 160);
            $table->string('reason', 16);
            $table->unsignedBigInteger('event_at');
            $table->unsignedBigInteger('protected_until');
            $table->string('state', 20);
            $table->string('bridge_operation_id', 26)->nullable()->unique();
            $table->string('result_code', 64)->nullable();
            $table->timestamps();
            $table->unique(['house_id', 'ownership_key', 'reason', 'event_at'], 'house_possession_identity');
        });
    }

    public function down(): void
    {
        $schema = Schema::connection('app');
        $schema->dropIfExists('house_possession_cases');
        $schema->dropIfExists('house_rent_attempts');
        $schema->dropIfExists('house_rent_bills');
        $schema->table('game_houses', function (Blueprint $table): void {
            $table->dropIndex(['next_rent_at']);
            $table->dropColumn(['rent_override', 'next_rent_at', 'rent_ownership_key']);
        });
    }
};
