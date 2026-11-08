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
        Schema::table('game_characters', function (Blueprint $table): void {
            $table->boolean('deletion_pending')->default(false);
        });
        Schema::create('game_character_deletions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('active_character_id')->nullable()->unique();
            $table->foreignId('character_id')->nullable()->constrained('game_characters')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('link_id')->nullable()->constrained('user_game_account_links')->nullOnDelete();
            foreach (['server_key', 'driver_key', 'driver_profile'] as $key) {
                $table->string($key, 64);
            }
            $table->string('external_character_id', 128);
            $table->string('external_account_id', 128);
            $table->string('character_name');
            $table->string('account_name');
            $table->string('recipient_email');
            $table->string('source_fingerprint', 64);
            $table->unsignedBigInteger('marker')->unique();
            $table->string('state', 24)->default('marking');
            $table->unsignedInteger('attempts')->default(0);
            $table->dateTime('due_at');
            $table->dateTime('next_attempt_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->string('last_error')->nullable();
            $table->timestamps();
            $table->index(['state', 'next_attempt_at', 'due_at'], 'character_deletion_due_idx');
            $table->index(['server_key', 'external_character_id'], 'character_deletion_source_idx');
        });
        Schema::create('game_character_deletion_notifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('deletion_id')->constrained('game_character_deletions')->cascadeOnDelete();
            $table->string('event', 24);
            $table->string('recipient_email');
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('discarded_at')->nullable();
            $table->timestamps();
            $table->unique(['deletion_id', 'event'], 'character_deletion_mail_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_character_deletion_notifications');
        Schema::dropIfExists('game_character_deletions');
        Schema::table('game_characters', fn (Blueprint $table) => $table->dropColumn('deletion_pending'));
    }
};
