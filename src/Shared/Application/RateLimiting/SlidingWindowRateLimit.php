<?php

namespace App\Shared\Application\RateLimiting;

final class SlidingWindowRateLimit
{
    public function isReached(int $count, int $maximum): bool
    {
        return $count >= $maximum;
    }
}
