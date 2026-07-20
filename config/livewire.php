<?php

declare(strict_types=1);

return [
    // Keep Livewire's payload guards while allowing legitimate nested Tiptap documents from the shared RichEditor.
    'payload' => [
        'max_size' => 1_024 * 1_024,
        'max_nesting_depth' => (int) env('LIVEWIRE_MAX_NESTING_DEPTH', 20),
        'max_calls' => 50,
        'max_components' => 200,
    ],
];
