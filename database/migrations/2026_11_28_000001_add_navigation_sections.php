<?php

declare(strict_types=1);

use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    protected $connection = 'app';

    public function up(): void
    {
        $schema = Schema::connection('app');
        $schema->create('navigation_sections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('navigation_menu_id')->constrained()->cascadeOnDelete();
            $table->json('labels');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['navigation_menu_id', 'sort_order']);
        });
        $schema->table('navigation_items', function (Blueprint $table): void {
            $table->foreignId('navigation_section_id')->nullable()->constrained()->restrictOnDelete();
            $table->boolean('is_default')->default(false);
        });

        $database = DB::connection('app');
        $database->transaction(fn () => $this->initializeNavigation($database));
    }

    public function down(): void
    {
        $database = DB::connection('app');
        $defaults = $database->table('navigation_items')->where('is_default', true)->select('id');
        $database->table('navigation_item_translations')->whereIn('navigation_item_id', $defaults)->delete();
        $database->table('navigation_items')->where('is_default', true)->delete();
        $schema = Schema::connection('app');
        $schema->table('navigation_items', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('navigation_section_id');
            $table->dropColumn('is_default');
        });
        $schema->dropIfExists('navigation_sections');
        $populated = $database->table('navigation_items')->select('navigation_menu_id');
        $database->table('navigation_menus')->where('key', 'right_sidebar')->whereNotIn('id', $populated)->delete();
    }

    /** Import the theme defaults once and keep the existing custom tree and its ordering. */
    private function initializeNavigation(Connection $database): void
    {
        $now = now();
        $names = [
            'topbar' => 'Topbar',
            'sidebar' => 'Left sidebar',
            'right_sidebar' => 'Right sidebar',
            'footer' => 'Footer',
        ];
        foreach ($names as $key => $name) {
            $database->table('navigation_menus')->updateOrInsert(['key' => $key], [
                'name' => $name, 'updated_at' => $now,
            ]);
        }
        $regions = $database->table('navigation_menus')->pluck('id', 'key');
        $sidebar = (int) $regions['sidebar'];
        $sections = ['content' => ['Content', 10], 'world' => ['World', 20]];
        $legacy = $database->table('navigation_items')->where('navigation_menu_id', $sidebar);
        if ($legacy->exists()) {
            $sections['links'] = ['Links', 30];
        }
        $sectionIds = [];
        foreach ($sections as $key => [$label, $order]) {
            $sectionIds[$key] = $database->table('navigation_sections')->insertGetId([
                'navigation_menu_id' => $sidebar,
                'labels' => json_encode($this->labels($label), JSON_THROW_ON_ERROR),
                'sort_order' => $order,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
        if (isset($sectionIds['links'])) {
            $legacy->update(['navigation_section_id' => $sectionIds['links']]);
        }

        $defaults = [
            ['topbar', null, 'home', 'Home', 'everyone', 10],
            ['topbar', null, 'downloads.index', 'Downloads', 'everyone', 20],
            ['topbar', null, 'support.index', 'Support', 'guest', 30],
            ['topbar', null, 'account.support.index', 'Support', 'authenticated', 30],
            ['sidebar', 'content', 'news.index', 'News', 'everyone', 10],
            ['sidebar', 'content', 'changelog.index', 'Changelog', 'everyone', 20],
            ['sidebar', 'world', 'characters.online', 'Players online', 'everyone', 10],
            ['sidebar', 'world', 'characters.index', 'Characters', 'everyone', 20],
            ['sidebar', 'world', 'characters.highscores', 'Highscores', 'everyone', 30],
            ['sidebar', 'world', 'characters.deaths', 'Recent deaths', 'everyone', 40],
            ['sidebar', 'world', 'guilds.index', 'Guilds', 'everyone', 50],
            ['sidebar', 'world', 'guilds.wars', 'Guild wars', 'everyone', 60],
            ['sidebar', 'world', 'houses.index', 'Houses', 'everyone', 70],
        ];
        foreach ($defaults as [$region, $section, $route, $label, $audience, $order]) {
            $this->insertDefault($database, (int) $regions[$region], $sectionIds[$section] ?? null, [
                'key' => 'default.'.$region.'.'.$route,
                'route_name' => $route,
                'audience' => $audience,
                'sort_order' => $order,
            ], $label);
        }
    }

    /** Preserve equivalent custom links, including links explicitly disabled by an editor. */
    private function insertDefault(
        Connection $database,
        int $region,
        ?int $section,
        array $attributes,
        string $label,
    ): void {
        $items = $database->table('navigation_items');
        $audiences = array_unique([$attributes['audience'], 'everyone']);
        $equivalent = (clone $items)->where('navigation_menu_id', $region)->whereNull('parent_id')
            ->whereIn('audience', $audiences);
        $route = $attributes['route_name'];
        if ($equivalent->where(function ($query) use ($route, $database): void {
            $query->where(fn ($target) => $target->where('link_type', 'system_route')->where('route_name', $route));
            if ($route === 'downloads.index') {
                $page = $database->table('content_entries')->where('system_key', 'downloads')->select('id');
                $query->orWhere(fn ($target) => $target->where('link_type', 'cms_page')
                    ->whereIn('content_entry_id', $page));
            }
        })->exists()) {
            return;
        }

        if ((clone $items)->where('key', $attributes['key'])->exists()) {
            $attributes['key'] .= '.'.Str::uuid();
        }
        $now = now();
        $id = $items->insertGetId([
            ...$attributes,
            'navigation_menu_id' => $region,
            'navigation_section_id' => $section,
            'link_type' => 'system_route',
            'is_default' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        foreach ($this->labels($label) as $locale => $translation) {
            $database->table('navigation_item_translations')->insert([
                'navigation_item_id' => $id, 'locale' => $locale, 'label' => $translation,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    /** @return array<string, string> */
    private function labels(string $label): array
    {
        return ['en' => $label, 'pl' => __($label, [], 'pl'), 'br' => __($label, [], 'br')];
    }
};
