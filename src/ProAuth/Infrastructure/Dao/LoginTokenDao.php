<?php

namespace App\ProAuth\Infrastructure\Dao;

use App\ProAuth\Application\Dao\LoginTokenDaoInterface;
use App\ProAuth\Application\Exception\LoginLinkBusyException;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Types\Types;

final class LoginTokenDao implements LoginTokenDaoInterface
{
    private const LOCK_NOT_AVAILABLE = '55P03';

    public function __construct(private readonly Connection $connection)
    {
    }

    public function findConfirmedProIdByEmail(string $email): ?int
    {
        // Same expression as uq_pro_active_email_normalized, so at most one active account matches.
        $proId = $this->connection->fetchOne(
            'SELECT id FROM pro
              WHERE LOWER(TRIM(email)) = :email
                AND deleted_at IS NULL
                AND confirmed_at IS NOT NULL',
            ['email' => $email],
            ['email' => Types::STRING]
        );

        return $proId !== false ? (int) $proId : null;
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

    public function lockLoginLinkRequests(): void
    {
        // Applies only to this transaction.
        $this->connection->executeStatement("SET LOCAL lock_timeout = '5s'");

        try {
            $this->connection->executeStatement(
                "SELECT pg_advisory_xact_lock(hashtextextended('pro-login-link:global-admission', 0))"
            );
        } catch (DriverException $exception) {
            $this->throwAdmissionFailure($exception);
        }
    }

    public function currentTime(): string
    {
        return (string) $this->connection->fetchOne("SELECT clock_timestamp() AT TIME ZONE 'UTC'") . '+00';
    }

    public function countTokensCreatedForProWithinWindow(int $proId, int $windowSeconds, string $atUtc): int
    {
        try {
            return (int) $this->connection->fetchOne(
                'SELECT COUNT(*) FROM pro_login_token
                  WHERE pro_id = :pro_id
                    AND created_at > CAST(:at AS timestamptz) - make_interval(secs => :seconds)
                    AND created_at <= CAST(:at AS timestamptz)',
                ['pro_id' => $proId, 'seconds' => $windowSeconds, 'at' => $atUtc],
                ['pro_id' => Types::INTEGER, 'seconds' => Types::INTEGER, 'at' => Types::STRING]
            );
        } catch (DriverException $exception) {
            $this->throwAdmissionFailure($exception);
        }
    }

    public function countTokensCreatedForAllProsWithinWindow(int $windowSeconds, string $atUtc): int
    {
        try {
            return (int) $this->connection->fetchOne(
                'SELECT COUNT(*) FROM pro_login_token
                  WHERE created_at > CAST(:at AS timestamptz) - make_interval(secs => :seconds)
                    AND created_at <= CAST(:at AS timestamptz)',
                ['seconds' => $windowSeconds, 'at' => $atUtc],
                ['seconds' => Types::INTEGER, 'at' => Types::STRING]
            );
        } catch (DriverException $exception) {
            $this->throwAdmissionFailure($exception);
        }
    }

    public function create(int $proId, string $tokenHash, string $atUtc): void
    {
        try {
            $this->connection->executeStatement(
                'INSERT INTO pro_login_token (pro_id, token_hash, created_at)
                 VALUES (:pro_id, :token_hash, CAST(:at AS timestamptz))',
                ['pro_id' => $proId, 'token_hash' => $tokenHash, 'at' => $atUtc],
                ['pro_id' => Types::INTEGER, 'token_hash' => Types::STRING, 'at' => Types::STRING]
            );
        } catch (DriverException $exception) {
            $this->throwAdmissionFailure($exception);
        }
    }

    public function markDeliveryFailed(string $tokenHash): void
    {
        $this->connection->executeStatement(
            'UPDATE pro_login_token SET delivery_failed_at = NOW() WHERE token_hash = :token_hash',
            ['token_hash' => $tokenHash],
            ['token_hash' => Types::STRING]
        );
    }

    public function findConfirmedProIdByValidToken(string $tokenHash, int $lifetimeSeconds): ?int
    {
        $proId = $this->connection->fetchOne(
            'SELECT t.pro_id
               FROM pro_login_token AS t
              INNER JOIN pro AS p ON p.id = t.pro_id
              WHERE t.token_hash = :token_hash
                AND t.delivery_failed_at IS NULL
                AND NOW() < t.created_at + make_interval(secs => :lifetime)
                AND p.deleted_at IS NULL
                AND p.confirmed_at IS NOT NULL',
            ['token_hash' => $tokenHash, 'lifetime' => $lifetimeSeconds],
            ['token_hash' => Types::STRING, 'lifetime' => Types::INTEGER]
        );

        return $proId !== false ? (int) $proId : null;
    }

    private function throwAdmissionFailure(DriverException $exception): never
    {
        if ($exception->getSQLState() === self::LOCK_NOT_AVAILABLE) {
            throw new LoginLinkBusyException($exception);
        }

        throw $exception;
    }
}
