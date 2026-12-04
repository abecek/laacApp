<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameCharacters\Tables;

use App\Application\GameCharacter\Admin\ListAdminGameCharacters;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Filters\BaseFilter;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Illuminate\Database\Eloquent\Builder;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class GameCharacterFilters
{
    /** @return list<BaseFilter> Global-list filters; the user-specific relation keeps its narrower existing filters. */
    public static function make(): array
    {
        return [
            SelectFilter::make('vocation_name')->label('Vocation name')->searchable()
                ->options(fn (): array => app(ListAdminGameCharacters::class)->vocationOptions()),
            Filter::make('level')->schema([
                TextInput::make('minimum')->label('Minimum level')->numeric()->minValue(0)->maxValue(4_294_967_295),
                TextInput::make('maximum')->label('Maximum level')->numeric()->minValue(0)->maxValue(4_294_967_295),
            ])->query(fn (Builder $query, array $data): Builder => app(ListAdminGameCharacters::class)
                ->inLevelRange($query, $data['minimum'] ?? null, $data['maximum'] ?? null))
                ->indicateUsing(fn (array $data): array => array_filter([
                    is_scalar($data['minimum'] ?? null) && $data['minimum'] !== ''
                        ? 'Level from: '.$data['minimum'] : null,
                    is_scalar($data['maximum'] ?? null) && $data['maximum'] !== ''
                        ? 'Level to: '.$data['maximum'] : null,
                ])),
            Filter::make('public_user')->label('Public User')->schema([
                Select::make('owner')->label('Public User')->searchable()
                    ->options(['unlinked' => 'No linked user'])->searchPrompt('Search nickname or user ID')
                    ->getSearchResultsUsing(fn (string $search): array => app(ListAdminGameCharacters::class)
                        ->searchOwners($search))
                    ->getOptionLabelUsing(fn (mixed $value): ?string => app(ListAdminGameCharacters::class)
                        ->ownerLabel($value)),
            ])->query(fn (Builder $query, array $data): Builder => app(ListAdminGameCharacters::class)
                ->forOwner($query, $data['owner'] ?? null))
                ->indicateUsing(function (array $data): ?string {
                    $label = app(ListAdminGameCharacters::class)->ownerLabel($data['owner'] ?? null);

                    return $label === null ? null : 'Public User: '.$label;
                }),
            TernaryFilter::make('privileged')->label('Protected character'),
            TernaryFilter::make('public_visible')->label('Public visibility'),
        ];
    }
}
