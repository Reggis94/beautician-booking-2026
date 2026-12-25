<?php

namespace App\Tests\ProAuth\Infrastructure\Dao;

use App\ProAuth\Application\Exception\RegistrationBusyException;
use App\ProAuth\Infrastructure\Dao\ProRegistrationDao;
use App\Tests\DatabaseTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class RegistrationWindowTest extends DatabaseTestCase
{
    /** Risk covered: contention after admission bypasses the retryable registration failure path. */
    #[Test]
    #[DataProvider('registrationTableWaits')]
    public function table_lock_timeouts_are_reported_as_registration_busy(string $operation, string $lockMode): void
    {
        $holder = $this->openOtherConnection();
        $holder->beginTransaction();
        $holder->executeStatement('LOCK TABLE pro IN ' . $lockMode . ' MODE');

        $dao = new ProRegistrationDao($this->connection);
        $dao->beginTransaction();
        $dao->lockGlobalRegistration();
        $dao->lockEmailForRegistration('table-lock@example.invalid');

        try {
            if ($operation === 'email') {
                $dao->isEmailTaken('table-lock@example.invalid');
            } elseif ($operation === 'counts') {
                $dao->countRegistrationsWithinWindows(3600, 86400, $dao->currentRegistrationTime());
            } else {
                $dao->createUnconfirmedPro('table-lock@example.invalid', 'QA', 'Lock', 'table-lock-token');
            }

            self::fail('The table lock did not block the registration query.');
        } catch (RegistrationBusyException $exception) {
            self::assertSame('55P03', $exception->getPrevious()->getSQLState());
        } finally {
            $dao->rollBack();
            $holder->rollBack();
        }

        self::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM pro'));
    }

    public static function registrationTableWaits(): array
    {
        return [
            'email lookup' => ['email', 'ACCESS EXCLUSIVE'],
            'registration counts' => ['counts', 'ACCESS EXCLUSIVE'],
            'account insertion' => ['insert', 'SHARE'],
        ];
    }

    #[Test]
    public function rolled_back_registrations_do_not_count(): void
    {
        $dao = new ProRegistrationDao($this->connection);
        $dao->beginTransaction();
        $dao->lockGlobalRegistration();
        $dao->createUnconfirmedPro('rollback@example.com', 'Alice', 'Martin', 'rollback-token');
        $dao->rollBack();

        self::assertSame(
            ['hourly' => 0, 'daily' => 0],
            $dao->countRegistrationsWithinWindows(3600, 86400, $dao->currentRegistrationTime())
        );
    }

    #[Test]
    public function global_registration_lock_serializes_different_accounts(): void
    {
        $dao = new ProRegistrationDao($this->connection);
        $other = $this->openOtherConnection();
        $otherDao = new ProRegistrationDao($other);
        $dao->beginTransaction();
        $dao->lockGlobalRegistration();
        $originalTimeout = $other->fetchOne('SHOW lock_timeout');
        $otherDao->beginTransaction();

        $startedAt = microtime(true);
        try {
            $otherDao->lockGlobalRegistration();
            self::fail('The second registration bypassed the global lock.');
        } catch (RegistrationBusyException $exception) {
            self::assertSame('55P03', $exception->getPrevious()->getSQLState());
            self::assertGreaterThanOrEqual(4.5, microtime(true) - $startedAt);
            self::assertLessThan(8, microtime(true) - $startedAt);
        }
        $otherDao->rollBack();
        self::assertSame($originalTimeout, $other->fetchOne('SHOW lock_timeout'));
        $dao->commit();

        $otherDao->beginTransaction();
        $otherDao->lockGlobalRegistration();
        self::assertSame(
            ['hourly' => 0, 'daily' => 0],
            $otherDao->countRegistrationsWithinWindows(3600, 86400, $otherDao->currentRegistrationTime())
        );
    }

    #[Test]
    public function original_creation_times_count_all_states_in_open_lower_closed_upper_windows(): void
    {
        // Historical fixtures have no tokens or onboarding data; confirmation/deletion cannot restore capacity.
        $this->connection->executeStatement(
            "INSERT INTO pro (email, created_at, confirmed_at, deleted_at) VALUES
             ('incomplete@example.com', '2026-01-15 11:30:00+00', NULL, NULL),
             ('confirmed@example.com', '2026-01-15 12:00:00+00', '2026-01-15 12:00:00+00', NULL),
             ('deleted@example.com', '2026-01-15 11:00:00.000001+00', NULL, '2026-01-15 11:40:00+00'),
             ('hour-boundary@example.com', '2026-01-15 11:00:00+00', NULL, NULL),
             ('day-inside@example.com', '2026-01-14 12:00:00.000001+00', NULL, NULL),
             ('day-boundary@example.com', '2026-01-14 12:00:00+00', NULL, NULL),
             ('future@example.com', '2026-01-15 12:00:00.000001+00', NULL, NULL)"
        );
        $dao = new ProRegistrationDao($this->connection);
        $this->connection->executeStatement("SET TIME ZONE 'Pacific/Auckland'");

        self::assertSame(
            ['hourly' => 3, 'daily' => 5],
            $dao->countRegistrationsWithinWindows(3600, 86400, '2026-01-15 12:00:00+00')
        );
        $this->connection->executeStatement('UPDATE pro SET confirmed_at = NOW(), deleted_at = NOW()');
        self::assertSame(
            ['hourly' => 3, 'daily' => 5],
            $dao->countRegistrationsWithinWindows(3600, 86400, '2026-01-15 12:00:00+00')
        );
        self::assertSame(
            ['hourly' => 0, 'daily' => 0],
            $dao->countRegistrationsWithinWindows(3600, 86400, '2026-01-16 12:00:01+00')
        );
    }
}
