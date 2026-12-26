<?php

namespace App\Tests\Shared\Application\RateLimiting;

use App\Shared\Application\RateLimiting\SlidingWindowRateLimit;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SlidingWindowRateLimitTest extends TestCase
{
    #[Test]
    public function capacity_is_exhausted_at_the_maximum_and_above(): void
    {
        $limit = new SlidingWindowRateLimit();

        foreach ([30, 60] as $maximum) {
            self::assertFalse($limit->isReached(0, $maximum));
            self::assertFalse($limit->isReached($maximum - 1, $maximum));
            self::assertTrue($limit->isReached($maximum, $maximum));
            self::assertTrue($limit->isReached($maximum + 1, $maximum));
        }
    }
}
