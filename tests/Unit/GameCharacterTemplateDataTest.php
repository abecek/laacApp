<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Application\GameDriver\Data\GameCharacterTemplateData;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class GameCharacterTemplateDataTest extends TestCase
{
    #[DataProvider('unsafeImages')]
    public function test_starter_images_reject_remote_executable_and_ambiguous_paths(string $path): void
    {
        $this->expectException(RuntimeException::class);
        new GameCharacterTemplateData('Knight', imgSrc: $path);
    }

    #[DataProvider('unsafeImages')]
    public function test_sex_specific_images_use_the_same_path_safety_rules(string $path): void
    {
        $this->expectException(RuntimeException::class);
        new GameCharacterTemplateData('Knight', imgSrcBySex: ['female' => $path]);
    }

    public function test_image_selection_preserves_legacy_fallback_and_never_uses_the_opposite_sex(): void
    {
        $shared = new GameCharacterTemplateData('Knight', imgSrc: '/images/shared.png');
        $this->assertSame('/images/shared.png', $shared->imageForSex(0));
        $this->assertSame('/images/shared.png', $shared->imageForSex(1));
        $overrides = new GameCharacterTemplateData('Knight', imgSrc: '/images/shared.png',
            imgSrcBySex: ['female' => '/images/female.png']);
        $this->assertSame('/images/female.png', $overrides->imageForSex(0));
        $this->assertSame('/images/shared.png', $overrides->imageForSex(1));
        $single = new GameCharacterTemplateData('Knight', imgSrcBySex: ['female' => '/images/female.png']);
        $this->assertNull($single->imageForSex(1));
        $this->assertNull($single->imageForSex(99));
        $this->assertNull((new GameCharacterTemplateData('Rook'))->imageForSex(0));
    }

    public function test_unknown_sex_metadata_keys_are_rejected(): void
    {
        $this->expectException(RuntimeException::class);
        new GameCharacterTemplateData('Knight', imgSrcBySex: ['other' => '/images/shared.png']);
    }

    public function test_local_public_images_and_optional_plain_descriptions_are_supported(): void
    {
        $paths = ['/images/starters/knight.gif', 'images/outfits/druid.PNG', '/images/sprites/knight.v2.webp'];
        foreach ($paths as $path) {
            $data = new GameCharacterTemplateData('Knight', "Close combat.\nHeavy armor.", $path);
            $this->assertSame($path, $data->imgSrc);
            $this->assertSame("Close combat.\nHeavy armor.", $data->description);
        }
        $this->assertNull((new GameCharacterTemplateData('Rook'))->imgSrc);
    }

    /** @return array<string, array{string}> */
    public static function unsafeImages(): array
    {
        return [
            'remote' => ['https://example.com/outfit.png'],
            'protocol-relative' => ['//example.com/outfit.png'],
            'data' => ['data:image/png;base64,AA=='],
            'javascript' => ['javascript:alert(1)'],
            'traversal' => ['/images/../private/outfit.png'],
            'encoded-traversal' => ['/images/%2e%2e/outfit.png'],
            'backslash' => ['images\\outfit.png'],
            'svg' => ['/images/outfit.svg'],
            'query' => ['/images/outfit.png?remote=1'],
            'fragment' => ['/images/outfit.png#anything'],
            'html' => ['/images/outfit.png" onerror="alert(1)'],
            'empty' => [''],
        ];
    }
}
