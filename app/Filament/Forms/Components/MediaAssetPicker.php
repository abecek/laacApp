<?php

declare(strict_types=1);

namespace App\Filament\Forms\Components;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Content\MediaAssetPickerCatalog;
use App\Domain\Auth\AdminPermissionKey;
use Filament\Forms\Components\Field;
use Filament\Support\Components\Attributes\ExposedLivewireMethod;
use Livewire\Attributes\Renderless;

final class MediaAssetPicker extends Field
{
    protected string $view = 'filament.forms.components.media-asset-picker';

    private ?string $dialogComponentKey = null;

    private bool $usesDialog = false;

    /** Use the picker as a standalone field with the library grid in a modal. */
    public function inDialog(?string $componentKey = null): self
    {
        $this->usesDialog = true;
        $this->dialogComponentKey = $componentKey;

        return $this;
    }

    public function getDialogComponentKey(): ?string
    {
        return $this->usesDialog ? ($this->dialogComponentKey ?? $this->getKey()) : null;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->key(fn (): string => 'media-asset-picker::'.$this->getStatePath(), isInheritable: false);
    }

    #[ExposedLivewireMethod]
    #[Renderless]
    public function loadAssets(string $search = '', string $album = 'all', int $page = 1): array
    {
        abort_unless(
            app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::ContentMediaView),
            403,
        );

        return app(MediaAssetPickerCatalog::class)->search($search, $album, $page);
    }

    #[ExposedLivewireMethod]
    #[Renderless]
    public function loadSelectedAsset(?string $uuid): ?array
    {
        abort_unless(
            app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::ContentMediaView),
            403,
        );

        return filled($uuid) ? app(MediaAssetPickerCatalog::class)->find($uuid) : null;
    }

    /** @return array<string, string> */
    public function getAlbumOptions(): array
    {
        return app(MediaAssetPickerCatalog::class)->albums();
    }
}
