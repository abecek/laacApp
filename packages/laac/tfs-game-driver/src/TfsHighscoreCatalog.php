<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver;

use App\Application\GameCharacter\Data\HighscoreCategoryData;

/** Shared TFS vocabulary, independent from the tables used by any particular engine version. */
final class TfsHighscoreCatalog
{
    /** @return list<HighscoreCategoryData> */
    public function categories(): array
    {
        return array_map(
            static fn (string $key, string $label): HighscoreCategoryData => new HighscoreCategoryData($key, $label),
            ['level', 'magic_level', 'fist', 'club', 'sword', 'axe', 'distance', 'shielding', 'fishing'],
            ['Level', 'Magic Level', 'Fist Fighting', 'Club Fighting', 'Sword Fighting', 'Axe Fighting',
                'Distance Fighting', 'Shielding', 'Fishing'],
        );
    }
}
