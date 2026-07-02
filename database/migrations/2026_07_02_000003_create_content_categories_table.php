<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Content data belongs to the Laravel app database, not the TFS/game database.
     */
    protected $connection = 'app';

    /**
     * Create reusable app-database categories for public content types.
     */
    public function up(): void
    {
        Schema::create('content_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('type', 32);
            $table->string('title');
            $table->string('slug');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['type', 'slug']);
            $table->index(['type', 'is_active', 'sort_order']);
        });
    }

    /**
     * Drop public content categories without touching the game database.
     */
    public function down(): void
    {
        Schema::dropIfExists('content_categories');
    }
};
