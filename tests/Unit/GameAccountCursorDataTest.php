<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\GameAccount\GameAccountCursorData;
use InvalidArgumentException;
use Tests\TestCase;

class GameAccountCursorDataTest extends TestCase
{
    public function test_cursor_keeps_a_bounded_opaque_value(): void
    {
        $cursor = new GameAccountCursorData('4821');

        $this->assertSame('4821', $cursor->value);
    }

    public function test_cursor_accepts_the_maximum_documented_length(): void
    {
        $cursor = new GameAccountCursorData(str_repeat('a', GameAccountCursorData::MAX_LENGTH));

        $this->assertSame(GameAccountCursorData::MAX_LENGTH, mb_strlen($cursor->value));
    }

    public function test_cursor_rejects_an_empty_value(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new GameAccountCursorData('');
    }

    public function test_cursor_rejects_unbounded_driver_state(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new GameAccountCursorData(str_repeat('a', GameAccountCursorData::MAX_LENGTH + 1));
    }
}
