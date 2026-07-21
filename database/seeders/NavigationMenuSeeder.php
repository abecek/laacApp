<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Content\NavigationMenu;
use Illuminate\Database\Seeder;

class NavigationMenuSeeder extends Seeder
{
    /** Create the stable navigation regions without modifying editor-managed items. */
    public function run(): void
    {
        foreach (config('navigation.menus', []) as $key => $name) {
            NavigationMenu::query()->firstOrCreate(
                ['key' => $key],
                ['name' => $name],
            );
        }
    }
}
