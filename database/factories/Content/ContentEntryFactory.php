<?php

declare(strict_types=1);

namespace Database\Factories\Content;

use App\Domain\Content\ContentType;
use App\Models\Content\ContentCategory;
use App\Models\Content\ContentEntry;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ContentEntry>
 */
class ContentEntryFactory extends Factory
{
    protected $model = ContentEntry::class;

    /**
     * Define a valid published news post for tests and local demo data.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = fake()->unique()->sentence(4);

        return [
            'category_id' => null,
            'type' => ContentType::News,
            'status' => ContentEntry::STATUS_PUBLISHED,
            'base_locale' => 'en',
            'title' => $title,
            'slug' => Str::slug($title),
            'excerpt' => fake()->sentence(12),
            'body' => fake()->paragraphs(3, true),
            'published_at' => now()->subDay(),
        ];
    }

    /**
     * Mark the post as a news entry.
     */
    public function news(): static
    {
        return $this->state(fn (): array => [
            'type' => ContentType::News,
        ]);
    }

    /**
     * Mark the post as a changelog entry.
     */
    public function changelog(): static
    {
        return $this->state(fn (): array => [
            'type' => ContentType::Changelog,
        ]);
    }

    /**
     * Make the post visible to public read-side queries.
     */
    public function published(): static
    {
        return $this->state(fn (): array => [
            'status' => ContentEntry::STATUS_PUBLISHED,
            'published_at' => now()->subDay(),
        ]);
    }

    /**
     * Keep the post hidden from public read-side queries.
     */
    public function draft(): static
    {
        return $this->state(fn (): array => [
            'status' => ContentEntry::STATUS_DRAFT,
            'published_at' => null,
        ]);
    }

    /**
     * Create a scheduled post that must remain hidden until its publish date.
     */
    public function futurePublished(): static
    {
        return $this->state(fn (): array => [
            'status' => ContentEntry::STATUS_SCHEDULED,
            'published_at' => now()->addDay(),
        ]);
    }

    /**
     * Attach a category to the post while keeping the selected public content type aligned.
     */
    public function withCategory(?ContentCategory $category = null): static
    {
        return $this->state(function (array $attributes) use ($category): array {
            $postType = $attributes['type'] instanceof ContentType
                ? $attributes['type']
                : $this->resolvePostType((string) ($attributes['type'] ?? ContentType::News->value));

            $contentCategory = $category ?? ContentCategory::factory()
                ->state(['type' => $postType])
                ->create();

            return [
                'category_id' => $contentCategory->id,
            ];
        });
    }

    /**
     * Convert factory state values into supported public content types.
     */
    private function resolvePostType(string $postType): ContentType
    {
        return match ($postType) {
            ContentType::News->value => ContentType::News,
            ContentType::Changelog->value => ContentType::Changelog,
            default => ContentType::News,
        };
    }
}
