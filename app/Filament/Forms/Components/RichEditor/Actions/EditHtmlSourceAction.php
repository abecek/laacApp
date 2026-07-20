<?php

declare(strict_types=1);

namespace App\Filament\Forms\Components\RichEditor\Actions;

use App\Application\Content\ContentHtmlPolicy;
use App\Application\Content\Rules\AllowedContentHtml;
use App\Filament\Forms\Components\RichEditor\RichEditorResolver;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor\RichEditorTool;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Js;

final class EditHtmlSourceAction
{
    public const string NAME = 'editHtmlSource';

    public static function tool(string $locale, string $statePath): RichEditorTool
    {
        return RichEditorTool::make(self::NAME)
            ->label('Edit HTML source')
            ->icon(Heroicon::CodeBracketSquare)
            ->activeStyling(false)
            ->jsHandler(
                '$wire.mountAction('.Js::from(self::NAME)->toHtml().', {'
                .' editorSelection, html: $getEditor()?.getHTML() ?? \'\','
                .' locale: '.Js::from($locale)->toHtml().','
                .' statePath: '.Js::from($statePath)->toHtml()
                .' })',
            );
    }

    public static function make(): Action
    {
        $htmlPolicy = app(ContentHtmlPolicy::class);

        return Action::make(self::NAME)
            ->label('Edit HTML source')
            ->modalHeading('Edit HTML source')
            ->modalDescription(
                'This edits the current Body markup. Unsupported elements, attributes, styles, and URL schemes '
                .'may be normalized by the editor and are removed by the server sanitizer when the entry is saved.',
            )
            ->modalWidth(Width::SevenExtraLarge)
            ->modalSubmitActionLabel('Apply source')
            ->fillForm(fn (array $arguments): array => [
                'html' => is_string($arguments['html'] ?? null) ? $arguments['html'] : '',
            ])
            ->schema([
                Textarea::make('html')
                    ->label('Body HTML')
                    ->rows(28)
                    ->maxLength($htmlPolicy->maxInputLength())
                    ->rule(app(AllowedContentHtml::class))
                    ->extraInputAttributes([
                        'class' => 'laac-content-source-input',
                        'spellcheck' => 'false',
                    ]),
            ])
            ->action(function (array $arguments, array $data, HasSchemas $livewire): void {
                $html = is_string($data['html'] ?? null) ? $data['html'] : '';

                app(RichEditorResolver::class)->resolve($livewire, $arguments)->state($html);
            });
    }
}
