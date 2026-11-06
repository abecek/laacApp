<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Content\SeoPageSource;
use App\Models\Content\SeoPage;
use Illuminate\Database\Seeder;

class SeoPageSeeder extends Seeder
{
    /**
     * Register stable system routes without overwriting later admin-managed SEO copy.
     */
    public function run(): void
    {
        foreach ($this->definitions() as $key => $definition) {
            $page = SeoPage::query()->firstOrCreate(
                ['key' => $key],
                [
                    'source' => SeoPageSource::System,
                    'route_name' => $definition['route'],
                    'is_active' => true,
                    'is_indexable' => true,
                ],
            );

            if ($page->route_name !== $definition['route']) {
                $page->forceFill(['route_name' => $definition['route']])->save();
            }

            foreach ($definition['titles'] as $locale => $title) {
                $page->translations()->firstOrCreate(
                    ['locale' => $locale],
                    ['seo_title' => $title, 'meta_description' => null],
                );
            }
        }
    }

    /**
     * @return array<string, array{route: string, titles: array<string, string>}>
     */
    private function definitions(): array
    {
        return [
            'public.home' => [
                'route' => 'home',
                'titles' => ['en' => 'Home', 'pl' => 'Strona główna', 'br' => 'Início'],
            ],
            'public.news.index' => [
                'route' => 'news.index',
                'titles' => ['en' => 'News', 'pl' => 'Aktualności', 'br' => 'Notícias'],
            ],
            'public.changelog.index' => [
                'route' => 'changelog.index',
                'titles' => ['en' => 'Changelog', 'pl' => 'Lista zmian', 'br' => 'Alterações'],
            ],
            'public.characters.index' => [
                'route' => 'characters.index',
                'titles' => [
                    'en' => 'Character Search',
                    'pl' => 'Wyszukiwanie postaci',
                    'br' => 'Busca de personagens',
                ],
            ],
            'public.characters.highscores' => [
                'route' => 'characters.highscores',
                'titles' => ['en' => 'Highscores', 'pl' => 'Rankingi', 'br' => 'Ranking'],
            ],
            'public.characters.deaths' => [
                'route' => 'characters.deaths',
                'titles' => ['en' => 'Recent deaths', 'pl' => 'Ostatnie zgony', 'br' => 'Mortes recentes'],
            ],
            'public.characters.online' => [
                'route' => 'characters.online',
                'titles' => ['en' => 'Players online', 'pl' => 'Gracze online', 'br' => 'Jogadores online'],
            ],
            'public.server-rules' => [
                'route' => 'server.rules',
                'titles' => ['en' => 'Server Rules', 'pl' => 'Regulamin serwera', 'br' => 'Regras do servidor'],
            ],
        ];
    }
}
