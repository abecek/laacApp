<?php

declare(strict_types=1);

namespace App\Filament\Resources\DownloadResources\Pages;

use App\Application\Downloads\DownloadConfiguration;
use App\Domain\Downloads\ReleaseStatus;
use App\Filament\Resources\DownloadResources\DownloadResourceResource;
use App\Models\Downloads\DownloadResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Locked;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class UploadDownloadPackage extends Page
{
    protected static string $resource = DownloadResourceResource::class;

    protected static ?string $title = 'Upload package';

    protected string $view = 'filament.resources.downloads.upload';

    #[Locked]
    public ?int $resourceId = null;

    #[Locked]
    public ?string $releaseId = null;

    /** Select the resource and draft when the upload starts from an existing release. */
    public function mount(): void
    {
        if (request()->has('release')) {
            $releaseId = request()->query('release');
            abort_unless(is_string($releaseId) && request()->has('resource'), 404);
            $this->releaseId = $releaseId;
        }

        $this->authorizeUpload();
        if (request()->has('resource')) {
            $this->resourceId = DownloadResource::query()->findOrFail(request()->integer('resource'))->id;
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('back')->label($this->resourceId === null ? 'Back to downloads' : 'Back to resource')
                ->icon(Heroicon::ArrowLeft)->color('gray')->url($this->getReturnUrl()),
        ];
    }

    protected function getViewData(): array
    {
        $this->authorizeUpload();
        $resource = $this->resourceId === null ? null : DownloadResource::query()->findOrFail($this->resourceId);
        $draft = null;
        if ($this->releaseId !== null) {
            abort_if($resource === null, 404);
            $draft = $resource->releases()->where('status', ReleaseStatus::Draft->value)->findOrFail($this->releaseId);
        }

        return [
            'resource' => $resource,
            'draft' => $draft,
            'previousVersion' => $draft === null
                ? $resource?->releases()->latest()->orderByDesc('id')->value('version')
                : null,
            'returnUrl' => $this->getReturnUrl(),
            'limit' => app(DownloadConfiguration::class)->getMaxFileBytes(),
        ];
    }

    /** Uploading into an existing draft does not grant permission to create versions. */
    private function authorizeUpload(): void
    {
        $allowed = $this->releaseId === null
            ? DownloadResourceResource::canUploadNewVersion()
            : DownloadResourceResource::canUploadToDraft();
        abort_unless($allowed, 403);
    }

    private function getReturnUrl(): string
    {
        return $this->resourceId === null
            ? DownloadResourceResource::getUrl()
            : DownloadResourceResource::getUrl('view', ['record' => $this->resourceId]);
    }
}
