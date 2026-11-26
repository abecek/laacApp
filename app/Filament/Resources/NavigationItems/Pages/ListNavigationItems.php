<?php

declare(strict_types=1);

namespace App\Filament\Resources\NavigationItems\Pages;

use App\Application\Content\NavigationItemEditor;
use App\Filament\Resources\NavigationItems\NavigationItemResource;
use App\Filament\Resources\NavigationSections\NavigationSectionResource;
use App\Models\AdminUser;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/** @SuppressWarnings("PHPMD.StaticAccess") */
class ListNavigationItems extends ListRecords
{
    protected static string $resource = NavigationItemResource::class;

    /** @return array<string, Tab> */
    public function getTabs(): array
    {
        return collect(config('navigation.menus', []))->map(fn (string $label, string $key): Tab => Tab::make($label)
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereRelation('menu', 'key', $key)))->all();
    }

    public function updatedActiveTab(): void
    {
        $this->resetTableFiltersForm();
        $this->isTableReordering = false;
        parent::updatedActiveTab();
    }

    public function hasOrderingScope(): bool
    {
        return filled($this->getTableFilterState('ordering_scope')['value'] ?? null);
    }

    /**
     * @param  array<int|string>  $order
     *
     * @SuppressWarnings("PHPMD.UnusedFormalParameter") Filament passes an optional dragged record key.
     */
    public function reorderTable(array $order, int|string|null $draggedRecordKey = null): void
    {
        abort_unless(NavigationItemResource::canCreate(), 403);
        $actor = Filament::auth()->user();
        abort_unless($actor instanceof AdminUser, 403);
        $scope = (string) ($this->getTableFilterState('ordering_scope')['value'] ?? '');
        try {
            app(NavigationItemEditor::class)->reorder($actor, $scope, $order);
        } catch (ValidationException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('preview')->label('Preview navigation')->url(NavigationItemResource::getUrl('preview')),
            Action::make('sections')->label('Sections & panels')->url(NavigationSectionResource::getUrl()),
            CreateAction::make()->label('Add link')->url(fn (): string => NavigationItemResource::getUrl('create', [
                'region' => $this->activeTab,
            ])),
        ];
    }
}
