<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Domain\GameAccount\GameAccountReconstructionConflict;
use App\Filament\Tables\Columns\ReasonColumn;
use App\Models\GameBan\GameAccountBan;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReasonColumnTest extends TestCase
{
    #[DataProvider('reasonValues')]
    public function test_previews_and_tooltips_use_full_plain_text_without_mutating_state(
        ?string $reason,
        bool $truncated,
    ): void {
        $record = new GameAccountBan(['reason' => $reason]);
        $column = $this->column('reason')->record($record)->state($reason);
        $this->assertSame(50, $column->getCharacterLimit());
        $this->assertTrue($column->canWrap());
        $this->assertSame($reason === '' ? null : $reason, $column->getState());
        $this->assertSame($reason, $record->getAttribute('reason'));
        $this->assertSame($truncated ? $reason : null, $column->getTooltip());
        $this->assertSame($reason === null ? null : Str::limit($reason, 50), $column->formatState($reason));
        $this->assertFalse($column->isHtml());
    }

    /** @return array<string, array{?string, bool}> */
    public static function reasonValues(): array
    {
        return [
            'missing' => [null, false], 'empty' => ['', false], 'short' => ['A short reason.', false],
            'exact boundary' => [str_repeat('a', 50), false],
            'above boundary' => [str_repeat('a', 51), true],
            'maximum length' => [str_repeat('x', 255), true],
            'polish' => [str_repeat('Zażółć gęślą jaźń. ', 6), true],
            'wide unicode' => [str_repeat('界', 40), true],
            'multiline' => [str_repeat("Repeated reason.\n", 8), true],
            'html payload' => ['<script>alert("unsafe")</script>'.str_repeat('x', 80), true],
        ];
    }

    public function test_conflict_enum_keeps_its_existing_value_and_badge_behavior(): void
    {
        $column = $this->column('conflict_reason')->badge()
            ->record(new GameAccountBan)
            ->state(GameAccountReconstructionConflict::DuplicateEmail);
        $this->assertSame('duplicate_email', $column->formatState($column->getState()));
        $this->assertNull($column->getTooltip());
        $this->assertTrue($column->isBadge());
    }

    /** Mount the column to a minimal table without querying or modifying a database. */
    private function column(string $name): ReasonColumn
    {
        $livewire = Mockery::mock(HasTable::class);
        $livewire->shouldReceive('getTableRecordKey')->andReturn('');
        assert($livewire instanceof HasTable);

        return ReasonColumn::make($name)->table(Table::make($livewire));
    }
}
