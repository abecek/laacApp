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
        Schema::create('navigation_menus', function (Blueprint $table): void {
            $table->id();
            $table->string('key')->unique();
            $table->string('name');
            $table->timestamps();
        });
        Schema::create('navigation_items', function (Blueprint $table): void {
            $table->id();
            $table->string('key')->unique();
            $table->foreignId('navigation_menu_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('navigation_items')->nullOnDelete();
            $table->string('link_type', 32);
            $table->foreignId('content_entry_id')->nullable()->constrained()->nullOnDelete();
            $table->string('route_name')->nullable();
            $table->string('external_url', 2048)->nullable();
            $table->string('audience', 32)->default('everyone');
            $table->boolean('open_in_new_tab')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(
                ['navigation_menu_id', 'parent_id', 'is_active', 'sort_order'],
                'navigation_item_public_index'
            );
        });
        Schema::create('navigation_item_translations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('navigation_item_id')->constrained()->cascadeOnDelete();
            $table->string('locale', 16);
            $table->string('label');
            $table->timestamps();
            $table->unique(['navigation_item_id', 'locale']);
        });
        Schema::create('announcements', function (Blueprint $table): void {
            $table->id();
            $table->string('tone', 32)->default('info');
            $table->string('external_url', 2048)->nullable();
            $table->boolean('is_dismissible')->default(true);
            $table->boolean('is_active')->default(false);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();
            $table->index(['is_active', 'starts_at', 'ends_at']);
        });
        Schema::create('announcement_translations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('announcement_id')->constrained()->cascadeOnDelete();
            $table->string('locale', 16);
            $table->string('title')->nullable();
            $table->text('message');
            $table->string('link_label')->nullable();
            $table->timestamps();
            $table->unique(['announcement_id', 'locale']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('announcement_translations');
        Schema::dropIfExists('announcements');
        Schema::dropIfExists('navigation_item_translations');
        Schema::dropIfExists('navigation_items');
        Schema::dropIfExists('navigation_menus');
    }
};
