<?php

namespace App\Tests\ProAuth\Application\Throttling;

use App\ProAuth\Application\Throttling\RegistrationRateLimit;
use App\Shared\Application\RateLimiting\SlidingWindowRateLimit;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RegistrationRateLimitTest extends TestCase
{
    #[Test]
    public function registration_requires_capacity_in_both_windows(): void
    {
        $policy = new RegistrationRateLimit(new SlidingWindowRateLimit(), 30, 60, 3600, 86400);

        self::assertTrue($policy->isAllowed(29, 59));
        self::assertFalse($policy->isAllowed(30, 59));
        self::assertFalse($policy->isAllowed(0, 60));
    }
}
