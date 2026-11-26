<?php

declare(strict_types=1);

use App\Application\Localization\PublicLocaleRegistry;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'app';

    public function up(): void
    {
        $schema = Schema::connection('app');
        $schema->table('content_entries', function (Blueprint $table): void {
            $table->string('system_key', 32)->nullable()->unique();
            $table->boolean('download_library_enabled')->default(true);
        });
        $schema->table('content_entry_translations', function (Blueprint $table): void {
            $table->unsignedInteger('download_library_position')->nullable();
        });

        $database = DB::connection('app');
        $database->transaction(function () use ($database): void {
            $locales = app(PublicLocaleRegistry::class);
            $now = now();
            $id = $database->table('content_entries')->insertGetId([
                'type' => 'page',
                'status' => 'draft',
                'base_locale' => $locales->default(),
                'system_key' => 'downloads',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $seo = $database->table('seo_pages')->where('path', '/downloads')->first();
            $metadata = $seo
                ? $database->table('seo_page_translations')->where('seo_page_id', $seo->id)->get()->keyBy('locale')
                : collect();
            $titles = [
                'pl' => 'Pobieranie',
                'br' => 'Arquivos para baixar',
            ];
            foreach (array_unique([...$locales->codes(), ...array_keys($titles)]) as $locale) {
                $translation = $metadata->get($locale);
                $title = $titles[$locale] ?? null;
                if ($locale !== $locales->default() && $translation === null && $title === null) {
                    continue;
                }
                $database->table('content_entry_translations')->insert([
                    'content_entry_id' => $id,
                    'locale' => $locale,
                    'route_scope' => 'downloads',
                    'title' => $title ?? __('Downloads', [], $locale),
                    'slug' => 'downloads',
                    'body' => $title === null ? null : '<p>{{ downloads_component }}</p>',
                    'body_format' => 'html',
                    'seo_title' => $translation->seo_title ?? null,
                    'meta_description' => $translation->meta_description ?? null,
                    'is_indexable' => $seo === null || ($seo->is_active && $seo->is_indexable),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
            if ($seo !== null) {
                $database->table('seo_pages')->where('id', $seo->id)->update(['is_active' => false]);
            }
        });
    }

    public function down(): void
    {
        $database = DB::connection('app');
        $database->table('content_entries')->where('system_key', 'downloads')->delete();
        $schema = Schema::connection('app');
        $schema->table('content_entries', function (Blueprint $table): void {
            $table->dropUnique(['system_key']);
            $table->dropColumn(['system_key', 'download_library_enabled']);
        });
        $schema->table('content_entry_translations', function (Blueprint $table): void {
            $table->dropColumn('download_library_position');
        });
    }
};
