<?php

namespace App\ProAuth\Application\Throttling;

use App\ProAuth\Application\Dao\LoginTokenDaoInterface;
use App\Shared\Application\RateLimiting\SlidingWindowRateLimit;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Whether a beautician may receive a new login link: every per-account and global sliding window must have capacity.
 * The 60-second cooldown is the per-account window that accepts a single request.
 *
 * A window has capacity again as soon as enough accepted requests leave it: there is no separate block duration.
 */
final class LoginLinkRateLimit
{
    /**
     * @param array<int, int> $accountMaximums Maximum accepted requests of one beautician, by window in seconds.
     * @param array<int, int> $globalMaximums  Maximum accepted requests of all beauticians, by window in seconds.
     */
    public function __construct(
        private readonly LoginTokenDaoInterface $loginTokenDao,
        private readonly SlidingWindowRateLimit $rateLimit,
        #[Autowire('%pro_auth.login_link_account_maximums%')]
        private readonly array $accountMaximums,
        #[Autowire('%pro_auth.login_link_global_maximums%')]
        private readonly array $globalMaximums
    ) {
    }

    public function isAllowed(int $proId, string $atUtc): bool
    {
        foreach ($this->accountMaximums as $seconds => $maximum) {
            $createdCount = $this->loginTokenDao->countTokensCreatedForProWithinWindow($proId, $seconds, $atUtc);

            if ($this->rateLimit->isReached($createdCount, $maximum)) {
                return false;
            }
        }

        foreach ($this->globalMaximums as $seconds => $maximum) {
            $createdCount = $this->loginTokenDao->countTokensCreatedForAllProsWithinWindow($seconds, $atUtc);

            if ($this->rateLimit->isReached($createdCount, $maximum)) {
                return false;
            }
        }

        return true;
    }
}
