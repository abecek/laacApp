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
     * Create the app-database table used by news and changelog public reads.
     */
    public function up(): void
    {
        Schema::create('content_posts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('category_id')->nullable()->constrained('content_categories')->nullOnDelete();
            $table->string('type', 32);
            $table->string('status', 32)->default('draft');
            $table->string('title');
            $table->string('slug');
            $table->text('excerpt')->nullable();
            $table->longText('body')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->unique(['type', 'slug']);
            $table->index(['type', 'status', 'published_at']);
        });
    }

    /**
     * Drop public content posts without touching the game database.
     */
    public function down(): void
    {
        Schema::dropIfExists('content_posts');
    }
};
