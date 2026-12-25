<?php

namespace App\ProAuth\Application\Throttling;

use App\Shared\Application\RateLimiting\SlidingWindowRateLimit;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class RegistrationRateLimit
{
    public function __construct(
        private readonly SlidingWindowRateLimit $rateLimit,
        #[Autowire('%pro_auth.registration_hourly_maximum%')]
        private readonly int $hourlyMaximum,
        #[Autowire('%pro_auth.registration_daily_maximum%')]
        private readonly int $dailyMaximum,
        #[Autowire('%pro_auth.registration_hourly_window_seconds%')]
        public readonly int $hourlyWindowSeconds,
        #[Autowire('%pro_auth.registration_daily_window_seconds%')]
        public readonly int $dailyWindowSeconds
    ) {
    }

    public function isAllowed(int $hourlyCount, int $dailyCount): bool
    {
        return !$this->rateLimit->isReached($hourlyCount, $this->hourlyMaximum)
            && !$this->rateLimit->isReached($dailyCount, $this->dailyMaximum);
    }
}
