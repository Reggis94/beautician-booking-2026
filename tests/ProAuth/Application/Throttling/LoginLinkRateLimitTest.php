<?php

namespace App\Tests\ProAuth\Application\Throttling;

use App\ProAuth\Application\Exception\LoginLinkBusyException;
use App\ProAuth\Application\Throttling\LoginLinkRateLimit;
use App\ProAuth\Infrastructure\Dao\LoginTokenDao;
use App\Shared\Application\RateLimiting\SlidingWindowRateLimit;
use App\Tests\DatabaseTestCase;
use Doctrine\DBAL\ParameterType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * Login link rate limit requirements (#67). These scenarios document the business contract, so the numbers are written
 * out on purpose. Past requests are dated from one fixed instant, so every boundary is exact.
 */
final class LoginLinkRateLimitTest extends DatabaseTestCase
{
    private const NOW = '2026-01-15 12:00:00+00';

    private LoginTokenDao $loginTokenDao;
    private int $proId;
    private int $otherProId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->loginTokenDao = new LoginTokenDao($this->connection);
        $this->proId = $this->insertPro('alice@example.com');
        $this->otherProId = $this->insertPro('zoe@example.com');
    }

    #[Test]
    public function another_request_is_refused_after_59_seconds_and_accepted_after_60(): void
    {
        $this->givenRequests($this->proId, 1, 59);
        self::assertFalse($this->isAllowed($this->proId));

        $this->connection->executeStatement('DELETE FROM pro_login_token');
        $this->givenRequests($this->proId, 1, 60);
        self::assertTrue($this->isAllowed($this->proId));
    }

    /**
     * The most recent requests are at the given age, so shorter windows are empty and only one limit is tested.
     */
    #[Test]
    #[DataProvider('accountLimits')]
    public function the_request_reaching_an_account_limit_is_accepted_and_the_next_one_refused(
        int $maximum,
        int $windowSeconds,
        int $requestAgeSeconds
    ): void {
        $this->givenRequests($this->proId, $maximum - 1, $requestAgeSeconds);
        self::assertTrue($this->isAllowed($this->proId));

        $this->givenRequests($this->proId, 1, $windowSeconds - 1);
        self::assertFalse($this->isAllowed($this->proId));
        self::assertTrue($this->isAllowed($this->otherProId), 'An account limit must not affect another account.');

        // The oldest request leaves the window: capacity is back at once, without a separate block duration.
        $this->connection->executeStatement(
            "UPDATE pro_login_token SET created_at = created_at - INTERVAL '1 second'
              WHERE id = (SELECT id FROM pro_login_token ORDER BY created_at LIMIT 1)"
        );
        self::assertTrue($this->isAllowed($this->proId));
    }

    /**
     * @return array<string, array{int, int, int}>
     */
    public static function accountLimits(): array
    {
        return [
            '24 requests per hour' => [24, 3600, 60],
            '60 requests per 5 hours' => [60, 18000, 3600],
            '120 requests per 24 hours' => [120, 86400, 18000],
        ];
    }

    #[Test]
    public function the_1200th_request_in_24_hours_is_accepted_and_the_next_one_refused_for_every_account(): void
    {
        // Spread over many accounts, so that no account limit is involved.
        for ($account = 1; $account <= 11; $account++) {
            $this->givenRequests($this->insertPro('pro' . $account . '@example.com'), 109, 18000);
        }
        self::assertTrue($this->isAllowed($this->proId));

        $this->givenRequests($this->otherProId, 1, 86399);
        self::assertFalse($this->isAllowed($this->proId));

        $this->connection->executeStatement(
            "UPDATE pro_login_token SET created_at = created_at - INTERVAL '1 second' WHERE pro_id = :pro_id",
            ['pro_id' => $this->otherProId],
            ['pro_id' => ParameterType::INTEGER]
        );
        self::assertTrue($this->isAllowed($this->proId));
    }

    /** Risk covered: two accounts asking at the same time both take the last global slot. */
    #[Test]
    public function concurrent_requests_of_different_accounts_are_handled_one_after_the_other(): void
    {
        $otherDao = new LoginTokenDao($this->openOtherConnection());
        $this->loginTokenDao->beginTransaction();
        $this->loginTokenDao->lockLoginLinkRequests();
        $this->loginTokenDao->create($this->proId, str_repeat('a', 64), $this->loginTokenDao->currentTime());

        $otherDao->beginTransaction();
        try {
            $otherDao->lockLoginLinkRequests();
            self::fail('The second request did not wait for the first one.');
        } catch (LoginLinkBusyException) {
            $otherDao->rollBack();
        }

        $this->loginTokenDao->commit();
        $otherDao->beginTransaction();
        $otherDao->lockLoginLinkRequests();
        self::assertSame(1, $otherDao->countTokensCreatedForAllProsWithinWindow(86400, $otherDao->currentTime()));
    }

    private function isAllowed(int $proId): bool
    {
        $rateLimit = new LoginLinkRateLimit(
            $this->loginTokenDao,
            new SlidingWindowRateLimit(),
            [60 => 1, 3600 => 24, 18000 => 60, 86400 => 120],
            [86400 => 1200]
        );

        return $rateLimit->isAllowed($proId, self::NOW);
    }

    private function insertPro(string $email): int
    {
        return (int) $this->connection->fetchOne(
            'INSERT INTO pro (email, confirmed_at) VALUES (:email, NOW()) RETURNING id',
            ['email' => $email]
        );
    }

    private function givenRequests(int $proId, int $count, int $secondsAgo): void
    {
        $this->connection->executeStatement(
            "INSERT INTO pro_login_token (pro_id, token_hash, created_at)
             SELECT :pro_id, encode(sha256(gen_random_uuid()::text::bytea), 'hex'),
                    CAST(:now AS timestamptz) - make_interval(secs => :seconds_ago)
               FROM generate_series(1, :count)",
            ['pro_id' => $proId, 'now' => self::NOW, 'seconds_ago' => $secondsAgo, 'count' => $count],
            [
                'pro_id' => ParameterType::INTEGER,
                'now' => ParameterType::STRING,
                'seconds_ago' => ParameterType::INTEGER,
                'count' => ParameterType::INTEGER,
            ]
        );
    }
}
