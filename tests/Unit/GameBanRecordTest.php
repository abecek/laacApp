<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\GameBan\GameBanIdentity;
use App\Domain\GameBan\GameBanRecord;
use PHPUnit\Framework\TestCase;

class GameBanRecordTest extends TestCase
{
    public function test_expiration_matches_nekiro_inclusive_boundary_and_permanent_zero(): void
    {
        $timed = new GameBanRecord('1', 'Reason', 100, 200, '2');
        $permanent = new GameBanRecord('1', 'Reason', 100, 0, '2');
        $this->assertTrue($timed->isActiveAt(199));
        $this->assertTrue($timed->isActiveAt(200));
        $this->assertFalse($timed->isActiveAt(201));
        $this->assertTrue($permanent->isActiveAt(PHP_INT_MAX));
    }

    public function test_fingerprints_bind_row_identity_and_do_not_confuse_case_only_nick_changes(): void
    {
        $this->assertSame((new GameBanIdentity('1', ' Tester ', 'TEST@example.com'))->fingerprint(),
            (new GameBanIdentity('1', 'tester', 'test@example.com'))->fingerprint());
        $one = new GameBanRecord('1', 'Reason', 100, 200, '2');
        $other = new GameBanRecord('1', 'Other reason', 100, 200, '2');
        $this->assertNotSame($one->fingerprint(), $other->fingerprint());
    }
}
