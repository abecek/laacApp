<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Admin\RecordAdminUserActivity;
use App\Application\Localization\PublicLocaleRegistry;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminUserActivityType;
use App\Domain\Content\AnnouncementTone;
use App\Models\AdminUser;
use App\Models\Content\Announcement;
use Illuminate\Contracts\Validation\Factory;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class AnnouncementEditor
{
    public function __construct(
        private Factory $validator,
        private PublicLocaleRegistry $locales,
        private AdminPermissionChecker $permissions,
        private RecordAdminUserActivity $activity,
    ) {}

    /** @param array<string,mixed> $data */
    public function save(AdminUser $actor, ?Announcement $announcement, array $data): Announcement
    {
        $permission = $announcement ? AdminPermissionKey::AnnouncementsUpdate : AdminPermissionKey::AnnouncementsCreate;
        abort_unless($this->permissions->can($actor, $permission), 403);
        $validated = $this->validate($data);
        $wasActive = $announcement instanceof Announcement && $announcement->is_active;
        $activates = ($validated['is_active'] ?? false) && ! $wasActive;
        if ($activates
            && ! $this->permissions->can($actor, AdminPermissionKey::AnnouncementsPublish)) {
            abort(403);
        }
        $this->assertMessageExists($validated['translations']);
        $announcement ??= new Announcement;
        $announcement->fill($validated)->save();
        $savedLocales = $this->syncTranslations($announcement, $validated['translations']);
        $announcement->touch();
        $this->recordSave($actor, $announcement, $validated, $savedLocales, $activates);

        return $announcement->fresh('translations') ?? $announcement;
    }

    public function delete(AdminUser $actor, Announcement $announcement): void
    {
        abort_unless($this->permissions->can($actor, AdminPermissionKey::AnnouncementsDelete), 403);
        $id = $announcement->getKey();
        $announcement->delete();
        $this->activity->record(
            $actor,
            AdminUserActivityType::AnnouncementDeleted,
            'announcement',
            $id
        );
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validate(array $data): array
    {
        $rules = [
            'tone' => ['required', Rule::enum(AnnouncementTone::class)],
            'external_url' => ['nullable', 'url:http,https', 'max:2048'],
            'is_dismissible' => ['boolean'],
            'is_active' => ['boolean'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'translations' => ['required', 'array'],
        ];
        foreach ($this->locales->codes() as $locale) {
            $rules["translations.$locale.title"] = ['nullable', 'string', 'max:255'];
            $rules["translations.$locale.message"] = ['nullable', 'string', 'max:2000'];
            $rules["translations.$locale.link_label"] = ['nullable', 'string', 'max:255'];
        }

        return $this->validator->make($data, $rules)->validate();
    }

    /** @param array<string, array<string, mixed>> $translations */
    private function assertMessageExists(array $translations): void
    {
        $hasMessage = collect($translations)->contains(
            fn (array $translation): bool => filled($translation['message'] ?? null),
        );
        if (! $hasMessage) {
            throw ValidationException::withMessages(['translations' => 'At least one localized message is required.']);
        }
    }

    /**
     * @param  array<string, array<string, mixed>>  $translations
     * @return list<string>
     */
    private function syncTranslations(Announcement $announcement, array $translations): array
    {
        $savedLocales = [];
        foreach ($translations as $locale => $translation) {
            $message = trim((string) ($translation['message'] ?? ''));
            if ($message === '') {
                continue;
            }

            $savedLocales[] = $locale;
            $announcement->translations()->updateOrCreate(
                ['locale' => $locale],
                [
                    'title' => $this->nullable($translation['title'] ?? null),
                    'message' => $message,
                    'link_label' => $this->nullable($translation['link_label'] ?? null),
                ],
            );
        }

        $announcement->translations()->whereNotIn('locale', $savedLocales)->delete();

        return $savedLocales;
    }

    /**
     * @param  array<string, mixed>  $validated
     * @param  list<string>  $savedLocales
     */
    private function recordSave(
        AdminUser $actor,
        Announcement $announcement,
        array $validated,
        array $savedLocales,
        bool $activates,
    ): void {
        $activityType = $announcement->wasRecentlyCreated
            ? AdminUserActivityType::AnnouncementCreated
            : AdminUserActivityType::AnnouncementUpdated;
        $this->activity->record(
            $actor,
            $activityType,
            'announcement',
            $announcement->getKey(),
            [
                'announcement_tone' => $validated['tone'],
                'locales' => $savedLocales,
                'changed_fields' => array_keys($validated),
            ],
        );
        if ($activates) {
            $this->activity->record(
                $actor,
                AdminUserActivityType::AnnouncementActivated,
                'announcement',
                $announcement->getKey(),
                ['announcement_tone' => $validated['tone'], 'locales' => $savedLocales],
            );
        }
    }

    private function nullable(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
