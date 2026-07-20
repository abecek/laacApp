<?php

declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

class LivewirePayloadConfigurationTest extends TestCase
{
    public function test_rich_editor_depth_is_supported_without_disabling_other_payload_guards(): void
    {
        $this->assertSame(20, config('livewire.payload.max_nesting_depth'));
        $this->assertSame(1_048_576, config('livewire.payload.max_size'));
        $this->assertSame(50, config('livewire.payload.max_calls'));
        $this->assertSame(200, config('livewire.payload.max_components'));
    }
}
