<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Content\ContentType;
use App\Models\Content\ContentCategory;
use App\Models\Content\ContentEntry;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use RuntimeException;

class ContentDemoSeeder extends Seeder
{
    /**
     * Seed deterministic local/testing content without touching the TFS/game database.
     */
    public function run(): void
    {
        $this->ensureSafeEnvironment();

        $newsCategory = $this->upsertCategory(
            ContentType::News,
            'Announcements',
            'announcements',
            'Demo category for public news announcements.',
            10,
            [
                'pl' => [
                    'title' => 'Ogłoszenia',
                    'slug' => 'ogloszenia',
                    'description' => 'Kategoria demonstracyjna dla publicznych ogłoszeń.',
                ],
                'br' => [
                    'title' => 'Anúncios',
                    'slug' => 'anuncios',
                    'description' => 'Categoria de demonstração para anúncios públicos.',
                ],
            ],
        );

        $changelogCategory = $this->upsertCategory(
            ContentType::Changelog,
            'Server Updates',
            'server-updates',
            'Demo category for public changelog entries.',
            20,
            [
                'pl' => [
                    'title' => 'Aktualizacje serwera',
                    'slug' => 'aktualizacje-serwera',
                    'description' => 'Kategoria demonstracyjna dla publicznej listy zmian.',
                ],
                'br' => [
                    'title' => 'Atualizações do servidor',
                    'slug' => 'atualizacoes-do-servidor',
                    'description' => 'Categoria de demonstração para o changelog público.',
                ],
            ],
        );

        $this->seedNewsPosts($newsCategory);
        $this->seedChangelogPosts($changelogCategory);
    }

    /**
     * Prevent demo content from being seeded into production-like environments.
     */
    private function ensureSafeEnvironment(): void
    {
        if (app()->environment(['local', 'testing'])) {
            return;
        }

        throw new RuntimeException('ContentDemoSeeder may only run in local or testing environments.');
    }

    /**
     * Upsert a category with a stable type and slug so the seeder remains idempotent.
     *
     * @param  array<string, array{title: string, slug: string, description: string}>  $translations
     */
    private function upsertCategory(
        ContentType $postType,
        string $title,
        string $slug,
        string $description,
        int $sortOrder,
        array $translations = [],
    ): ContentCategory {
        $category = ContentCategory::query()
            ->where('type', $postType->value)
            ->whereHas('translations', fn ($query) => $query
                ->where('locale', 'en')
                ->where('slug', $slug))
            ->first() ?? new ContentCategory;

        $category->fill([
            'type' => $postType,
            'title' => $title,
            'slug' => $slug,
            'description' => $description,
            'is_active' => true,
            'sort_order' => $sortOrder,
        ]);
        $category->save();

        foreach ($translations as $locale => $translation) {
            $category->translations()->updateOrCreate(['locale' => $locale], $translation);
        }

        return $category;
    }

    /**
     * Seed published, draft, and future news records for local public page testing.
     */
    private function seedNewsPosts(ContentCategory $newsCategory): void
    {
        $this->upsertPost(
            ContentType::News,
            $newsCategory,
            ContentEntry::STATUS_PUBLISHED,
            'Welcome to the LAAC demo server',
            'welcome-to-the-laac-demo-server',
            'The public news listing is now backed by deterministic demo content.',
            $this->longNewsBody(1, 'The first demo news post is visible on the homepage and news archive.'),
            CarbonImmutable::parse('2026-07-01 12:00:00'),
            [
                'pl' => [
                    'title' => 'Witaj na demonstracyjnym serwerze LAAC',
                    'slug' => 'witaj-na-demonstracyjnym-serwerze-laac',
                    'excerpt' => 'Publiczna lista aktualności korzysta teraz z demonstracyjnych treści CMS.',
                    'body' => "Pierwsza demonstracyjna aktualność jest widoczna na stronie głównej i w archiwum.\nTa polska wersja pozwala sprawdzić lokalny slug, treść oraz metadane SEO.",
                ],
                'br' => [
                    'title' => 'Bem-vindo ao servidor de demonstração LAAC',
                    'slug' => 'bem-vindo-ao-servidor-de-demonstracao-laac',
                    'excerpt' => 'A lista pública de notícias agora usa conteúdo de demonstração do CMS.',
                    'body' => "A primeira notícia de demonstração aparece na página inicial e no arquivo.\nEsta versão brasileira permite testar o slug local, o conteúdo e os metadados de SEO.",
                ],
            ],
        );

        $this->upsertPost(
            ContentType::News,
            $newsCategory,
            ContentEntry::STATUS_PUBLISHED,
            'Client download preparation',
            'client-download-preparation',
            'A second visible demo news post for local pagination and archive checks.',
            $this->longNewsBody(2, 'This entry exists only for local development and does not represent production content.'),
            CarbonImmutable::parse('2026-06-28 12:00:00'),
        );

        $this->upsertPost(
            ContentType::News,
            $newsCategory,
            ContentEntry::STATUS_PUBLISHED,
            'Community preview weekend',
            'community-preview-weekend',
            'Another visible news post to make the public pages feel populated.',
            $this->longNewsBody(3, 'Demo content helps verify the read side before an admin panel exists.'),
            CarbonImmutable::parse('2026-06-21 12:00:00'),
        );

        foreach (range(4, 23) as $newsNumber) {
            $body = $newsNumber <= 8
                ? $this->longNewsBody($newsNumber, sprintf('This deterministic news item %02d is intentionally long for local layout testing.', $newsNumber))
                : sprintf(
                    "This deterministic news item %02d exists to make pagination and configured limits easy to test.\nIt is seeded only for local/testing environments.",
                    $newsNumber,
                );

            $this->upsertPost(
                ContentType::News,
                $newsCategory,
                ContentEntry::STATUS_PUBLISHED,
                sprintf('Demo news pagination item %02d', $newsNumber),
                sprintf('demo-news-pagination-item-%02d', $newsNumber),
                sprintf('Visible demo news item %02d for local pagination checks.', $newsNumber),
                $body,
                CarbonImmutable::parse('2026-06-21 12:00:00')->subDays($newsNumber - 3),
            );
        }

        $this->upsertPost(
            ContentType::News,
            $newsCategory,
            ContentEntry::STATUS_DRAFT,
            'Draft news should stay hidden',
            'draft-news-should-stay-hidden',
            'This draft must not appear on public pages.',
            'Draft demo content is intentionally hidden from public listings.',
            null,
        );

        $this->upsertPost(
            ContentType::News,
            $newsCategory,
            ContentEntry::STATUS_SCHEDULED,
            'Future news should stay hidden',
            'future-news-should-stay-hidden',
            'This scheduled news item must not appear before its publication date.',
            'Future demo content verifies that published_at is respected.',
            CarbonImmutable::parse('2027-01-01 12:00:00'),
        );
    }

    /**
     * Seed published, draft, and future changelog records for local public page testing.
     */
    private function seedChangelogPosts(ContentCategory $changelogCategory): void
    {
        $this->upsertPost(
            ContentType::Changelog,
            $changelogCategory,
            ContentEntry::STATUS_PUBLISHED,
            'Initial public content foundation',
            'initial-public-content-foundation',
            'Demo changelog entry for the first public content read-side milestone.',
            "Added public news and changelog pages.\nContent remains escaped plain text.",
            CarbonImmutable::parse('2026-07-01 10:00:00'),
            [
                'pl' => [
                    'title' => 'Początkowy fundament publicznych treści',
                    'slug' => 'poczatkowy-fundament-publicznych-tresci',
                    'excerpt' => 'Demonstracyjny wpis listy zmian dla pierwszego etapu publicznych treści.',
                    'body' => "Dodano publiczne strony aktualności i listy zmian.\nTreść nadal jest bezpiecznie renderowana jako zwykły tekst.",
                ],
                'br' => [
                    'title' => 'Fundação inicial do conteúdo público',
                    'slug' => 'fundacao-inicial-do-conteudo-publico',
                    'excerpt' => 'Entrada de demonstração do changelog para a primeira etapa do conteúdo público.',
                    'body' => "Foram adicionadas páginas públicas de notícias e changelog.\nO conteúdo continua sendo renderizado com segurança como texto simples.",
                ],
            ],
        );

        $this->upsertPost(
            ContentType::Changelog,
            $changelogCategory,
            ContentEntry::STATUS_PUBLISHED,
            'Theme resolver integration',
            'theme-resolver-integration',
            'Demo changelog entry for theme resolver based rendering.',
            "Public pages resolve through the active theme.\nNo view paths are hardcoded in routes.",
            CarbonImmutable::parse('2026-06-24 10:00:00'),
        );

        foreach (range(3, 7) as $changelogNumber) {
            $this->upsertPost(
                ContentType::Changelog,
                $changelogCategory,
                ContentEntry::STATUS_PUBLISHED,
                sprintf('Demo changelog pagination item %02d', $changelogNumber),
                sprintf('demo-changelog-pagination-item-%02d', $changelogNumber),
                sprintf('Visible demo changelog item %02d for local pagination checks.', $changelogNumber),
                sprintf(
                    "This deterministic changelog item %02d exists to make configured limits easy to test.\nIt is seeded only for local/testing environments.",
                    $changelogNumber,
                ),
                CarbonImmutable::parse(sprintf('2026-06-%02d 10:00:00', 24 - $changelogNumber)),
            );
        }

        $this->upsertPost(
            ContentType::Changelog,
            $changelogCategory,
            ContentEntry::STATUS_DRAFT,
            'Draft changelog should stay hidden',
            'draft-changelog-should-stay-hidden',
            'This draft changelog entry must not appear on public pages.',
            'Draft demo changelog content is intentionally hidden.',
            null,
        );

        $this->upsertPost(
            ContentType::Changelog,
            $changelogCategory,
            ContentEntry::STATUS_SCHEDULED,
            'Future changelog should stay hidden',
            'future-changelog-should-stay-hidden',
            'This scheduled changelog entry must not appear before its publication date.',
            'Future demo changelog content verifies that published_at is respected.',
            CarbonImmutable::parse('2027-01-02 12:00:00'),
        );
    }

    /**
     * Build long deterministic plain-text news content for local layout and preview testing.
     */
    private function longNewsBody(int $newsNumber, string $openingLine): string
    {
        $bodyLines = [
            $openingLine,
            sprintf('Demo article %02d uses a deliberately long body so homepage previews can be tested.', $newsNumber),
            'The text remains plain and escaped because rich formatting is intentionally deferred.',
            'Each following line represents a small note that would normally belong to a real announcement.',
        ];

        foreach (range(1, 36) as $lineNumber) {
            $bodyLines[] = sprintf(
                'Line %02d: local testers can verify spacing, wrapping, scroll position, and See More behaviour for news item %02d.',
                $lineNumber,
                $newsNumber,
            );
        }

        $bodyLines[] = 'End of the demo body. Future milestones can replace this with real editorial content.';

        return implode("\n", $bodyLines);
    }

    /**
     * Upsert a post by stable type and slug so repeated local seeding does not duplicate rows.
     *
     * @param  array<string, array{title: string, slug: string, excerpt: string, body: string}>  $translations
     */
    private function upsertPost(
        ContentType $postType,
        ContentCategory $category,
        string $status,
        string $title,
        string $slug,
        string $excerpt,
        string $body,
        ?CarbonImmutable $publishedAt,
        array $translations = [],
    ): void {
        $entry = ContentEntry::query()
            ->where('type', $postType->value)
            ->whereHas('translations', fn ($query) => $query
                ->where('locale', 'en')
                ->where('slug', $slug))
            ->first() ?? new ContentEntry;

        $entry->fill([
            'category_id' => $category->id,
            'type' => $postType,
            'status' => $status,
            'base_locale' => 'en',
            'title' => $title,
            'slug' => $slug,
            'excerpt' => $excerpt,
            'body' => $body,
            'published_at' => $publishedAt,
        ]);
        $entry->save();

        foreach ($translations as $locale => $translation) {
            $entry->translations()->updateOrCreate(
                ['locale' => $locale],
                [
                    ...$translation,
                    'route_scope' => $postType->value,
                    'body_format' => 'plain_text',
                    'seo_title' => $translation['title'],
                    'meta_description' => $translation['excerpt'],
                    'is_indexable' => true,
                ],
            );
        }
    }
}
