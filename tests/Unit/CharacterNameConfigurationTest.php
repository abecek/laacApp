<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Application\GameCharacter\Naming\CharacterNameConfiguration;
use Illuminate\Config\Repository;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class CharacterNameConfigurationTest extends TestCase
{
    public function test_invalid_lengths_fail_closed_instead_of_generating_a_permissive_pattern(): void
    {
        foreach ([[0, 29], [4, 0], [30, 29], [4, 256], ['wrong', 29], [1, 2]] as [$minimum, $maximum]) {
            $rules = new CharacterNameConfiguration(new Repository(['game-character-creation' => [
                'name_minimum_letters' => $minimum, 'name_maximum_length' => $maximum,
            ]]));
            try {
                $rules->constraints();
                $this->fail('Expected invalid name configuration rejection.');
            } catch (InvalidArgumentException $exception) {
                $this->assertNotEmpty($exception->getMessage());
            }
        }
    }

    public function test_normalization_removes_only_ordinary_edge_spaces(): void
    {
        $rules = new CharacterNameConfiguration(new Repository);
        $this->assertSame('Sir Aldor', $rules->normalize('  Sir Aldor  '));
        $this->assertSame('Sir  Aldor', $rules->normalize(' Sir  Aldor '));
        $this->assertSame("\tSir Aldor\n", $rules->normalize("\tSir Aldor\n"));
    }

    public function test_fragments_are_literals_and_malformed_lists_are_rejected(): void
    {
        $config = new Repository(['game-character-creation' => [
            'name_forbidden_fragments' => ['GoD', 'Senior Tutor'],
        ]]);
        $rules = new CharacterNameConfiguration($config);
        $this->assertTrue($rules->isForbidden('A Godlike Knight'));
        $this->assertTrue($rules->isForbidden('SENIOR TUTOR Piotr'));
        $this->assertFalse($rules->isForbidden('Sir Aldor'));
        foreach (['god', [''], ['go.*d'], [123], [' god'], array_fill(0, 101, 'god')] as $value) {
            $config->set('game-character-creation.name_forbidden_fragments', $value);
            try {
                $rules->isForbidden('Piotr');
                $this->fail('Expected invalid fragment configuration rejection.');
            } catch (InvalidArgumentException $exception) {
                $this->assertNotEmpty($exception->getMessage());
            }
        }
    }
}
