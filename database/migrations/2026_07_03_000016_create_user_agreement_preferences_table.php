<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * User agreement preferences are public account data and belong to the Laravel app database.
     */
    protected $connection = 'app';

    /**
     * Store the current optional agreement preference without deleting historical acceptance audit rows.
     */
    public function up(): void
    {
        Schema::create('user_agreement_preferences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('agreement_id')->constrained('agreements')->cascadeOnDelete();
            $table->foreignId('agreement_version_id')->constrained('agreement_versions')->cascadeOnDelete();
            $table->boolean('is_accepted');
            $table->timestamp('changed_at');
            $table->timestamps();

            $table->unique(['user_id', 'agreement_version_id'], 'user_agreement_preference_version_unique');
            $table->index(['user_id', 'agreement_id'], 'user_agreement_preference_lookup_idx');
        });
    }

    /**
     * Drop current public user optional agreement preferences.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_agreement_preferences');
    }
};
