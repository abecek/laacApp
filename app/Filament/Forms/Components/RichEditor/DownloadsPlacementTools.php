<?php

declare(strict_types=1);

namespace App\Filament\Forms\Components\RichEditor;

use App\Application\Downloads\DownloadsContentPlacement;
use App\Application\Downloads\DownloadsPage;
use App\Models\Content\ContentEntry;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\RichEditorTool;
use Filament\Forms\Components\RichEditor\ToolbarButtonGroup;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Js;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class DownloadsPlacementTools
{
    public static function configure(RichEditor $editor): RichEditor
    {
        $placements = [
            'downloadsFullWidth' => ['Full width', DownloadsContentPlacement::MARKER],
            'downloadsOnLeft' => ['Table on the left', DownloadsContentPlacement::LEFT_MARKER],
            'downloadsOnRight' => ['Table on the right', DownloadsContentPlacement::RIGHT_MARKER],
        ];

        return $editor
            ->tools(function (?ContentEntry $record) use ($placements): array {
                if ($record?->system_key !== DownloadsPage::KEY) {
                    return [];
                }

                $tools = [];
                foreach ($placements as $name => [$label, $marker]) {
                    $paragraph = Js::from('<p>'.$marker.'</p>');
                    $handler = <<<JS
                        const editor = \$getEditor();
                        if (editor) {
                            const cursor = editor.state.selection.\$from;
                            const position = cursor.depth > 0 ? cursor.after(1) : cursor.pos;
                            editor.chain().focus().insertContentAt(position, {$paragraph}).run();
                        }
                        JS;
                    $tools[] = RichEditorTool::make($name)
                        ->label($label)
                        ->icon(Heroicon::OutlinedArrowDownTray)
                        ->jsHandler($handler);
                }

                return $tools;
            })
            ->enableToolbarButtons([ToolbarButtonGroup::make('Insert downloads', array_keys($placements))
                ->textualButtons()])
            ->helperText(fn (?ContentEntry $record): ?string => $record?->system_key === DownloadsPage::KEY
                ? 'Move the marker to position the table. A left or right layout pairs it with the next block.'
                : null);
    }
}
