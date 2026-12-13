<?php

declare(strict_types=1);

namespace IndianOpinion\NewsApiPull\Tests\Unit;

use IndianOpinion\NewsApiPull\Lock;
use IndianOpinion\NewsApiPull\Tests\TestCase;

/**
 * The run lock: one holder at a time, atomic take-over, owner-only release.
 */
final class LockTest extends TestCase
{
    private function lock(): Lock
    {
        return new Lock($this->clock);
    }

    public function testOnlyOneFreshTakerWins(): void
    {
        $a = $this->lock();
        $b = $this->lock();
        self::assertTrue($a->acquire());
        self::assertFalse($b->acquire());
        $a->release();
        self::assertTrue($b->acquire());
    }

    public function testFreshTakeIsOneInsertIgnoreNotAddOption(): void
    {
        self::assertTrue($this->lock()->acquire());
        $inserts = array_values(array_filter($GLOBALS['wpdb']->queries, static fn (string $q): bool => str_starts_with($q, 'INSERT IGNORE INTO wp_options')));
        self::assertCount(1, $inserts);
    }

    public function testAHolderWhoseLockWasTakenOverCannotReleaseTheNewHolder(): void
    {
        $a = $this->lock();
        self::assertTrue($a->acquire());
        // A overruns its TTL.
        $this->clock->now = self::NOW + 3600;
        $b = $this->lock();
        self::assertTrue($b->acquire(), 'B takes over the expired lock');
        $a->release();
        self::assertNotFalse(get_option(Lock::OPTION), 'A must not delete B\'s lock');
        self::assertFalse($this->lock()->acquire(), 'C is refused while B holds');
        $b->release();
        self::assertFalse(get_option(Lock::OPTION));
    }

    public function testOfTwoTakersOfAnExpiredLockOnlyOneWins(): void
    {
        update_option(Lock::OPTION, (string) (self::NOW - 1));
        $b = $this->lock();
        $c = $this->lock();
        $cWon = null;
        // C runs completely between B's read of the expired value (statement
        // 2) and B's take-over update (statement 3).
        $step = 0;
        $arm = function () use (&$arm, &$step, &$cWon, $c): void {
            $step++;
            if ($step < 3) {
                $GLOBALS['wpdb']->beforeOptionQuery = $arm;
                return;
            }
            $cWon = $c->acquire();
        };
        $GLOBALS['wpdb']->beforeOptionQuery = $arm;
        $bWon = $b->acquire();
        self::assertTrue($cWon);
        self::assertFalse($bWon);
    }

    public function testALegacyBareExpiryIsHonoured(): void
    {
        add_option(Lock::OPTION, self::NOW + 300);
        self::assertFalse($this->lock()->acquire());
        update_option(Lock::OPTION, self::NOW - 1);
        self::assertTrue($this->lock()->acquire());
    }

    public function testExpiryParsing(): void
    {
        self::assertSame(123, Lock::expiry('123:abcdef'));
        self::assertSame(123, Lock::expiry('123'));
        self::assertSame(0, Lock::expiry('junk'));
    }
}
