<?php

declare(strict_types=1);

namespace App\Livewire\Public\GameCharacter;

use App\Application\GameCharacter\Deaths\ReadPublicCharacterDeaths;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

final class CharacterDeaths extends Component
{
    use WithPagination;

    private ReadPublicCharacterDeaths $history;

    public function boot(ReadPublicCharacterDeaths $history): void
    {
        $this->history = $history;
    }

    public function render(): View
    {
        return view('livewire.public.game-character.character-deaths', [
            'deaths' => $this->history->page($this->getPage()),
        ]);
    }
}
