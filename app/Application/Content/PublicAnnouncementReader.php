<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Application\Localization\PublicLocaleRegistry;
use App\Models\Content\Announcement;
use App\Models\Content\AnnouncementTranslation;

final readonly class PublicAnnouncementReader
{
    public function __construct(private PublicLocaleRegistry $locales) {}

    /** @return array<string,mixed>|null */
    public function current(): ?array
    {
        $announcement = Announcement::query()
            ->with('translations')
            ->visible()
            ->latest('starts_at')
            ->latest('id')
            ->first();
        if (! $announcement) {
            return null;
        }
        $locale = app()->getLocale();
        $translation = $announcement->translations
            ->firstWhere('locale', $locale) ??
            $announcement->translations->firstWhere('locale', $this->locales->fallback())
            ?? $announcement->translations->first();
        if (! $translation instanceof AnnouncementTranslation) {
            return null;
        }

        return [
            'id' => $announcement->getKey(),
            'tone' => $announcement->tone->value,
            'title' => $translation->title,
            'message' => $translation->message,
            'url' => $announcement->external_url,
            'link_label' => $translation->link_label,
            'dismissible' => $announcement->is_dismissible,
        ];
    }
}
