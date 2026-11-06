<?php

declare(strict_types=1);

namespace Tests\Unit;

use Laac\TfsGameDriver\Contracts\TfsCharacterSchemaProfileInterface;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroTfsCharacterSchemaProfile;
use PHPUnit\Framework\TestCase;

class NekiroTfsCharacterSchemaProfileTest extends TestCase
{
    public function test_profile_owns_the_verified_nekiro_character_columns_and_value_semantics(): void
    {
        $profile = new NekiroTfsCharacterSchemaProfile;

        $this->assertInstanceOf(TfsCharacterSchemaProfileInterface::class, $profile);
        $this->assertSame($profile->requiredColumns(), $profile->readColumns());
        $this->assertContains('group_id', $profile->requiredColumns());
        $this->assertContains('hide_char', $profile->requiredColumns());
        $this->assertTrue($profile->isVisible((object) [
            'deleted' => 0,
            'deletion' => 0,
            'hide_char' => 0,
        ]));
        $this->assertFalse($profile->isVisible((object) [
            'deleted' => 0,
            'deletion' => 0,
            'hide_char' => 1,
        ]));
        $this->assertFalse($profile->isPrivileged(3));
        $this->assertTrue($profile->isPrivileged(4));
        $this->assertSame('female', $profile->sexKey(0));
        $this->assertSame('male', $profile->sexKey(1));
        $this->assertSame('unknown', $profile->sexKey(2));
    }
}
