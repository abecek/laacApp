<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class ConfirmationDialogTest extends TestCase
{
    public function test_confirmation_dialog_accepts_non_guild_content_and_callbacks(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-forms.confirmation-dialog model="confirmingRename" :open="true"
                close-action="cancelRename" submit-action="rename" title-id="rename-title">
                <x-slot:title>Rename profile</x-slot:title>
                <x-slot:confirmLabel>Rename</x-slot:confirmLabel>
                <p>Confirm a completely unrelated action.</p>
            </x-forms.confirmation-dialog>
            BLADE);
        $this->assertStringContainsString('wire:submit="rename"', $html);
        $this->assertStringContainsString('wire:click="cancelRename"', $html);
        $this->assertStringContainsString('aria-labelledby="rename-title"', $html);
        $this->assertStringContainsString('Confirm a completely unrelated action.', $html);
        $this->assertStringNotContainsString('wire:confirm', $html);
    }
}
