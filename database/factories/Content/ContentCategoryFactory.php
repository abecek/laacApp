<?php

declare(strict_types=1);

namespace Database\Factories\Content;

use App\Domain\Content\PublicPostType;
use App\Models\Content\ContentCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ContentCategory>
 */
class ContentCategoryFactory extends Factory
{
    protected $model = ContentCategory::class;

    /**
     * Define a valid app-database content category for tests and local demo data.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = fake()->unique()->words(2, true);

        return [
            'type' => PublicPostType::News,
            'title' => str($title)->title()->toString(),
            'slug' => Str::slug($title),
            'description' => fake()->sentence(),
            'is_active' => true,
            'sort_order' => 0,
        ];
    }

    /**
     * Mark the category as intended for news posts.
     */
    public function news(): static
    {
        return $this->state(fn (): array => [
            'type' => PublicPostType::News,
        ]);
    }

    /**
     * Mark the category as intended for changelog entries.
     */
    public function changelog(): static
    {
        return $this->state(fn (): array => [
            'type' => PublicPostType::Changelog,
        ]);
    }
}
