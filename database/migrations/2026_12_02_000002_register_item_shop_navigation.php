<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    protected $connection = 'app';

    public function up(): void
    {
        $database = DB::connection('app');
        $database->transaction(function () use ($database): void {
            $menuId = $database->table('navigation_menus')->where('key', 'sidebar')->value('id');
            $houses = $database->table('navigation_items')->where('navigation_menu_id', $menuId)
                ->where('route_name', 'houses.index')->whereNull('parent_id')->orderBy('sort_order')->first();
            if ($menuId === null || $houses === null
                || $database->table('navigation_items')->where('key', 'default.sidebar.shop.index')->exists()) {
                return;
            }
            $database->table('navigation_items')->where('navigation_menu_id', $menuId)
                ->where('navigation_section_id', $houses->navigation_section_id)->whereNull('parent_id')
                ->where('sort_order', '>', $houses->sort_order)->increment('sort_order');
            $time = now();
            $id = $database->table('navigation_items')->insertGetId([
                'key' => 'default.sidebar.shop.index',
                'navigation_menu_id' => $menuId,
                'navigation_section_id' => $houses->navigation_section_id,
                'route_name' => 'shop.index',
                'link_type' => 'system_route',
                'audience' => 'everyone',
                'sort_order' => $houses->sort_order + 1,
                'is_default' => true,
                'created_at' => $time,
                'updated_at' => $time,
            ]);
            foreach (['en' => 'Item Shop', 'pl' => 'Sklep', 'br' => 'Loja de itens'] as $locale => $label) {
                $database->table('navigation_item_translations')->insert([
                    'navigation_item_id' => $id,
                    'locale' => $locale,
                    'label' => $label,
                    'created_at' => $time,
                    'updated_at' => $time,
                ]);
            }
        });
    }

    public function down(): void
    {
        DB::connection('app')->table('navigation_items')->where('key', 'default.sidebar.shop.index')->delete();
    }
};
