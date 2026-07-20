<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * User agreement acceptances are application account data and belong to the Laravel app database.
     */
    protected $connection = 'app';

    /**
     * Store the exact agreement version accepted by each public user.
     */
    public function up(): void
    {
        Schema::create('user_agreement_acceptances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('agreement_id')->constrained('agreements')->cascadeOnDelete();
            $table->foreignId('agreement_version_id')->constrained('agreement_versions')->cascadeOnDelete();
            $table->timestamp('accepted_at');
            $table->string('presented_locale', 16)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'agreement_version_id'], 'user_agreement_version_unique');
            $table->index(['user_id', 'agreement_id'], 'user_agreement_lookup_idx');
        });
    }

    /**
     * Drop stored public user agreement acceptances.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_agreement_acceptances');
    }
};
