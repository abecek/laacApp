<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'app';

    /**
     * Move language-dependent content into translations and create the system SEO registry.
     */
    public function up(): void
    {
        Schema::rename('content_posts', 'content_entries');

        Schema::table('content_entries', function (Blueprint $table): void {
            $table->string('base_locale', 16)->default('en')->after('status');
        });

        Schema::create('content_entry_translations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('content_entry_id')->constrained('content_entries')->cascadeOnDelete();
            $table->string('locale', 16);
            $table->string('route_scope', 32);
            $table->string('title');
            $table->string('slug');
            $table->text('excerpt')->nullable();
            $table->longText('body')->nullable();
            $table->string('body_format', 32)->default('plain_text');
            $table->string('seo_title')->nullable();
            $table->string('meta_description', 500)->nullable();
            $table->boolean('is_indexable')->default(true);
            $table->timestamps();

            $table->unique(['content_entry_id', 'locale'], 'content_entry_locale_unique');
            $table->unique(['locale', 'route_scope', 'slug'], 'content_translation_route_unique');
            $table->index(['locale', 'is_indexable']);
        });

        Schema::create('content_category_translations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('content_category_id')->constrained('content_categories')->cascadeOnDelete();
            $table->string('locale', 16);
            $table->string('title');
            $table->string('slug');
            $table->text('description')->nullable();
            $table->timestamps();

            $table->unique(['content_category_id', 'locale'], 'content_category_locale_unique');
            $table->unique(['locale', 'slug'], 'content_category_translation_slug_unique');
        });

        $this->backfillContentTranslations();
        $this->backfillCategoryTranslations();
        $this->normalizeScheduledContent();
        $this->dropLegacyLocalizedColumns();
        $this->createSeoRegistry();
    }

    /**
     * Restore the original flat English schema for a reversible local rollback.
     */
    public function down(): void
    {
        Schema::dropIfExists('seo_page_translations');
        Schema::dropIfExists('seo_pages');

        Schema::table('content_entries', function (Blueprint $table): void {
            $table->string('title')->nullable();
            $table->string('slug')->nullable();
            $table->text('excerpt')->nullable();
            $table->longText('body')->nullable();
        });

        Schema::table('content_categories', function (Blueprint $table): void {
            $table->string('title')->nullable();
            $table->string('slug')->nullable();
            $table->text('description')->nullable();
        });

        $this->restoreLegacyContentColumns();
        $this->restoreLegacyCategoryColumns();

        Schema::dropIfExists('content_entry_translations');
        Schema::dropIfExists('content_category_translations');

        Schema::table('content_entries', function (Blueprint $table): void {
            $table->dropColumn('base_locale');
            $table->unique(['type', 'slug']);
        });

        Schema::table('content_categories', function (Blueprint $table): void {
            $table->unique(['type', 'slug']);
        });

        DB::connection('app')->table('content_entries')
            ->where('status', 'scheduled')
            ->update(['status' => 'published']);

        Schema::rename('content_entries', 'content_posts');
    }

    private function backfillContentTranslations(): void
    {
        DB::connection('app')->table('content_entries')->orderBy('id')->each(function (object $entry): void {
            DB::connection('app')->table('content_entry_translations')->insert([
                'content_entry_id' => $entry->id,
                'locale' => 'en',
                'route_scope' => $entry->type,
                'title' => $entry->title,
                'slug' => $entry->slug,
                'excerpt' => $entry->excerpt,
                'body' => $entry->body,
                'body_format' => 'plain_text',
                'seo_title' => null,
                'meta_description' => null,
                'is_indexable' => true,
                'created_at' => $entry->created_at,
                'updated_at' => $entry->updated_at,
            ]);
        });
    }

    private function backfillCategoryTranslations(): void
    {
        DB::connection('app')->table('content_categories')->orderBy('id')->each(function (object $category): void {
            DB::connection('app')->table('content_category_translations')->insert([
                'content_category_id' => $category->id,
                'locale' => 'en',
                'title' => $category->title,
                'slug' => $category->slug,
                'description' => $category->description,
                'created_at' => $category->created_at,
                'updated_at' => $category->updated_at,
            ]);
        });
    }

    private function normalizeScheduledContent(): void
    {
        DB::connection('app')->table('content_entries')
            ->where('status', 'published')
            ->where('published_at', '>', now())
            ->update(['status' => 'scheduled']);
    }

    private function dropLegacyLocalizedColumns(): void
    {
        Schema::table('content_entries', function (Blueprint $table): void {
            $table->dropUnique('content_posts_type_slug_unique');
            $table->dropColumn(['title', 'slug', 'excerpt', 'body']);
        });

        Schema::table('content_categories', function (Blueprint $table): void {
            $table->dropUnique('content_categories_type_slug_unique');
            $table->dropColumn(['title', 'slug', 'description']);
        });
    }

    private function createSeoRegistry(): void
    {
        Schema::create('seo_pages', function (Blueprint $table): void {
            $table->id();
            $table->string('key')->unique();
            $table->string('source', 32)->default('system');
            $table->string('route_name')->nullable()->unique();
            $table->string('path')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_indexable')->default(true);
            $table->timestamps();

            $table->index(['source', 'is_active', 'is_indexable']);
        });

        Schema::create('seo_page_translations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('seo_page_id')->constrained('seo_pages')->cascadeOnDelete();
            $table->string('locale', 16);
            $table->string('seo_title')->nullable();
            $table->string('meta_description', 500)->nullable();
            $table->timestamps();

            $table->unique(['seo_page_id', 'locale'], 'seo_page_locale_unique');
        });
    }

    private function restoreLegacyContentColumns(): void
    {
        DB::connection('app')->table('content_entries')->orderBy('id')->each(function (object $entry): void {
            $translation = DB::connection('app')->table('content_entry_translations')
                ->where('content_entry_id', $entry->id)
                ->where('locale', 'en')
                ->first();

            if ($translation === null) {
                return;
            }

            DB::connection('app')->table('content_entries')->where('id', $entry->id)->update([
                'title' => $translation->title,
                'slug' => $translation->slug,
                'excerpt' => $translation->excerpt,
                'body' => $translation->body,
            ]);
        });
    }

    private function restoreLegacyCategoryColumns(): void
    {
        DB::connection('app')->table('content_categories')->orderBy('id')->each(function (object $category): void {
            $translation = DB::connection('app')->table('content_category_translations')
                ->where('content_category_id', $category->id)
                ->where('locale', 'en')
                ->first();

            if ($translation === null) {
                return;
            }

            DB::connection('app')->table('content_categories')->where('id', $category->id)->update([
                'title' => $translation->title,
                'slug' => $translation->slug,
                'description' => $translation->description,
            ]);
        });
    }
};
