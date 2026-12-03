<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\Indicator;
use Illuminate\Database\Eloquent\Builder;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class ShopTableFilters
{
    /** Match a positive database ID using a bound integer parameter. */
    public static function numericId(string $column, string $label): Filter
    {
        return self::exact(
            $column,
            $label,
            TextInput::make('value')->label($label)->maxLength(19)->inputMode('numeric'),
            fn (string $text): int|false => filter_var($text, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]),
        );
    }

    /** Match the full text saved in the selected column. */
    public static function text(string $column, string $label, int $maxLength): Filter
    {
        return self::exact(
            $column,
            $label,
            TextInput::make('value')->label($label)->maxLength($maxLength),
            fn (string $text): string|false => mb_strlen($text) <= $maxLength ? $text : false,
        );
    }

    /**
     * Build an exact comparison and treat malformed filter state as no match.
     *
     * @param  Closure(string): (int|string|false)  $parse
     */
    private static function exact(string $column, string $label, TextInput $input, Closure $parse): Filter
    {
        return Filter::make($column)->label($label)->schema([$input])
            ->query(function (Builder $query, array $data) use ($column, $parse): Builder {
                $text = self::getText($data['value'] ?? '');
                if ($text === '') {
                    return $query;
                }
                $value = $text === null ? false : $parse($text);

                return $value === false
                    ? $query->whereRaw('1 = 0')
                    : $query->where($query->getModel()->qualifyColumn($column), $value);
            })
            ->indicateUsing(function (array $data) use ($label): ?string {
                $text = self::getText($data['value'] ?? '');

                return filled($text) ? $label.': '.$text : null;
            });
    }

    private static function getText(mixed $value): ?string
    {
        return is_int($value) || is_string($value) ? trim((string) $value) : null;
    }

    /** Filter by inclusive calendar days in the application's UTC timezone. */
    public static function createdAt(): Filter
    {
        $fromLabel = __('From (UTC)');
        $toLabel = __('To (UTC)');

        return Filter::make('created_at')->schema([
            DatePicker::make('from')->label($fromLabel),
            DatePicker::make('to')->label($toLabel),
        ])->columns(['default' => 1, 'sm' => 2])->columnSpanFull()
            ->query(fn (Builder $query, array $data): Builder => $query
                ->when(is_string($data['from'] ?? null) && filled($data['from']),
                    fn (Builder $query): Builder => $query->whereDate('created_at', '>=', $data['from']))
                ->when(is_string($data['to'] ?? null) && filled($data['to']),
                    fn (Builder $query): Builder => $query->whereDate('created_at', '<=', $data['to'])))
            ->indicateUsing(fn (array $data): array => array_filter([
                is_string($data['from'] ?? null) && filled($data['from'])
                    ? Indicator::make($fromLabel.': '.$data['from'])->removeField('from') : null,
                is_string($data['to'] ?? null) && filled($data['to'])
                    ? Indicator::make($toLabel.': '.$data['to'])->removeField('to') : null,
            ]));
    }
}
