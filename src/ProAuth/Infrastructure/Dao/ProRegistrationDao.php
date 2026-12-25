<?php

namespace App\ProAuth\Infrastructure\Dao;

use App\ProAuth\Application\Dao\ProRegistrationDaoInterface;
use App\ProAuth\Application\Exception\RegistrationBusyException;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Types\Types;

final class ProRegistrationDao implements ProRegistrationDaoInterface
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function beginTransaction(): void
    {
        $this->connection->beginTransaction();
    }

    public function commit(): void
    {
        $this->connection->commit();
    }

    public function rollBack(): void
    {
        $this->connection->rollBack();
    }

    public function lockEmailForRegistration(string $email): void
    {
        // An advisory lock, because there is no row to lock before the account exists. PostgreSQL releases it when the
        // transaction ends. Two emails with the same hash would only wait for each other.
        $this->lockRegistration('pro-registration:' . $email);
    }

    public function lockGlobalRegistration(): void
    {
        $this->lockRegistration('pro-registration:global-admission');
    }

    private function lockRegistration(string $lockName): void
    {
        // Applies only to this transaction; it bounds each lock wait, not the lock holder's lifetime.
        $this->connection->executeStatement("SET LOCAL lock_timeout = '5s'");

        try {
            $this->connection->executeStatement(
                'SELECT pg_advisory_xact_lock(hashtextextended(:lock_name, 0))',
                ['lock_name' => $lockName],
                ['lock_name' => Types::STRING]
            );
        } catch (DriverException $exception) {
            $this->throwRegistrationFailure($exception);
        }
    }

    private function throwRegistrationFailure(DriverException $exception): never
    {
        if ($exception->getSQLState() === '55P03') {
            throw new RegistrationBusyException($exception);
        }

        throw $exception;
    }

    public function currentRegistrationTime(): string
    {
        return (string) $this->connection->fetchOne("SELECT clock_timestamp() AT TIME ZONE 'UTC'") . '+00';
    }

    public function countRegistrationsWithinWindows(int $hourlySeconds, int $dailySeconds, string $at): array
    {
        try {
            $counts = $this->connection->fetchAssociative(
                'SELECT COUNT(*) FILTER (
                            WHERE created_at > CAST(:at AS timestamptz) - make_interval(secs => :hourly)
                        ) AS hourly,
                        COUNT(*) FILTER (
                            WHERE created_at > CAST(:at AS timestamptz) - make_interval(secs => :daily)
                        ) AS daily
                   FROM pro
                  WHERE created_at > CAST(:at AS timestamptz) - make_interval(secs => :longest)
                    AND created_at <= CAST(:at AS timestamptz)',
                [
                    'at' => $at,
                    'hourly' => $hourlySeconds,
                    'daily' => $dailySeconds,
                    'longest' => max($hourlySeconds, $dailySeconds),
                ],
                [
                    'at' => Types::STRING,
                    'hourly' => Types::INTEGER,
                    'daily' => Types::INTEGER,
                    'longest' => Types::INTEGER,
                ]
            );

            return ['hourly' => (int) $counts['hourly'], 'daily' => (int) $counts['daily']];
        } catch (DriverException $exception) {
            $this->throwRegistrationFailure($exception);
        }
    }

    public function isEmailTaken(string $email): bool
    {
        try {
            // Same rules as the unique constraints uq_pro_email and uq_pro_active_email_normalized.
            return (bool) $this->connection->fetchOne(
                'SELECT EXISTS (
                    SELECT 1 FROM pro
                     WHERE email = :email
                        OR (LOWER(TRIM(email)) = :email AND deleted_at IS NULL)
                 )',
                ['email' => $email],
                ['email' => Types::STRING]
            );
        } catch (DriverException $exception) {
            $this->throwRegistrationFailure($exception);
        }
    }

    public function createUnconfirmedPro(
        string $email,
        string $firstName,
        string $lastName,
        string $confirmationToken
    ): void {
        try {
            // NOW() is the transaction start, which can predate a wait on the global lock.
            $this->connection->executeStatement(
                'INSERT INTO pro (email, firstname, lastname, confirmation_token, created_at)
                 VALUES (:email, :firstname, :lastname, :confirmation_token, clock_timestamp())',
                [
                    'email' => $email,
                    'firstname' => $firstName,
                    'lastname' => $lastName,
                    'confirmation_token' => $confirmationToken,
                ],
                [
                    'email' => Types::STRING,
                    'firstname' => Types::STRING,
                    'lastname' => Types::STRING,
                    'confirmation_token' => Types::STRING,
                ]
            );
        } catch (DriverException $exception) {
            $this->throwRegistrationFailure($exception);
        }
    }

    public function markConfirmationEmailSent(string $confirmationToken): void
    {
        $this->connection->executeStatement(
            'UPDATE pro
                SET confirmation_token_sent_at = NOW()
              WHERE confirmation_token = :confirmation_token',
            ['confirmation_token' => $confirmationToken],
            ['confirmation_token' => Types::STRING]
        );
    }

    public function lockProByConfirmationToken(string $confirmationToken): void
    {
        $this->connection->executeStatement(
            'SELECT id FROM pro WHERE confirmation_token = :confirmation_token FOR UPDATE',
            ['confirmation_token' => $confirmationToken],
            ['confirmation_token' => Types::STRING]
        );
    }

    public function isConfirmationTokenValid(string $confirmationToken): bool
    {
        return (bool) $this->connection->fetchOne(
            'SELECT EXISTS (
                SELECT 1 FROM pro
                 WHERE confirmation_token = :confirmation_token
                   AND deleted_at IS NULL
             )',
            ['confirmation_token' => $confirmationToken],
            ['confirmation_token' => Types::STRING]
        );
    }

    public function isEmailConfirmedByToken(string $confirmationToken): bool
    {
        return (bool) $this->connection->fetchOne(
            'SELECT EXISTS (
                SELECT 1 FROM pro
                 WHERE confirmation_token = :confirmation_token
                   AND confirmed_at IS NOT NULL
             )',
            ['confirmation_token' => $confirmationToken],
            ['confirmation_token' => Types::STRING]
        );
    }

    public function confirmEmail(string $confirmationToken): void
    {
        $this->connection->executeStatement(
            'UPDATE pro
                SET confirmed_at = NOW()
              WHERE confirmation_token = :confirmation_token',
            ['confirmation_token' => $confirmationToken],
            ['confirmation_token' => Types::STRING]
        );
    }

    public function isEmailConfirmed(int $proId): bool
    {
        return (bool) $this->connection->fetchOne(
            'SELECT EXISTS (
                SELECT 1 FROM pro
                 WHERE id = :pro_id
                   AND confirmed_at IS NOT NULL
                   AND deleted_at IS NULL
             )',
            ['pro_id' => $proId],
            ['pro_id' => Types::INTEGER]
        );
    }
}
